<?php

namespace App\Http\Controllers;

use App\Exceptions\PurchaseUndoRefused;
use App\Models\Expense;
use App\Models\Group;
use App\Models\GroupCycleSnapshot;
use App\Models\Quota;
use App\Models\SettlementConfirmation;
use App\Models\User;
use App\Services\CycleSealingService;
use App\Services\CycleSummaryService;
use App\Services\ExpensePaymentService;
use App\Services\MemberResponsibleService;
use App\Services\QuotaPrepaymentService;
use App\Services\SettlementConfirmationService;
use App\Support\BillingCycle;
use App\Support\ClosingBreakdown;
use App\Support\ContactPrivacy;
use App\Support\ExpenseRequestFingerprint;
use App\Support\InstallmentSchedule;
use App\Support\Notifier;
use App\Support\ProofStorage;
use App\Support\SpendingCategory;
use App\Support\WhatsApp\WhatsAppNotifier;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ExpenseController extends Controller
{
    /** Campos do `update` que mexem no valor, na parte de alguém, no credor ou na data (travados com adiantamento). */
    private const SUGGESTED_CATEGORY_MESSAGES = ['suggested_category.in' => 'Escolha uma categoria da lista.'];

    // Recusas de "quota já paga" do `update()`: a pré-checagem e a releitura sob trava (feature
    // 20261222-update-despesa-sem-corrida-com-pagamento) devolvem exatamente os mesmos textos.
    private const INSTALLMENTS_PAID_REFUSAL = 'Não é possível editar uma despesa parcelada depois que a primeira parcela foi paga.';

    private const PAID_VALUE_OR_TYPE_REFUSAL = 'Não é possível alterar o valor ou o tipo de uma despesa já paga.';

    private const PREPAYMENT_LOCKED_FIELDS = ['payers', 'user_payer_id', 'total_value', 'date_payment', 'expense_type', 'installments', 'quotas'];

    public function indexByGroup($groupId, Request $request)
    {
        $group = Group::findOrFail($groupId);
        $this->authorizeGroupMembership($group);

        $data = $request->validate([
            'year' => 'required|integer',
            'month' => 'required|integer|between:1,12',
        ]);

        $monthStart = Carbon::create($data['year'], $data['month'], 1);

        $mapRow = function (Expense $expense, ?Carbon $projectedDate = null) {
            return [
                'id' => $expense->id,
                'description' => $expense->description,
                'date' => ($projectedDate ?? $expense->date_payment)->toDateString(),
                'value' => $expense->total_value,
                'payerName' => $expense->payers->pluck('name')->implode(', '),
                'isFixed' => $expense->expense_type === 'FIXED',
            ];
        };

        // Despesas cujo date_payment cai neste mês (à vista, parcelas, e a criação da Fixa).
        // Fixa também respeita o corte de recorrência aqui: se o corte é o próprio mês de
        // criação (ou anterior), a despesa não deve aparecer nem nesse mês.
        $direct = Expense::where('group_id', $groupId)
            ->where('deleted', false)
            ->where('expense_type', '!=', 'IN_INSTALLMENTS')
            ->whereYear('date_payment', $data['year'])
            ->whereMonth('date_payment', $data['month'])
            ->where(function ($query) use ($monthStart) {
                $query->where('expense_type', '!=', 'FIXED')
                    ->orWhereNull('fixed_recurrence_ends_at')
                    ->orWhere('fixed_recurrence_ends_at', '>', $monthStart);
            })
            ->with('payers')
            ->get();

        // Despesas Fixa criadas em mês anterior, ainda ativas neste mês (projeção virtual).
        $projectedFixed = Expense::where('group_id', $groupId)
            ->where('deleted', false)
            ->where('expense_type', 'FIXED')
            ->where('date_payment', '<', $monthStart)
            ->where(function ($query) use ($monthStart) {
                $query->whereNull('fixed_recurrence_ends_at')
                    ->orWhere('fixed_recurrence_ends_at', '>', $monthStart);
            })
            ->with('payers')
            ->get();

        // Parcelas de despesas IN_INSTALLMENTS cujo vencimento (date_expected) cai neste
        // mês — inclui o mês de criação (1ª parcela) e os seguintes, ao contrário de
        // $direct, que só olha o date_payment da despesa (mês de criação).
        $installmentQuotas = Quota::whereYear('date_expected', $data['year'])
            ->whereMonth('date_expected', $data['month'])
            ->whereHas('expense', function ($query) use ($groupId) {
                $query->where('group_id', $groupId)
                    ->where('deleted', false)
                    ->where('expense_type', 'IN_INSTALLMENTS');
            })
            ->with('expense.payers')
            ->get();

        $mapQuotaRow = fn (Quota $quota) => [
            'id' => $quota->expense->id,
            'description' => $quota->expense->description,
            'date' => $quota->date_expected->toDateString(),
            'value' => $quota->value_quota,
            'payerName' => $quota->expense->payers->pluck('name')->implode(', '),
            'isFixed' => false,
        ];

        $expenses = $direct->map(fn (Expense $expense) => $mapRow($expense))
            ->concat($projectedFixed->map(function (Expense $expense) use ($monthStart, $mapRow) {
                $day = min($expense->date_payment->day, $monthStart->daysInMonth);

                return $mapRow($expense, $monthStart->copy()->day($day));
            }))
            ->concat($installmentQuotas->map($mapQuotaRow))
            ->sortBy('date')
            ->values();

        return response()->json($expenses);
    }

    public function show($id)
    {
        $expense = $this->findExpenseForMember($id);
        $expense->load(['payers', 'quotas']);
        $this->hydrateQuotaExpense($expense);
        $this->appendValuePerPerson($expense);
        $this->hidePayersContact($expense);

        return response()->json($expense);
    }

    /**
     * Aponta a relação `expense` de cada Quota já carregada de volta para o
     * próprio `$expense` — o accessor `payment_proof_url` precisa de
     * `expense->group_id` para montar a URL assinada, e sem isso cada Quota
     * dispararia um SELECT (N+1).
     */
    private function hydrateQuotaExpense(Expense $expense): void
    {
        if ($expense->relationLoaded('quotas')) {
            $expense->quotas->each(fn (Quota $quota) => $quota->setRelation('expense', $expense));
        }
    }

    /**
     * Acrescenta `value_per_person` a cada Quota já carregada e à própria despesa: a mesma conta
     * do `valuePerPerson` de CycleSummaryService::compute() — round(valor ÷ max(pagadores, 1),
     * 2) — para o cliente não repetir a regra. Na quota o valor é o da parcela; na despesa é o
     * `total_value` (na Fixa, o valor-modelo). Atributos locais do `show()` (e não acessores de
     * Quota/Expense) porque aparecem só nesta resposta; usam só as relações em memória, então
     * não fazem consulta por quota.
     */
    private function appendValuePerPerson(Expense $expense): void
    {
        if (! $expense->relationLoaded('quotas') || ! $expense->relationLoaded('payers')) {
            return;
        }

        $divisor = max($expense->payers->count(), 1);

        $expense->quotas->each(fn (Quota $quota) => $quota->setAttribute(
            'value_per_person',
            round((float) $quota->value_quota / $divisor, 2)
        ));

        $expense->setAttribute('value_per_person', round((float) $expense->total_value / $divisor, 2));
    }

    /**
     * Ids dos membros atuais do grupo (linhas de `ex_groups_members`).
     *
     * @return \Illuminate\Support\Collection<int, int|string>
     */
    private function memberIdsOf($groupId)
    {
        return DB::table('ex_groups_members')->where('group_id', $groupId)->pluck('user_id');
    }

    /**
     * `payers` serializa o `User` inteiro de cada participante, e dois grupos de gente não podem seguir saindo com o
     * contato para os membros atuais:
     *
     *  - Quem saiu do grupo continua em `payers` (item 086), mas o contato dele não pode seguir saindo (R12): cada
     *    participante que já não é membro passa a sair só com `id` e `name`, que é tudo que as telas leem
     *    (`ExpenseView`). Lista de permitidos (`setVisible`) e não de proibidos, para uma coluna nova de `ex_users`
     *    não vazar por esquecimento.
     *  - Quem ainda é membro e escolheu não mostrar o Pix e o WhatsApp sai sem os dois, com `id`, `name` e e-mail como
     *    sempre (`ContactPrivacy`, feature 20261212-privacidade-do-pix-e-whatsapp-aos-membros, rota 2 do specify §2.1);
     *    a própria pessoa que pede a resposta vê o que é seu. Quem compartilha segue inteiro, porque os membros
     *    precisam ver o contato uns dos outros; por isso o tratamento é aqui e não em `User::$hidden`.
     *
     * A opção só restringe mais: quem saiu segue só com `id` e `name`, qualquer que seja a escolha dele. Usa as
     * relações já carregadas e uma consulta de membros.
     */
    private function hidePayersContact(Expense $expense): void
    {
        if (! $expense->relationLoaded('payers')) {
            return;
        }

        $memberIds = $this->memberIdsOf($expense->group_id);
        $viewerId = auth()->id();

        $expense->payers->each(function (User $payer) use ($memberIds, $viewerId) {
            if (! $memberIds->contains($payer->id)) {
                $payer->setVisible(['id', 'name']);

                return;
            }

            ContactPrivacy::hideFrom($payer, $viewerId);
        });
    }

    public function update(Request $request, $id)
    {
        $expense = $this->findExpenseForMember($id);
        $this->authorizeExpenseOwner($expense);

        if ($response = $this->rejectIfCycleClosed($expense)) {
            return $response;
        }

        // Participantes: membros do grupo mais quem já está nesta despesa, mesmo que
        // tenha saído do grupo (item 086, R6). Credor: só membro ou o credor atual
        // (R14), para o dono não tornar credor de parcela em aberto quem já saiu.
        // Só o `update()`; o `store()` segue exigindo membro.
        $creditorIds = $this->creditorIdsAllowedOnUpdate($expense);
        $allowedCreditor = Rule::in($creditorIds);
        $allowedParticipants = Rule::in($this->participantIdsAllowedOnUpdate($expense, $creditorIds));

        $data = $request->validate([
            'description' => 'sometimes|required|string|max:255',
            'date_payment' => 'sometimes|required|date',
            'total_value' => 'sometimes|required|numeric|min:0',
            'user_payer_id' => ['sometimes', 'required', $allowedCreditor],
            'payers' => 'sometimes|required|array|min:1',
            'payers.*' => $allowedParticipants,
            // expense_type/installments/quotas: edição de tipo (só À Vista <->
            // Parcelada — Fixa fica de fora dos dois lados, ver abaixo).
            // docs/feature/concluidas/202608/20260826-editar-tipo-despesa/plan.md §1.
            'expense_type' => 'sometimes|required|in:IN_CASH,IN_INSTALLMENTS',
            // Teto de parcelas só quando o servidor gera as quotas (sem `quotas`
            // no payload), como no store().
            'installments' => ['sometimes', 'required', 'integer', 'min:2', Rule::when(! $request->has('quotas'), ['max:'.InstallmentSchedule::MAX_INSTALLMENTS])],
            'quotas' => 'sometimes|required|array|min:1',
            'quotas.*.date_expected' => 'required_with:quotas|date',
            'quotas.*.number' => 'required_with:quotas|integer',
            'quotas.*.value_quota' => 'required_with:quotas|numeric|min:0',
            // Categoria sugerida (feature 20261211-categoria-sugerida-da-despesa, plan §2): `null` limpa.
            'suggested_category' => $this->suggestedCategoryRules(),
        ], self::SUGGESTED_CATEGORY_MESSAGES);

        // Adiantamento aceito (ou pendente de ciclo decidível) é definitivo: o que muda o valor, a
        // parte de alguém, o credor ou a data da parcela fica travado. A descrição segue livre
        // (feature 20261129-adiantamento-de-parcela, plan §4, R6).
        if (array_intersect(self::PREPAYMENT_LOCKED_FIELDS, array_keys($data)) !== []
            && app(QuotaPrepaymentService::class)->blocksQuotas($expense->group, $expense->quotas()->pluck('id'))) {
            return response()->json(['error' => 'Esta despesa tem adiantamento e não pode ser alterada.'], 422);
        }

        $changingType = array_key_exists('expense_type', $data);

        // Transição de/para FIXED não é suportada por esta feature — é um
        // compromisso recorrente (materializa quota novo mês a mês), converter
        // de/pra ela é uma decisão maior que fica pra outro pedido. A regra
        // `in:IN_CASH,IN_INSTALLMENTS` já recusa 'FIXED' como alvo; falta só
        // recusar a origem.
        if ($expense->expense_type === 'FIXED' && $changingType) {
            return response()->json(['error' => 'Não é possível mudar o tipo de uma despesa fixa.'], 422);
        }

        $anyQuotaPaid = false;
        $newQuotas = null;

        // FIXED fica de fora: seu total_value é o valor do template pra
        // ocorrências futuras/ainda não materializadas — uma ocorrência já
        // paga já tem Quota própria congelada (materializeFixedOccurrenceQuota)
        // e não é afetada por essa edição, então não há o que proteger aqui.
        if ($expense->expense_type !== 'FIXED') {
            $anyQuotaPaid = $expense->quotas()->where('paid', true)->exists();

            // Regra pedida explicitamente pelo usuário: despesa parcelada com
            // qualquer parcela paga (na prática, sempre a 1ª primeiro) trava a
            // edição inteira — não só tipo/valor. Mesmo precedente de
            // destroy() (bloqueia a ação inteira, não um campo).
            if ($expense->expense_type === 'IN_INSTALLMENTS' && $anyQuotaPaid) {
                return response()->json(['error' => self::INSTALLMENTS_PAID_REFUSAL], 422);
            }

            if ($anyQuotaPaid && (array_key_exists('total_value', $data) || $changingType)) {
                return response()->json(['error' => self::PAID_VALUE_OR_TYPE_REFUSAL], 422);
            }
        }

        if ($changingType) {
            $finalTotalValue = round((float) ($data['total_value'] ?? $expense->total_value), 2);

            if ($data['expense_type'] === 'IN_INSTALLMENTS') {
                $hasQuotas = array_key_exists('quotas', $data);

                if (! array_key_exists('installments', $data)) {
                    return response()->json(['error' => $hasQuotas
                        ? 'Informe installments e quotas para parcelar a despesa.'
                        : 'Informe installments para parcelar a despesa.'], 422);
                }

                if ($hasQuotas) {
                    if (count($data['quotas']) !== (int) $data['installments']) {
                        return response()->json(['error' => 'A quantidade de quotas deve ser igual a installments.'], 422);
                    }

                    $quotasSum = round(array_sum(array_column($data['quotas'], 'value_quota')), 2);
                    if (abs($quotasSum - $finalTotalValue) > 0.01) {
                        return response()->json(['error' => 'A soma das quotas deve ser igual a total_value.'], 422);
                    }

                    $newQuotas = $data['quotas'];
                } else {
                    // Sem `quotas`, o servidor rateia o total final na data final.
                    $newQuotas = $this->generateQuotas(
                        $finalTotalValue,
                        (int) $data['installments'],
                        $data['date_payment'] ?? $expense->date_payment->toDateString()
                    );
                }
            } else {
                $data['installments'] = 1;
                $newQuotas = [[
                    'number' => 1,
                    'date_expected' => $data['date_payment'] ?? $expense->date_payment->toDateString(),
                    'value_quota' => $finalTotalValue,
                ]];
            }
        } elseif ($expense->expense_type !== 'FIXED' && ! $anyQuotaPaid) {
            // Sem troca de tipo, as quotas só são refeitas se valor, data ou nº
            // de parcelas mudaram; a decisão e o rateio ficam no helper.
            $newQuotas = $this->regeneratedQuotas($expense, $data);
        }

        // Competência da data FINAL (feature 20261222-update-despesa-confere-ciclo-fechado): o
        // `rejectIfCycleClosed` do topo só olha a data já gravada. Mover a `date_payment` de uma
        // À Vista ou Fixa para um mês fechado alteraria um histórico imutável, então vale a regra do
        // `store()`. Só quando a data muda: o web reenvia a mesma data em todo salvamento, e a gravada
        // já passou pela conferência do topo. Não depende de `$newQuotas`: uma À Vista com quota paga
        // muda a data sem refazer quotas.
        //
        // Fixa (decisão D4-B' do specify): a data é a âncora da recorrência, e uma Fixa antiga tem a
        // sua num mês fechado. Ajustar o dia DENTRO da mesma competência segue permitido; só é recusado
        // levá-la para uma competência diferente da gravada que esteja fechada.
        $finalType = $changingType ? $data['expense_type'] : $expense->expense_type;
        $dateChanged = array_key_exists('date_payment', $data)
            && Carbon::parse($data['date_payment'])->toDateString() !== $expense->date_payment->toDateString();

        if ($dateChanged && $finalType !== 'IN_INSTALLMENTS') {
            $newDate = Carbon::parse($data['date_payment']);
            $sameCompetenceAsStored = $expense->expense_type === 'FIXED'
                && BillingCycle::cycleFor($expense->group->closing_day, $newDate)['start']->equalTo(
                    BillingCycle::cycleFor($expense->group->closing_day, $expense->date_payment)['start']
                );

            if (! $sameCompetenceAsStored && ($response = $this->rejectIfCompetenceClosed($expense->group, $newDate))) {
                return $response;
            }
        }

        // Parcelada: a regra do `store()` sobre as quotas FINAIS, sejam as geradas pelo servidor ou as
        // enviadas em `quotas` na troca de tipo (`$newQuotas` já as traz). Recusa só se TODAS caem em
        // competência fechada: a Parcelada retroativa continua permitida. `$newQuotas === null` é uma
        // edição que não mexe em data, valor nem parcelas, sem o que conferir.
        if ($finalType === 'IN_INSTALLMENTS' && $newQuotas !== null
            && ($response = $this->rejectIfAllQuotasClosed($expense->group, $newQuotas))) {
            return $response;
        }

        // Uma transação só: apagar e recriar as quotas é a parte que pode falhar no
        // meio, e a despesa não pode ficar com a edição aplicada e as quotas
        // parciais (mesmo padrão do store()).
        //
        // Quem apaga quotas relê o estado delas aqui dentro, com trava: a pré-checagem acima responde
        // rápido, mas entre ela e o `delete` um `pay()` ou o envio de um adiantamento pode gravar, e o
        // `delete` levaria a quota paga (e, em cascata, o adiantamento). A recusa sai antes de qualquer
        // escrita, então não há o que desfazer.
        $refusal = DB::transaction(function () use ($expense, $data, $newQuotas) {
            if ($newQuotas !== null) {
                $locked = Quota::where('expense_id', $expense->id)->orderBy('id')->lockForUpdate()->get();

                if ($locked->contains('paid', true)) {
                    return $expense->expense_type === 'IN_INSTALLMENTS'
                        ? self::INSTALLMENTS_PAID_REFUSAL
                        : self::PAID_VALUE_OR_TYPE_REFUSAL;
                }

                if (app(QuotaPrepaymentService::class)->blocksQuotas($expense->group, $locked->pluck('id'))) {
                    return 'Esta despesa tem adiantamento e não pode ser alterada.';
                }
            }

            $expense->update(Arr::except($data, ['payers', 'quotas']));

            if (array_key_exists('payers', $data)) {
                $expense->payers()->sync($data['payers']);
            }

            if ($newQuotas !== null) {
                // Seguro: só alcançado depois de reler as quotas acima, sob trava, e
                // confirmar que nenhuma está paga nem tem adiantamento. ex_quotas não tem coluna de soft delete — são linhas
                // geradas a partir de expense_type/installments/total_value, não
                // uma entidade de negócio própria (Constitution §1.5 é sobre
                // grupo/despesa).
                $expense->quotas()->delete();

                foreach ($newQuotas as $quota) {
                    $expense->quotas()->create([
                        'date_expected' => $quota['date_expected'],
                        'number' => $quota['number'],
                        'paid' => false,
                        'value_quota' => $quota['value_quota'],
                    ]);
                }
            }

            return null;
        });

        if ($refusal !== null) {
            return response()->json(['error' => $refusal], 422);
        }

        $fresh = $expense->fresh(['payers', 'quotas']);
        $this->hydrateQuotaExpense($fresh);
        $this->hidePayersContact($fresh);

        return response()->json($fresh);
    }

    /**
     * Ids que `update()` aceita em `user_payer_id`: os membros atuais do grupo e o
     * credor atual da despesa (R14).
     *
     * Sair do grupo só tira a linha de `ex_groups_members` (item 086): a pessoa
     * continua em `ex_expenses_payers` e como credora, e reenviar o credor que já
     * saiu numa edição não pode virar 422. Já o participante que saiu fica de fora:
     * o dono não pode torná-lo credor de parcela em aberto, o que a D3-B proíbe.
     * Lista (`Rule::in`) em vez de `Rule::exists` porque a união com o credor atual
     * não cabe numa consulta só.
     *
     * @return list<int>
     */
    private function creditorIdsAllowedOnUpdate(Expense $expense): array
    {
        return $this->memberIdsOf($expense->group_id)
            ->push($expense->user_payer_id)
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Ids que `update()` aceita em `payers.*`: os do credor mais quem já é
     * participante desta despesa, mesmo que tenha saído do grupo (R6). Quem nunca
     * esteve na despesa e não é membro continua recusado. Recebe a lista do credor
     * já calculada para não ler os membros do grupo uma segunda vez.
     *
     * @param  list<int>  $creditorIds  o resultado de `creditorIdsAllowedOnUpdate`
     * @return list<int>
     */
    private function participantIdsAllowedOnUpdate(Expense $expense, array $creditorIds): array
    {
        return collect($creditorIds)
            ->merge($expense->payers()->pluck('ex_users.id'))
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Rateio gerado pelo servidor (InstallmentSchedule::build). Recusa com 422 o que
     * passaria do ano 9999: a coluna `date` não comporta, e o MySQL gravaria datas
     * erradas em silêncio em vez de falhar.
     *
     * @return list<array{number: int, date_expected: string, value_quota: float}>
     */
    private function generateQuotas(float|int|string $total, int $installments, string $startDate): array
    {
        if (! InstallmentSchedule::fits($startDate, $installments)) {
            throw ValidationException::withMessages([
                'date_payment' => 'A última parcela passaria do ano '.InstallmentSchedule::MAX_YEAR.'. Use uma data de pagamento anterior ou menos parcelas.',
            ]);
        }

        return InstallmentSchedule::build($total, $installments, $startDate);
    }

    /**
     * Quotas que o servidor refaz quando valor, data ou nº de parcelas de uma
     * despesa não-fixa e sem parcela paga mudam sem troca de tipo; `null` se
     * nada precisa ser refeito. Reenviar os valores já gravados não conta como
     * mudança — evita recriar as quotas (e trocar seus IDs) à toa. À Vista tem
     * uma quota; Parcelada é rateada em InstallmentSchedule com o total, o nº de
     * parcelas e a data finais (payload ou o que já está gravado).
     *
     * @return list<array{number: int, date_expected: string, value_quota: float}>|null
     */
    private function regeneratedQuotas(Expense $expense, array $data): ?array
    {
        $cents = fn ($value) => (int) round(round((float) $value, 2) * 100);
        $isInstallments = $expense->expense_type === 'IN_INSTALLMENTS';

        $changed = (array_key_exists('total_value', $data)
                && $cents($data['total_value']) !== $cents($expense->total_value))
            || (array_key_exists('date_payment', $data)
                && Carbon::parse($data['date_payment'])->toDateString() !== $expense->date_payment->toDateString())
            || ($isInstallments
                && array_key_exists('installments', $data)
                && (int) $data['installments'] !== (int) $expense->installments);

        if (! $changed) {
            return null;
        }

        $installments = $isInstallments ? (int) ($data['installments'] ?? $expense->installments) : 1;

        // O teto de campo de `installments` só vê o payload; uma despesa legada
        // acima do teto, com valor ou data editados, cai aqui.
        if ($installments > InstallmentSchedule::MAX_INSTALLMENTS) {
            throw ValidationException::withMessages([
                'installments' => 'O número de parcelas não pode ser maior que '.InstallmentSchedule::MAX_INSTALLMENTS.'.',
            ]);
        }

        return $this->generateQuotas(
            $data['total_value'] ?? $expense->total_value,
            $installments,
            Carbon::parse($data['date_payment'] ?? $expense->date_payment)->toDateString()
        );
    }

    public function destroy($id)
    {
        $expense = $this->findExpenseForMember($id);
        $this->authorizeExpenseOwner($expense);

        if ($response = $this->rejectIfCycleClosed($expense)) {
            return $response;
        }

        // Ao contrário de `update()`, aqui não há bypass de FIXED: excluir
        // apaga a definição inteira (todas as ocorrências, inclusive as já
        // pagas), não só o template pra frente — se qualquer ocorrência está
        // paga, é preciso desfazer o pagamento antes.
        if ($expense->quotas()->where('paid', true)->exists()) {
            return response()->json(['error' => 'Não é possível excluir uma despesa já paga. Desfaça o pagamento primeiro.'], 422);
        }

        $expense->update(['deleted' => true]);

        return response()->json(['message' => 'Despesa marcada como deletada.']);
    }

    /**
     * Competência passada é só leitura: `IN_CASH`/`IN_INSTALLMENTS` cujo
     * `date_payment` cai numa competência já fechada não podem mais ser
     * editados/apagados. `FIXED` fica de fora dessa checagem — é uma definição
     * recorrente, não presa a uma única competência; a materialização da
     * `Quota` de cada mês (`materializeFixedOccurrenceQuota`) já garante que
     * editar o valor depois não muda competências já congeladas.
     */
    private function rejectIfCycleClosed(Expense $expense): ?\Illuminate\Http\JsonResponse
    {
        if ($expense->expense_type === 'FIXED') {
            return null;
        }

        return $this->rejectIfCompetenceClosed($expense->group, $expense->date_payment);
    }

    /**
     * Retorna uma resposta 422 se a competência (mês de fatura, `BillingCycle`)
     * que contém `$referenceDate` está fechada — automaticamente (por data,
     * definitivo) ou manualmente (`GroupCycleSnapshot::closed_manually_at`
     * ainda ativo, revisável até a virada do mês). `null` se estiver aberta.
     * Único ponto de checagem de competência fechada, reaproveitado por toda
     * ação nova (fechar, reabrir, pagar, despagar, criar).
     */
    private function rejectIfCompetenceClosed(Group $group, Carbon $referenceDate): ?\Illuminate\Http\JsonResponse
    {
        $closedResponse = response()->json(['error' => 'Não é possível alterar dados de uma competência já fechada.'], 422);

        if (BillingCycle::statusFor($group->closing_day, $referenceDate, Carbon::now()) === 'closed') {
            return $closedResponse;
        }

        $cycleStart = BillingCycle::cycleFor($group->closing_day, $referenceDate)['start'];

        $snapshot = GroupCycleSnapshot::where('group_id', $group->id)
            ->where('cycle_start', $cycleStart->toDateString())
            ->first();

        if ($snapshot && $snapshot->isManuallyClosedAndActive()) {
            return $closedResponse;
        }

        return null;
    }

    /**
     * Retorna uma resposta 422 se TODAS as quotas (`date_expected`) caem em competência já fechada por
     * data: a Parcelada só tocaria histórico. Basta uma quota em ciclo aberto para passar (a Parcelada
     * retroativa é permitida de propósito). Regra única de criar (`store()`) e de editar (`update()`).
     *
     * @param  iterable<array{date_expected: string}>  $quotas
     */
    private function rejectIfAllQuotasClosed(Group $group, iterable $quotas): ?\Illuminate\Http\JsonResponse
    {
        $allClosed = collect($quotas)->every(
            fn ($quota) => BillingCycle::statusFor(
                $group->closing_day,
                Carbon::parse($quota['date_expected']),
                Carbon::now()
            ) === 'closed'
        );

        if (! $allClosed) {
            return null;
        }

        return response()->json([
            'error' => 'Esta despesa parcelada está inteira em competências já fechadas. Para registrá-la, ao menos a última parcela precisa cair num ciclo ainda aberto.',
        ], 422);
    }

    public function store(Request $request)
    {
        $request->validate([
            'group_id' => 'required|exists:ex_groups,id',
        ]);

        $group = Group::findOrFail($request->group_id);
        $this->authorizeGroupMembership($group);
        abort_if($group->deleted, 404);

        $request->validate([
            'date_payment' => 'required|date',
            'description' => 'required|string|max:255',
            'expense_type' => 'required|in:IN_CASH,IN_INSTALLMENTS,FIXED',
            'installments' => [
                'required',
                'integer',
                'min:1',
                // Sem `quotas`, é o servidor quem gera as parcelas: entre 2 e o teto, para
                // que um payload pequeno não peça linhas sem limite. Com `quotas` enviadas,
                // nada muda (docs/feature/concluidas/202610/20261008-rateio-parcelas-no-backend/specify.md R7).
                Rule::when(
                    ! $request->has('quotas') && $request->expense_type === 'IN_INSTALLMENTS',
                    ['between:2,'.InstallmentSchedule::MAX_INSTALLMENTS]
                ),
            ],
            'total_value' => 'required|numeric|min:0',
            'user_creator_id' => 'required|exists:ex_users,id',
            // `integer` antes do `exists`: o `exists` confere os ids de dentro de um array e passa, e o array chegava ao
            // `sync` como chave do pivô (500 com SQL no log, BL-125). Entrada malformada é 422.
            'user_payer_id' => ['required', 'integer', Rule::exists('ex_groups_members', 'user_id')->where('group_id', $request->group_id)],
            'payers' => 'required|array|min:1',
            'payers.*' => ['integer', Rule::exists('ex_groups_members', 'user_id')->where('group_id', $request->group_id)],
            'quotas' => 'sometimes|array|min:1',
            'quotas.*.date_expected' => 'required|date',
            'quotas.*.number' => 'required|integer',
            'quotas.*.value_quota' => 'required|numeric|min:0',
            // Pagamento registrado junto do cadastro (feature
            // 20261027-pagamento-no-cadastro-despesa): foto e descrição são opcionais e
            // independentes; `descricao_pagamento` NÃO é a `description` da despesa. Trim
            // e "" → null vêm dos middlewares globais (`Http/Kernel.php`), que já tratam
            // NBSP, U+200B e U+FEFF.
            'comprovante' => 'nullable|'.ProofStorage::UPLOAD_RULE,
            'descricao_pagamento' => 'nullable|string|max:500',
            'client_request_id' => 'nullable|uuid',
            // Categoria sugerida (feature 20261211-categoria-sugerida-da-despesa, plan §2): opcional.
            'suggested_category' => $this->suggestedCategoryRules(),
        ], ProofStorage::UPLOAD_MESSAGES + self::SUGGESTED_CATEGORY_MESSAGES);

        // Idempotência (feature 20261027-pagamento-no-cadastro-despesa, D7): o cliente manda uma
        // chave por formulário. Reenvio idêntico devolve a despesa que já existe, antes de qualquer
        // regra de competência e antes de gravar arquivo; a mesma chave com outros dados é 409.
        $requestKey = $request->input('client_request_id');
        $fingerprint = null;

        if ($requestKey) {
            $fingerprint = ExpenseRequestFingerprint::make(
                $request->only(['group_id', 'date_payment', 'description', 'expense_type', 'installments', 'total_value', 'user_payer_id', 'payers', 'quotas', 'descricao_pagamento', 'suggested_category']),
                $request->hasFile('comprovante') ? hash_file('sha256', $request->file('comprovante')->getRealPath()) : null
            );

            if ($existing = $this->expenseByRequestKey($requestKey)) {
                return $this->replayResponse($existing, $fingerprint);
            }
        }

        // `quotas` é opcional: quem envia (o web hoje) vale como sempre; sem ele, o
        // servidor gera as parcelas com o mesmo rateio do web — À Vista e Fixa têm uma
        // só. As regras abaixo (competência fechada, retroativa, `born_paid`) rodam
        // sobre `$quotas`, seja qual for a origem. `has` (e não `filled`) separa
        // "ausente" de "presente e inválido": `quotas: []` segue dando 422 acima.
        $quotas = $request->has('quotas')
            ? $request->input('quotas')
            : $this->generateQuotas(
                $request->total_value,
                $request->expense_type === 'IN_INSTALLMENTS' ? (int) $request->installments : 1,
                $request->date_payment
            );

        if ($request->expense_type === 'IN_INSTALLMENTS') {
            // Parcelada retroativa: a trava de competência fechada não olha o
            // date_payment (mês de início) — o que importa é existir ao menos
            // uma parcela num ciclo ainda aberto. Se TODAS caem em competência
            // já fechada (por data), a despesa só tocaria histórico e é
            // recusada. Ver docs/feature/concluidas/202609/20260903-despesa-parcelada-retroativa/
            // plan.md §1.
            if ($response = $this->rejectIfAllQuotasClosed($group, $quotas)) {
                return $response;
            }
        } elseif ($response = $this->rejectIfCompetenceClosed($group, Carbon::parse($request->date_payment))) {
            // IN_CASH / FIXED: criar uma despesa nova com date_payment numa
            // competência já fechada (por data ou fechamento manual) continua
            // recusado — não há "cauda" de parcelas futuras a acompanhar.
            return $response;
        }

        if ($request->expense_type === 'FIXED') {
            if ((int) $request->installments !== 1) {
                return response()->json(['error' => 'Despesa fixa deve ter installments=1.'], 422);
            }

            if (count($quotas) !== 1) {
                return response()->json(['error' => 'Despesa fixa deve ter exatamente 1 quota.'], 422);
            }
        }

        if ($request->expense_type === 'IN_INSTALLMENTS') {
            if (count($quotas) !== (int) $request->installments) {
                return response()->json(['error' => 'A quantidade de quotas deve ser igual a installments.'], 422);
            }

            $quotasSum = round(array_sum(array_column($quotas, 'value_quota')), 2);
            $totalValue = round((float) $request->total_value, 2);

            if (abs($quotasSum - $totalValue) > 0.01) {
                return response()->json(['error' => 'A soma das quotas deve ser igual a total_value.'], 422);
            }
        }

        // Pagamento pedido = há foto OU descrição do pagamento não vazia (R1/R2). Foto
        // inválida já deu 422 na validação acima: nunca é descartada para pagar só com o texto.
        $paymentNote = $request->input('descricao_pagamento');
        $paymentRequested = $request->hasFile('comprovante') || filled($paymentNote);

        // `quotas` do cliente não podem contornar as regras do pagamento (achados N2 e N3 da
        // revisão de segurança): À Vista e Fixa têm uma quota só, na data informada (senão a
        // "ocorrência inicial" paga seria outra, e a trava de competência futura olharia a
        // errada), e a Parcelada respeita o mesmo teto de parcelas do servidor. Sem pagamento
        // pedido o contrato de `quotas` segue como sempre.
        if ($paymentRequested) {
            if ($request->expense_type === 'IN_INSTALLMENTS') {
                if (count($quotas) > InstallmentSchedule::MAX_INSTALLMENTS) {
                    return response()->json([
                        'error' => 'Com pagamento no cadastro, o máximo é de '.InstallmentSchedule::MAX_INSTALLMENTS.' parcelas.',
                    ], 422);
                }
            } elseif (
                count($quotas) !== 1
                || ! Carbon::parse($quotas[array_key_first($quotas)]['date_expected'])->isSameDay(Carbon::parse($request->date_payment))
            ) {
                return response()->json([
                    'error' => 'Com pagamento no cadastro, uma despesa à vista ou fixa tem uma única quota, na data informada.',
                ], 422);
            }
        }

        // Não existe pagamento antecipado: `pay()` só alcança a competência vigente ou
        // passada, então a ocorrência inicial não pode ser futura (R6). Recusa antes de
        // gravar qualquer coisa, para nunca ficar "despesa criada sem o pagamento pedido".
        if ($paymentRequested && $this->payments()->isFuture(
            $group,
            $this->payments()->earliestOccurrence($request->expense_type, $request->date_payment, $quotas)
        )) {
            return response()->json([
                'error' => 'Não é possível registrar o pagamento de uma competência que ainda não começou. Retire o comprovante e a descrição do pagamento ou use uma data de hoje ou anterior.',
            ], 422);
        }

        // A foto é gravada depois de todas as recusas, e antes da transação: se o banco
        // falhar, o `catch` abaixo a remove.
        $proofPath = $request->hasFile('comprovante')
            ? ProofStorage::store($request->file('comprovante'), $group->id)
            : null;
        $paidAttributes = $paymentRequested
            ? $this->payments()->paidAttributes((int) $request->user_payer_id, $proofPath, $paymentNote)
            : null;
        $paidQuotas = [];

        DB::beginTransaction();

        try {
            $expense = Expense::create([
                'create_date' => now(),
                'date_payment' => $request->date_payment,
                'description' => $request->description,
                'expense_type' => $request->expense_type,
                'installments' => $request->installments,
                'total_value' => $request->total_value,
                'group_id' => $request->group_id,
                'user_creator_id' => auth()->id(),
                'user_payer_id' => $request->user_payer_id,
                'deleted' => false,
                'client_request_id' => $requestKey ?: null,
                'request_fingerprint' => $fingerprint,
                'suggested_category' => $request->input('suggested_category'),
            ]);

            // Pagadores
            $expense->payers()->syncWithoutDetaching($request->payers);

            // Quotas
            $bornPaidCount = 0;

            foreach ($quotas as $quotaData) {
                // Regra geral: a despesa nasce PENDENTE — o cliente não decide o
                // status inicial, mesmo enviando 'paid' no payload.
                //
                // Exceção (Parcelada retroativa, plan.md §2): parcela cujo
                // vencimento cai num ciclo já fechado POR DATA nasce quitada
                // pelo credor — nem ele espera receber, nem os devedores devem
                // por ela. Só a contabilização a partir do menor ciclo aberto é
                // pendência real.
                $bornPaid = $request->expense_type === 'IN_INSTALLMENTS'
                    && BillingCycle::statusFor(
                        $group->closing_day,
                        Carbon::parse($quotaData['date_expected']),
                        Carbon::now()
                    ) === 'closed';

                if ($bornPaid) {
                    $bornPaidCount++;
                }

                // Pagamento registrado no cadastro (feature 20261027-pagamento-no-cadastro-despesa,
                // R7): À Vista e Fixa têm uma quota só; a Parcelada é uma compra paga uma vez
                // (cartão), então TODAS as parcelas ficam pagas, inclusive as futuras. A quota
                // `born_paid` (parcela retroativa de ciclo já fechado) segue como sempre e
                // nunca recebe o pagamento.
                $payNow = $paymentRequested && ! $bornPaid;

                $quota = $expense->quotas()->create([
                    'date_expected' => $quotaData['date_expected'],
                    'number' => $quotaData['number'],
                    'value_quota' => $quotaData['value_quota'],
                ] + ($payNow ? $paidAttributes : [
                    'paid' => $bornPaid,
                    'paid_at' => $bornPaid ? now() : null,
                    'paid_by' => $bornPaid ? $request->user_payer_id : null,
                    'born_paid' => $bornPaid,
                ]));

                if ($payNow) {
                    $paidQuotas[] = $quota;
                }
            }

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();

            // O banco não ficou com a despesa: a foto recém-gravada não pode ficar órfã.
            ProofStorage::delete($proofPath);

            // Corrida: outra requisição com a mesma chave confirmou entre a nossa busca e o
            // nosso INSERT. A violação de unicidade vira "devolve a que existe", nunca um 500.
            if ($requestKey && $this->isDuplicateRequestKey($e) && ($existing = $this->expenseByRequestKey($requestKey))) {
                return $this->replayResponse($existing, $fingerprint);
            }

            // Nem a resposta nem o log levam a mensagem da exceção: numa `QueryException` ela traz o
            // SQL com os bindings (valores, descrição, nomes). O log registra só a classe. Isso
            // reverte a premissa de que "a mensagem fica no log" (item 080 do backlog; feature
            // 20261027-pagamento-no-cadastro-despesa, D10; backlog 165).
            Log::error('Erro ao criar despesa', ['exception' => $e::class]);

            return response()->json(['error' => 'Erro ao criar despesa'], 500);
        }

        // Daqui em diante a despesa já existe: nenhum passo pode virar erro para o cliente,
        // senão a tela diria "falhou" com a despesa criada (R11). Cada um vai isolado.
        $this->afterCommit('aviso de despesa criada', fn () => Notifier::expenseCreated($expense));

        // Parcela retroativa nasceu paga em nome do credor sem ele ter registrado a
        // despesa — avisa ele (item 038 do backlog, issue BL-038).
        if ($bornPaidCount > 0) {
            $this->afterCommit('aviso de parcela já paga', fn () => Notifier::expenseBornPaid($expense, $bornPaidCount));
        }

        // O cadastro NÃO sela o ciclo (D8): a selagem continua nos gatilhos de hoje (`pay`,
        // `confirmSettlement`, `close` e a leitura de `summary()`), e o pagamento não quita
        // nenhum acerto entre membros (R14).
        if ($paidQuotas !== []) {
            $this->noticePaymentRegistered($expense, $paidQuotas, $proofPath !== null);
        }

        return response()->json([
            'message' => 'Despesa criada com sucesso',
            'expense_id' => $expense->id,
            'payment_registered' => $paidQuotas !== [],
        ], 201);
    }

    /**
     * Avisos de um cadastro com pagamento (feature 20261027-pagamento-no-cadastro-despesa, R21):
     * UM conjunto por cadastro, nunca um por parcela. `expense_paid` leva o valor das quotas
     * pagas somadas (a compra inteira, na Parcelada); o credor é avisado quando outra pessoa
     * registrou o pagamento em nome dele; e o WhatsApp do comprovante sai uma vez, com a
     * primeira parcela, depois da resposta, como em `pay()`.
     *
     * Quando quem cadastra não é o credor, os demais devedores são avisados em nome de quem
     * registrou (o credor não pagou nada no app) e o WhatsApp do comprovante não sai, porque
     * o texto dele diz "<pagador> pagou" (achado N1 da revisão de segurança, TASK-545).
     *
     * @param  array<int, Quota>  $paidQuotas
     */
    private function noticePaymentRegistered(Expense $expense, array $paidQuotas, bool $hasProof): void
    {
        $first = collect($paidQuotas)->sortBy('date_expected')->first();
        $total = round(collect($paidQuotas)->sum(fn (Quota $quota) => (float) $quota->value_quota), 2);
        $onBehalf = $expense->user_creator_id !== $expense->user_payer_id;
        $actor = $onBehalf ? $expense->creator : null;

        $this->afterCommit('aviso de despesa paga', fn () => Notifier::expensePaid($expense, $first, $total, $actor));
        $this->afterCommit('aviso ao credor', fn () => Notifier::expensePaidOnBehalf($expense, count($paidQuotas)));

        if ($hasProof && ! $onBehalf) {
            $this->afterCommit('WhatsApp do comprovante', fn () => $this->dispatchProofNotice($first->id));
        }
    }

    /**
     * Avisa os pagadores por WhatsApp depois da resposta (no-op se a feature está desligada),
     * como `pay()`. O fechamento fica num método próprio e não dentro de outra função: o
     * serializador de closures do `dispatch` pegaria a função de fora e levaria o `$this` do
     * controller junto (estouro de memória).
     */
    private function dispatchProofNotice(int $quotaId): void
    {
        dispatch(function () use ($quotaId) {
            $quota = Quota::with('expense.payers', 'expense.payer')->find($quotaId);

            if ($quota) {
                WhatsAppNotifier::expenseProofPaid($quota);
            }
        })->afterResponse();
    }

    /** A despesa que o usuário autenticado já cadastrou com esta chave, ou null. */
    private function expenseByRequestKey(string $requestKey): ?Expense
    {
        return Expense::where('user_creator_id', auth()->id())
            ->where('client_request_id', $requestKey)
            ->first();
    }

    /**
     * Resposta de um cadastro cuja chave já foi usada. Despesa apagada ou dados diferentes
     * são 409 (nunca recria nem sobrescreve); dados iguais são um reenvio e devolvem a
     * despesa que existe, sem gravar arquivo, criar quotas nem notificar.
     */
    private function replayResponse(Expense $existing, string $fingerprint): \Illuminate\Http\JsonResponse
    {
        if ($existing->deleted) {
            return response()->json([
                'error' => 'Este cadastro já foi processado e a despesa foi apagada. Confira a lista antes de tentar de novo.',
            ], 409);
        }

        if (! hash_equals((string) $existing->request_fingerprint, $fingerprint)) {
            return response()->json([
                'error' => 'Esta despesa já foi cadastrada com outros dados. Confira a lista antes de tentar de novo.',
            ], 409);
        }

        return response()->json([
            'message' => 'Despesa já cadastrada',
            'expense_id' => $existing->id,
            'payment_registered' => $existing->quotas()->where('paid', true)->where('born_paid', false)->exists(),
            'already_existed' => true,
        ]);
    }

    /** Se a exceção é a violação do índice único (criador, chave) de `ex_expenses`. */
    private function isDuplicateRequestKey(\Throwable $e): bool
    {
        return $e instanceof QueryException
            && ($e->errorInfo[1] ?? null) === 1062
            && str_contains($e->getMessage(), 'ex_expenses_creator_request_unique');
    }

    /**
     * Executa um passo que vem DEPOIS do commit do `store()` (aviso, WhatsApp,
     * limpeza). Falha vira `Log::warning` e a resposta de sucesso segue: a despesa
     * já está criada, e o cliente não pode ver erro por causa de um aviso.
     *
     * O log leva só a classe da exceção, nunca `getMessage()`: numa `QueryException` a
     * mensagem traz o SQL com os bindings (valores da despesa, nomes de usuário e do grupo).
     */
    private function afterCommit(string $step, callable $fn): void
    {
        try {
            $fn();
        } catch (\Throwable $e) {
            Log::warning("store: falha no passo pós-commit ({$step})", ['exception' => $e::class]);
        }
    }

    public function stopRecurrence($expenseId, Request $request)
    {
        $data = $request->validate([
            'year' => 'required|integer',
            'month' => 'required|integer|between:1,12',
        ]);

        // Mesma regra de `update()` e `destroy()`: membro (404 se não for ou se a despesa foi excluída)
        // e, depois, criador ou credor (403). Encerrar a cobrança é decisão de quem a criou.
        $expense = $this->findExpenseForMember($expenseId);
        $this->authorizeExpenseOwner($expense);
        $group = Group::findOrFail($expense->group_id);

        if ($expense->expense_type !== 'FIXED') {
            return response()->json(['error' => 'Esta despesa não é do tipo Fixa.'], 422);
        }

        $cutoff = Carbon::create($data['year'], $data['month'], 1);
        $creationMonth = $expense->date_payment->copy()->startOfMonth();

        if ($cutoff->lt($creationMonth)) {
            return response()->json(['error' => 'O mês informado é anterior à criação da despesa.'], 422);
        }

        if (BillingCycle::statusFor($group->closing_day, $cutoff, Carbon::now()) === 'closed') {
            return response()->json(['error' => 'Não é possível interromper a recorrência em um ciclo já fechado.'], 422);
        }

        // O corte tira do ciclo as ocorrências a partir dele; uma com adiantamento não pode sumir.
        $droppedQuotaIds = $expense->quotas()->where('date_expected', '>=', $cutoff->toDateString())->pluck('id');
        if (app(QuotaPrepaymentService::class)->blocksQuotas($group, $droppedQuotaIds)) {
            return response()->json(['error' => 'Esta despesa tem adiantamento nessa competência e a recorrência não pode ser interrompida aí.'], 422);
        }

        $expense->update(['fixed_recurrence_ends_at' => $cutoff]);

        return response()->json([
            'message' => 'Recorrência da despesa fixa interrompida.',
            'expense_id' => $expense->id,
            'fixed_recurrence_ends_at' => $cutoff->toDateString(),
        ]);
    }

    public function getMonthlyExpenses($groupId)
    {
        $group = Group::findOrFail($groupId);
        $this->authorizeGroupMembership($group);

        $expenses = DB::table('ex_expenses')
            ->selectRaw('
                YEAR(date_payment) as year,
                MONTH(date_payment) as month,
                COUNT(*) as total_expenses,
                SUM(total_value) as total_value
            ')
            ->where('group_id', $groupId)
            ->where('deleted', false)
            ->groupBy(DB::raw('YEAR(date_payment), MONTH(date_payment)'))
            ->orderByRaw('YEAR(date_payment) DESC, MONTH(date_payment) DESC')
            ->get();

        return response()->json($expenses);
    }

    public function summary($groupId, Request $request)
    {
        $group = Group::findOrFail($groupId);
        $this->authorizeGroupMembership($group);

        $data = $request->validate([
            'cycles_ago' => 'nullable|integer',
        ]);

        $cycle = BillingCycle::cycleFor($group->closing_day, Carbon::now(), $data['cycles_ago'] ?? 0);
        $start = $cycle['start'];
        $end = $cycle['end'];
        $status = $cycle['status'];

        $snapshot = GroupCycleSnapshot::where('group_id', $groupId)
            ->where('cycle_start', $start->toDateString())
            ->first();
        $sealed = $snapshot && $snapshot->isSealed();

        if ($sealed) {
            // Ciclo totalmente quitado → foto imutável.
            $status = 'closed';
            $summary = [
                'totals' => $snapshot->totals,
                'expenses' => $snapshot->expenses,
                'balances' => $snapshot->balances,
                'settlements' => $snapshot->settlements,
            ];
        } elseif ($status === 'closed' || ($status === 'open' && $snapshot && $snapshot->isManuallyClosedAndActive())) {
            // Ciclo fechado (por data ou manualmente) mas ainda não quitado:
            // recalcula AO VIVO para refletir pagamentos/confirmações feitos
            // depois do fechamento (feature 20260902-pagamento-ciclo-fechado).
            // Se com isso a competência ficou toda quitada, sela agora.
            if ($status === 'open') {
                $status = 'closed_manually';
            }

            $summary = $this->cycles()->compute($group, $start, $end);

            if ($this->sealCycleIfSettled($group, $groupId, $start, $end)) {
                $sealed = true;
                $status = 'closed';
            }
        } else {
            $summary = $this->cycles()->compute($group, $start, $end);
        }

        return response()->json([
            'cycle' => [
                'start' => $start->toDateString(),
                'end' => $end->toDateString(),
                'closes_at' => BillingCycle::closesAt($end)->toDateString(),
                'status' => $status,
                'settled' => $sealed,
            ],
            'totals' => $summary['totals'],
            'expenses' => $this->withPrepayments($group, $start, $this->withCanUndoPurchase($group, $summary['expenses'])),
            'balances' => $summary['balances'],
            'settlements' => $this->cycles()->withConfirmations($groupId, $start, $summary['settlements'], auth()->id()),
        ]);
    }

    /**
     * Acrescenta, só na resposta, `prepayments` e `canPrepay` às despesas do ciclo (feature
     * 20261129-adiantamento-de-parcela, plan §5). A regra mora em `QuotaPrepaymentService::decorate`.
     *
     * @param  array<int, array<string, mixed>>  $expenses
     * @return array<int, array<string, mixed>>
     */
    private function withPrepayments(Group $group, Carbon $start, array $expenses): array
    {
        return app(QuotaPrepaymentService::class)->decorate($group, $start, $expenses, (int) auth()->id());
    }

    /**
     * Acrescenta `canUndoPurchase: true` às entradas de uma compra parcelada paga cujo desfazer
     * ainda é possível para o usuário autenticado (feature 20261027-pagamento-no-cadastro-despesa,
     * plan.md §5, P5): ele é o credor, a compra tem quota paga e não `born_paid`, e nenhuma delas
     * está em ciclo encerrado. A chave só existe quando é verdadeira (ausente = falso), e só na
     * resposta: nunca entra em `compute()` nem no snapshot, que seguem como estavam (R14).
     *
     * @param  array<int, array<string, mixed>>  $expenses
     * @return array<int, array<string, mixed>>
     */
    private function withCanUndoPurchase(Group $group, array $expenses): array
    {
        $userId = auth()->id();

        $isCandidate = fn (array $expense) => ($expense['expenseType'] ?? null) === 'IN_INSTALLMENTS'
            && ! empty($expense['paid'])
            && empty($expense['bornPaid'])
            && ($expense['userPayerId'] ?? null) === $userId;

        $candidateIds = collect($expenses)->filter($isCandidate)->pluck('id')->unique()->values()->all();

        if ($candidateIds === []) {
            return $expenses;
        }

        $undoable = $this->payments()->undoableExpenseIds($group, $candidateIds);

        return array_map(
            fn (array $expense) => $isCandidate($expense) && in_array($expense['id'], $undoable, true)
                ? $expense + ['canUndoPurchase' => true]
                : $expense,
            $expenses
        );
    }

    /**
     * Diz em qual competência o app deve abrir o grupo: o ciclo **fechado (ou na
     * janela de carência) mais recente que ainda não está totalmente quitado**
     * (`cycleIsFullySettled`), varrendo ciclos para trás até o limite do
     * serviço. Se nenhum tem pendência, devolve `0` — o app abre na competência
     * vigente (comportamento pré-`20260902`). Ciclo `future` (ou `open` cuja
     * fronteira ainda não passou) não conta; ciclo selado é pulado. Um ciclo em
     * carência (`open` mas com `end` no passado) conta: a Home fica nele durante
     * os dias de carência e não pula quando ele vira `closed` em `closesAt`.
     *
     * A varredura mora em `CycleSummaryService::focus`. Ver
     * docs/feature/concluidas/202609/20260902-pagamento-ciclo-fechado/plan.md §4 e §10.
     */
    public function focusCycle($groupId)
    {
        $group = Group::findOrFail($groupId);
        $this->authorizeGroupMembership($group);

        return response()->json(['cycles_ago' => $this->cycles()->focus($group)]);
    }

    /**
     * Aba Acompanhamento de Relatórios: os ciclos encerrados (ou em carência) que
     * ainda aguardam quitação, do mais recente ao mais antigo. Só lê: não sela,
     * não grava snapshot e não notifica. A varredura mora em
     * `CycleSummaryService::pendingCycles`. Ver
     * docs/feature/concluidas/202610/20261006-relatorios-acompanhamento-fechamento/plan.md §1.
     */
    public function pendingCycles($groupId)
    {
        $group = Group::findOrFail($groupId);
        $this->authorizeGroupMembership($group);

        return response()->json(['data' => $this->cycles()->pendingCycles($group)]);
    }

    /**
     * Relatório de Fechamento de um ciclo, pelo `cycle_start` que a lista devolveu:
     * o `summary` (totais, despesas, saldos e acertos com as confirmações) mais
     * `creditors`, a agregação credor → devedores em valor bruto por despesa
     * (`ClosingBreakdown`). Serve o ciclo selado, o fechado pendente e o vigente
     * (Prévia). Só lê: ao contrário de `summary()`, **não sela**, não grava
     * snapshot e não notifica — a escolha de fonte é `CycleSummaryService::viewAt`.
     * `cycle_start` que não abre um ciclo do grupo, ou de ciclo futuro, é `404`.
     * A checagem de membro vem antes da validação, para quem é de fora não
     * descobrir nada pelo `422`. Ver
     * docs/feature/concluidas/202610/20261006-relatorios-acompanhamento-fechamento/plan.md §2.
     */
    public function closingReport($groupId, Request $request)
    {
        $group = Group::findOrFail($groupId);
        $this->authorizeGroupMembership($group);

        $data = $request->validate([
            'cycle_start' => 'required|date_format:Y-m-d',
        ]);

        $view = $this->cycles()->viewAt($group, Carbon::createFromFormat('Y-m-d', $data['cycle_start']));

        abort_if($view === null, 404);

        $members = $group->members->map(fn ($member) => [
            'id' => $member->id,
            'name' => $member->name,
            'avatarUrl' => $member->avatar_url,
        ]);

        return response()->json([
            'group' => ['id' => $group->id, 'name' => $group->name],
            'cycle' => $view['cycle'],
            'totals' => $view['summary']['totals'],
            'expenses' => $view['summary']['expenses'],
            'balances' => $view['summary']['balances'],
            'settlements' => $view['summary']['settlements'],
            'creditors' => ClosingBreakdown::build($view['summary']['expenses'], $members)['creditors'],
        ]);
    }

    /**
     * Fechamento manual da competência vigente: congela a composição e os
     * valores considerados (inclusive de despesas FIXED, materializando a
     * Quota de cada ocorrência antes de calcular) num `GroupCycleSnapshot`.
     * Sempre opera sobre a competência que contém "agora" — que, por
     * construção de `BillingCycle::cycleFor` com `cyclesAgo=0`, está sempre
     * aberta em relação a "agora" (não há como chamar isto sobre uma
     * competência já fechada por data). Chamar de novo (re-fechar) recalcula
     * e sobrescreve a foto (upsert), o que cobre "a cópia pode ser
     * atualizada até a virada do mês".
     */
    public function close($groupId)
    {
        $group = Group::findOrFail($groupId);
        $this->authorizeGroupMembership($group);
        abort_if($group->deleted, 404);

        $cycle = BillingCycle::cycleFor($group->closing_day, Carbon::now());
        $start = $cycle['start'];
        $end = $cycle['end'];

        $wasManuallyClosed = GroupCycleSnapshot::where('group_id', $groupId)
            ->where('cycle_start', $start->toDateString())
            ->whereNotNull('closed_manually_at')
            ->exists();

        foreach ($this->cycles()->entries($groupId, $start, $end) as $entry) {
            if ($entry['expense']->expense_type === 'FIXED') {
                $this->materializeFixedOccurrenceQuota($entry['expense'], $entry['date']);
            }
        }

        $summary = $this->cycles()->compute($group, $start, $end);

        $snapshot = GroupCycleSnapshot::updateOrCreate(
            ['group_id' => $groupId, 'cycle_start' => $start->toDateString()],
            [
                'cycle_end' => $end->toDateString(),
                'totals' => $summary['totals'],
                'expenses' => $summary['expenses'],
                'balances' => $summary['balances'],
                'settlements' => $summary['settlements'],
                'closed_manually_at' => Carbon::now(),
                'reopened_at' => null,
            ]
        );

        // Fechar um mês que já está todo pago e com todos os acertos
        // confirmados sela o ciclo direto (sem passar por `closed_manually`).
        $sealed = $this->sealCycleIfSettled($group, $groupId, $start, $end);

        if ($sealed) {
            $snapshot->refresh();
        }

        // Fechamento manual "de verdade" (não selou direto — isso já dispara
        // `cycle_settled` no `sealCycleIfSettled`) e não é um re-fechamento.
        if (! $sealed && ! $wasManuallyClosed) {
            Notifier::cycleClosed($group, $start, auth()->id(), auth()->user()->name);
        }

        return response()->json([
            'cycle' => [
                'start' => $start->toDateString(),
                'end' => $end->toDateString(),
                'closes_at' => BillingCycle::closesAt($end)->toDateString(),
                'status' => $sealed ? 'closed' : 'closed_manually',
                'settled' => $sealed,
            ],
            'totals' => $snapshot->totals,
            'expenses' => $this->withPrepayments($group, $start, $snapshot->expenses),
            'balances' => $snapshot->balances,
            'settlements' => $this->cycles()->withConfirmations($groupId, $start, $snapshot->settlements, auth()->id()),
        ]);
    }

    /**
     * Reabertura de um fechamento manual ainda vigente. Só encontra algo pra
     * reabrir quando o fechamento manual pertence à competência que contém
     * "agora" — depois da virada do mês, a competência antiga simplesmente
     * não é mais a que este método consulta (sem precisar de uma checagem
     * extra de `BillingCycle`), então "reabrir competência antiga" já falha
     * por não achar snapshot nenhum aqui.
     */
    public function reopen($groupId)
    {
        $group = Group::findOrFail($groupId);
        $this->authorizeGroupMembership($group);
        abort_if($group->deleted, 404);

        $cycle = BillingCycle::cycleFor($group->closing_day, Carbon::now());
        $start = $cycle['start'];
        $end = $cycle['end'];

        $snapshot = GroupCycleSnapshot::where('group_id', $groupId)
            ->where('cycle_start', $start->toDateString())
            ->first();

        if ($snapshot && $snapshot->isSealed()) {
            return response()->json(['error' => 'Esta competência já foi encerrada.'], 422);
        }

        if (! $snapshot || ! $snapshot->isManuallyClosedAndActive()) {
            return response()->json(['error' => 'Não há fechamento manual ativo para reabrir nesta competência.'], 422);
        }

        $snapshot->update(['reopened_at' => Carbon::now()]);

        $summary = $this->cycles()->compute($group, $start, $end);

        return response()->json([
            'cycle' => ['start' => $start->toDateString(), 'end' => $end->toDateString(), 'closes_at' => BillingCycle::closesAt($end)->toDateString(), 'status' => 'open', 'settled' => false],
            'totals' => $summary['totals'],
            'expenses' => $this->withPrepayments($group, $start, $summary['expenses']),
            'balances' => $summary['balances'],
            'settlements' => $this->cycles()->withConfirmations($groupId, $start, $summary['settlements'], auth()->id()),
        ]);
    }

    /**
     * Histórico paginado de ciclos já fechados por data (anteriores à
     * competência vigente) — usado pela tela de Relatórios. Só lê
     * `GroupCycleSnapshot` já persistidos (nunca recalcula), no mesmo formato
     * que `summary()` devolve para a competência vigente, mas sempre com
     * `status: 'closed'`. A competência vigente nunca aparece aqui, mesmo
     * fechada manualmente (`close()`) — fechamento manual é reversível
     * (`reopen()`), então não é "histórico" imutável.
     */
    public function cycleHistory($groupId, Request $request)
    {
        $group = Group::findOrFail($groupId);
        $this->authorizeGroupMembership($group);

        $currentStart = BillingCycle::cycleFor($group->closing_day, Carbon::now())['start'];

        // Só ciclo selado (totalmente quitado) é "histórico" imutável de
        // Relatórios; um ciclo fechado ainda com pendência fica na navegação
        // principal (`focus-cycle`), não aqui.
        $paginator = GroupCycleSnapshot::where('group_id', $groupId)
            ->where('cycle_start', '<', $currentStart->toDateString())
            ->whereNotNull('settled_at')
            ->orderByDesc('cycle_start')
            ->paginate(10);

        $paginator->getCollection()->transform(fn (GroupCycleSnapshot $snapshot) => [
            'cycle' => [
                'start' => $snapshot->cycle_start->toDateString(),
                'end' => $snapshot->cycle_end->toDateString(),
                'status' => 'closed',
            ],
            'totals' => $snapshot->totals,
            'expenses' => $snapshot->expenses,
            'balances' => $snapshot->balances,
            'settlements' => $snapshot->settlements,
        ]);

        return response()->json($paginator);
    }

    /**
     * Marca como paga a ocorrência desta despesa numa competência. Só o credor
     * (`user_payer_id`) pode confirmar o pagamento, e — desde a feature
     * `20260902-pagamento-ciclo-fechado` — pode fazê-lo a qualquer momento,
     * inclusive numa competência já fechada (por data ou manualmente). O
     * parâmetro opcional `cycles_ago` (>= 0, default 0) escolhe a competência
     * alvo; `cycles_ago >= 0` nunca resolve para uma competência futura, então
     * não há guard de "futuro" aqui. Despesa `FIXED` nasce sem Quota na
     * competência — materializa antes de marcar.
     *
     * Ao quitar a última pendência da competência, sela o ciclo
     * (`sealCycleIfSettled`): a partir daí ele vira histórico imutável.
     *
     * Comprovante (`comprovante`, foto) e descrição (`descricao`, texto livre
     * de até 500 caracteres) são ambos opcionais no contrato da API. A regra
     * "foto OU descrição" é da interface web (`PaymentProofDialog`), que não
     * deixa confirmar sem um dos dois; o servidor segue permissivo porque
     * exigir isto aqui seria mudança breaking de contrato em produção
     * (`00-constitution.md` §4.1) — decisão D1 em
     * `docs/feature/concluidas/202610/20261021-comprovante-ao-marcar-paga/specify.md` §3.3.
     * Um novo `pay()` sem `descricao` não apaga a nota que já existe; só
     * `unpay()` limpa. Um novo `pay()` com foto nova apaga do disco a foto
     * anterior (depois de o banco apontar para a nova).
     */
    public function pay($expenseId, Request $request)
    {
        $expense = $this->findExpenseForMember($expenseId);

        if (auth()->id() !== $expense->user_payer_id) {
            abort(403, 'Só o credor pode marcar esta despesa como paga.');
        }

        $data = $request->validate([
            'comprovante' => 'nullable|'.ProofStorage::UPLOAD_RULE,
            // Trim e "" → null vêm dos middlewares globais (TrimStrings e
            // ConvertEmptyStringsToNull, `Http/Kernel.php`); `max` conta caracteres.
            'descricao' => 'nullable|string|max:500',
            'cycles_ago' => 'nullable|integer|min:0',
        ], ProofStorage::UPLOAD_MESSAGES);

        $group = $expense->group;
        $cycle = BillingCycle::cycleFor($group->closing_day, Carbon::now(), $data['cycles_ago'] ?? 0);

        $quota = $this->resolveQuotaForCycle($expense, $cycle['start'], $cycle['end']);

        if (! $quota) {
            return response()->json(['error' => 'Esta despesa não tem ocorrência nessa competência.'], 422);
        }

        $update = [
            'paid' => true,
            'paid_at' => Carbon::now(),
            'paid_by' => auth()->id(),
        ];

        if (! empty($data['comprovante'])) {
            $update['payment_proof_path'] = ProofStorage::store($request->file('comprovante'), $expense->group_id);
        }

        // `filled()`, não `empty()`: `empty("0")` é verdadeiro e descartaria a
        // descrição "0" (válida) sem erro.
        if (filled($data['descricao'] ?? null)) {
            $update['payment_note'] = $data['descricao'];
        }

        // A quota é travada e relida na hora de gravar (feature
        // 20261222-update-despesa-sem-corrida-com-pagamento, R4): o `update()` da despesa pode ter apagado
        // e recriado as quotas entre a resolução acima e este ponto, e um `UPDATE` por id numa linha que
        // já não existe devolveria sucesso sem gravar nada. `$wasPaid` e o comprovante anterior vêm da
        // linha travada, não da lida antes.
        $written = DB::transaction(function () use ($quota, $update) {
            $locked = Quota::whereKey($quota->id)->lockForUpdate()->first();

            if ($locked === null) {
                return null;
            }

            $wasPaid = (bool) $locked->paid;
            $previousProofPath = $locked->payment_proof_path;

            $locked->update($update);

            return [$locked, $wasPaid, $previousProofPath];
        });

        if ($written === null) {
            // O arquivo já foi gravado em disco e nenhuma quota aponta para ele: sai agora, sem ficar órfão.
            if (array_key_exists('payment_proof_path', $update)) {
                ProofStorage::deleteIfUnreferenced($update['payment_proof_path']);
            }

            return response()->json(['error' => 'A despesa foi alterada enquanto o pagamento era enviado. Atualize a tela e tente de novo.'], 409);
        }

        [$quota, $wasPaid, $previousProofPath] = $written;

        // Foto trocada num `pay()` repetido: o arquivo anterior sai do disco só
        // depois de o banco apontar para o novo (nunca perde o comprovante se a
        // gravação falhar). Sem isto o antigo ficava órfão no disco privado
        // (feature `20261022-editar-comprovante-depois-de-paga`, R9). Só sai se
        // nenhuma outra quota o usa: uma compra paga no cadastro aponta várias
        // quotas para o mesmo arquivo (feature `20261027-pagamento-no-cadastro-despesa`, R18).
        if (array_key_exists('payment_proof_path', $update)
            && $previousProofPath
            && $previousProofPath !== $update['payment_proof_path']) {
            ProofStorage::deleteIfUnreferenced($previousProofPath);
        }

        $this->sealCycleIfSettled($group, $group->id, $cycle['start'], $cycle['end']);

        // Só na transição não-paga → paga: re-`pay()` do mesmo quota (ex.:
        // trocar o comprovante) não gera notificação nova.
        if (! $wasPaid) {
            Notifier::expensePaid($expense, $quota);
        }

        // Comprovante anexado pelo credor → avisa os pagadores por WhatsApp,
        // depois da resposta (não segura o request, não quebra o pagamento se
        // a Meta estiver fora). No-op se a feature está desligada.
        if (array_key_exists('payment_proof_path', $update)) {
            $quotaId = $quota->id;

            dispatch(function () use ($quotaId) {
                $quota = Quota::with('expense.payers', 'expense.payer')->find($quotaId);

                if ($quota) {
                    WhatsAppNotifier::expenseProofPaid($quota);
                }
            })->afterResponse();
        }

        return response()->json($quota->fresh()->load('expense'));
    }

    /**
     * Desfaz o pagamento da ocorrência desta despesa numa competência. Mesmas
     * regras de `pay`: só o credor, a qualquer momento (inclusive competência
     * fechada), com `cycles_ago` (>= 0, default 0) escolhendo o alvo. Ao
     * contrário de `pay`, não materializa `Quota` de `FIXED` sob demanda —
     * uma ocorrência ainda virtual nunca está paga (`CycleSummaryService::entries`
     * projeta `paid: false` até existir uma Quota real), então não há o que
     * desfazer nesse caso.
     *
     * Se o `unpay` quebra a quitação total de um ciclo já selado, dessela
     * (`unsealIfBroken`): o ciclo volta a ser recalculado ao vivo.
     *
     * Se a quota tinha comprovante, apaga o arquivo do disco, e a descrição
     * (`payment_note`) é limpa junto — um pagamento desfeito não deve manter
     * "prova" nem observação de um estado que não vale mais.
     */
    public function unpay($expenseId, Request $request)
    {
        $expense = $this->findExpenseForMember($expenseId);

        if (auth()->id() !== $expense->user_payer_id) {
            abort(403, 'Só o credor pode desfazer o pagamento desta despesa.');
        }

        $data = $request->validate([
            'cycles_ago' => 'nullable|integer|min:0',
        ]);

        $group = $expense->group;
        $cycle = BillingCycle::cycleFor($group->closing_day, Carbon::now(), $data['cycles_ago'] ?? 0);

        $quota = $expense->quotas()
            ->whereBetween('date_expected', [$cycle['start']->toDateString(), $cycle['end']->toDateString()])
            ->first();

        if (! $quota || ! $quota->paid) {
            return response()->json(['error' => 'Esta despesa não está paga nessa competência.'], 422);
        }

        // A parcela é travada e relida, e o adiantamento conferido sob a trava: um envio que acabou de
        // gravar não passa entre a checagem e o `update` (feature 20261129-adiantamento-de-parcela, TASK-707).
        // A ordem (parcela, depois adiantamento) é a de `submit` e da decisão.
        $previousProofPath = null;
        $refusal = DB::transaction(function () use ($quota, $group, &$previousProofPath) {
            $quota = Quota::whereKey($quota->id)->lockForUpdate()->first();

            if ($quota === null || ! $quota->paid) {
                return 'Esta despesa não está paga nessa competência.';
            }

            if (app(QuotaPrepaymentService::class)->blocksQuotas($group, [$quota->id])) {
                return 'Esta parcela tem adiantamento e não pode ser alterada.';
            }

            $previousProofPath = $quota->payment_proof_path;

            $quota->update([
                'paid' => false,
                'paid_at' => null,
                'paid_by' => null,
                'payment_proof_path' => null,
                'payment_note' => null,
            ]);

            return null;
        });

        if ($refusal !== null) {
            return response()->json(['error' => $refusal], 422);
        }

        // O arquivo só sai do disco depois de o banco deixar de apontar para ele, e
        // só se nenhuma outra quota da compra o usa (feature
        // `20261027-pagamento-no-cadastro-despesa`, R18).
        ProofStorage::deleteIfUnreferenced($previousProofPath);

        $this->unsealIfBroken($group, $group->id, $cycle['start'], $cycle['end']);

        return response()->json($quota->fresh());
    }

    /**
     * Desfaz de uma vez o pagamento de uma compra parcelada paga no cadastro (feature
     * 20261027-pagamento-no-cadastro-despesa, R19 e D11). Só o credor, e só enquanto nenhuma
     * parcela paga estiver em ciclo encerrado; depois disso a compra é histórico e nada muda.
     * O `unpay` por parcela segue como sempre e não alcança parcelas futuras; este alcança.
     *
     * O arquivo de comprovante, compartilhado pelas parcelas, só sai do disco depois do commit
     * e só se nenhuma outra quota o usa (R18).
     */
    public function undoPurchase($expenseId)
    {
        $expense = $this->findExpenseForMember($expenseId);

        if (auth()->id() !== $expense->user_payer_id) {
            abort(403, 'Só o credor pode desfazer o pagamento desta compra.');
        }

        try {
            $result = $this->payments()->undoPurchase($expense);
        } catch (PurchaseUndoRefused $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        foreach ($result['paths'] as $path) {
            ProofStorage::deleteIfUnreferenced($path);
        }

        return response()->json([
            'message' => 'Pagamento da compra desfeito.',
            'quotas_cleared' => $result['cleared'],
        ]);
    }

    /**
     * Edita a foto do comprovante e a descrição de uma despesa JÁ paga, sem
     * desfazer o pagamento (feature `20261022-editar-comprovante-depois-de-paga`).
     * Só o credor (`user_payer_id`); `cycles_ago` (>= 0, default 0) escolhe a
     * competência, como em `pay()`/`unpay()`.
     *
     * A edição é parcial: `comprovante` (arquivo) troca a foto,
     * `remover_comprovante` verdadeiro a remove, e `descricao` presente
     * (inclusive `null` ou `""`) substitui ou limpa a descrição; o que não vem
     * fica como está. O estado final precisa ter foto OU descrição (422 senão).
     * Ao contrário de `pay()`, esta rota é nova e é estrita.
     *
     * Não altera `paid`, `paid_at` nem `paid_by` e não notifica ninguém nem
     * recalcula a selagem do ciclo: o estado de pago não muda. Recusa ciclo
     * selado (a cópia congelada do ciclo é imutável; para corrigir, o credor
     * desfaz o pagamento, o que já dessela) e não materializa ocorrência `FIXED`
     * (uma ocorrência virtual nunca está paga).
     *
     * Todas as recusas acontecem ANTES de gravar qualquer arquivo. Na gravação,
     * o arquivo anterior só sai do disco depois de o banco apontar para o novo;
     * se o `update` falhar, o arquivo novo é apagado e o antigo permanece.
     */
    public function updatePaymentProof($expenseId, Request $request)
    {
        $expense = $this->findExpenseForMember($expenseId);

        if (auth()->id() !== $expense->user_payer_id) {
            abort(403, 'Só o credor pode editar o comprovante desta despesa.');
        }

        $data = $request->validate([
            'comprovante' => 'nullable|'.ProofStorage::UPLOAD_RULE,
            // Multipart envia '1'; JSON envia true. A string "true" não passa em `boolean`.
            'remover_comprovante' => 'nullable|boolean',
            // Trim e "" → null vêm dos middlewares globais (`Http/Kernel.php`).
            'descricao' => 'nullable|string|max:500',
            'cycles_ago' => 'nullable|integer|min:0',
        ], ProofStorage::UPLOAD_MESSAGES);

        $remove = $request->boolean('remover_comprovante');

        if ($request->hasFile('comprovante') && $remove) {
            return response()->json(['error' => 'Não é possível enviar uma foto nova e remover a foto na mesma edição.'], 422);
        }

        $group = $expense->group;
        $cycle = BillingCycle::cycleFor($group->closing_day, Carbon::now(), $data['cycles_ago'] ?? 0);

        // Toda decisão que depende do estado da quota e a gravação acontecem sob
        // lock de linha (`for update`): se o `unpay` (ou outra edição) estiver
        // no meio, esperamos o commit dele e relemos o estado, em vez de gravar
        // foto e descrição numa quota que acabou de ser despaga (achado B2 da
        // revisão de segurança, TASK-462). Não usamos a contagem de linhas
        // afetadas de um `update ... where paid`: em MySQL um `update` sem mudança
        // de valor devolve 0 e recusaria uma edição legítima sem alteração.
        $outcome = DB::transaction(function () use ($request, $expense, $group, $cycle, $data, $remove) {
            // Mesma busca de `unpay()`: não materializa `FIXED`.
            $quota = $expense->quotas()
                ->whereBetween('date_expected', [$cycle['start']->toDateString(), $cycle['end']->toDateString()])
                ->lockForUpdate()
                ->first();

            if (! $quota || ! $quota->paid) {
                return response()->json(['error' => 'Esta despesa não está paga nessa competência.'], 422);
            }

            $snapshot = GroupCycleSnapshot::where('group_id', $group->id)
                ->where('cycle_start', $cycle['start']->toDateString())
                ->first();

            if ($snapshot && $snapshot->isSealed()) {
                return response()->json(['error' => 'Esta competência já foi encerrada. Desfaça o pagamento para corrigir o comprovante.'], 422);
            }

            $newNote = $request->has('descricao') ? ($data['descricao'] ?? null) : $quota->payment_note;
            $willHaveProof = $request->hasFile('comprovante') || ($quota->payment_proof_path && ! $remove);

            // `filled()`, não `empty()`: `empty("0")` descartaria a descrição "0".
            if (! $willHaveProof && ! filled($newNote)) {
                return response()->json(['error' => 'Informe a foto do comprovante ou uma descrição do pagamento.'], 422);
            }

            $previousPath = $quota->payment_proof_path;
            $newPath = $request->hasFile('comprovante')
                ? ProofStorage::store($request->file('comprovante'), $expense->group_id)
                : null;

            $update = ['payment_note' => $newNote];

            if ($newPath) {
                $update['payment_proof_path'] = $newPath;
            } elseif ($remove) {
                $update['payment_proof_path'] = null;
            }

            try {
                $quota->update($update);
            } catch (\Throwable $e) {
                // O banco não apontou para o arquivo novo: não deixa órfão.
                ProofStorage::delete($newPath);

                throw $e;
            }

            return [$quota, $previousPath, $update];
        });

        if ($outcome instanceof \Illuminate\Http\JsonResponse) {
            return $outcome;
        }

        [$quota, $previousPath, $update] = $outcome;

        // Só depois do commit: se a transação desse rollback, o arquivo antigo
        // continuaria referenciado e não pode ter sido apagado. E só se nenhuma
        // outra quota o usa (compra paga no cadastro, R18).
        if (array_key_exists('payment_proof_path', $update)
            && $previousPath
            && $previousPath !== $update['payment_proof_path']) {
            ProofStorage::deleteIfUnreferenced($previousPath);
        }

        return response()->json($quota->fresh());
    }

    /**
     * Confirma que o usuário autenticado (devedor) pagou via Pix o valor
     * líquido que deve a `to_user_id` num ciclo — conceito distinto de
     * `pay()`/`unpay()`, que confirmam uma despesa específica do lado do
     * credor. O comprovante aqui é obrigatório (é o conteúdo da ação, não
     * um anexo opcional como em `pay()`). A descrição (`descricao`, até 500
     * caracteres) é opcional e vai para `note`; reenviar substitui foto e nota.
     *
     * Desde a feature `20260902-pagamento-ciclo-fechado`, o acerto do devedor
     * só é aceito quando a competência-alvo está **fechada** (`closed` por data
     * ou fechamento manual ativo) — enquanto aberta, os valores ainda podem
     * mudar. `cycles_ago` (>= 0, default 0) escolhe a competência. Só aceita se
     * existir de fato um settlement `from_user_id === auth()->id()` pra esse
     * `to_user_id` naquela competência. Reenviar substitui o comprovante
     * anterior (`updateOrCreate` — sem endpoint de "desfazer", ver
     * docs/feature/concluidas/202608/20260825-pagamentos-grid-pix/specify.md §4). Ao confirmar o
     * último acerto pendente de um ciclo já todo pago, sela o ciclo.
     *
     * `from_user_id` (opcional, feature 20261109-responsavel-do-devedor): o devedor de quem é o
     * comprovante. Sem ele, ou igual ao usuário autenticado, o devedor é quem chama, como sempre. Por
     * outro devedor, exige o vínculo "quem paga por quem" (403 sem ele, antes de gravar arquivo ou
     * linha). O acerto continua sendo do devedor: `confirmed_by` guarda quem enviou (nulo = o próprio
     * devedor) e o último a enviar vence.
     *
     * Feature 20261110-quem-paga-se-declara-e-credor-recusa: o comprovante que o credor **aceitou** é
     * definitivo (422 "Este comprovante já foi aceito.", antes de gravar o arquivo e de novo, com a linha
     * travada, na gravação). Reenviar limpa `accepted_at` e `refused_at`, e o credor é avisado do reenvio
     * de um comprovante que ele recusou. O devedor que reenvia por cima do de um responsável o assume
     * (`confirmed_by` nulo).
     *
     * Feature 20261114-historico-de-comprovantes-e-justificativa: o comprovante substituído vai ao histórico
     * **com o arquivo** (nada o apaga, R2), e o teto de 10 entradas por par e ciclo barra o envio, o reenvio
     * e o primeiro envio **antes de gravar o arquivo** (422 "O limite de comprovantes guardados deste acerto
     * foi atingido.").
     */
    public function confirmSettlement(Request $request, $groupId)
    {
        $group = Group::findOrFail($groupId);
        $this->authorizeGroupMembership($group);

        $data = $request->validate([
            'to_user_id' => 'required|integer|exists:ex_users,id',
            'from_user_id' => 'nullable|integer|exists:ex_users,id',
            'comprovante' => 'required|'.ProofStorage::UPLOAD_RULE,
            // Opcional; trim e "" → null vêm dos middlewares globais.
            'descricao' => 'nullable|string|max:500',
            'cycles_ago' => 'nullable|integer|min:0',
        ], ProofStorage::UPLOAD_MESSAGES);

        // Quem paga por outra pessoa (feature 20261109-responsavel-do-devedor, R6): sem `from_user_id`,
        // ou igual ao de quem chama, o devedor é quem chama. Por outro devedor, exige o vínculo (este
        // grupo, esse devedor, quem chama); sem ele, 403 **antes** de qualquer consulta de ciclo e de
        // gravar arquivo ou linha.
        $debtorId = (int) ($data['from_user_id'] ?? auth()->id());

        if ($debtorId !== auth()->id() && ! $this->responsibles()->canPayFor((int) $groupId, auth()->id(), $debtorId)) {
            abort(403, 'Você não pode pagar por esse membro.');
        }

        $cycle = BillingCycle::cycleFor($group->closing_day, Carbon::now(), $data['cycles_ago'] ?? 0);

        $snapshot = GroupCycleSnapshot::where('group_id', $groupId)
            ->where('cycle_start', $cycle['start']->toDateString())
            ->first();

        $cycleIsClosed = $cycle['status'] === 'closed'
            || ($cycle['status'] === 'open' && $snapshot && $snapshot->isManuallyClosedAndActive());

        if (! $cycleIsClosed) {
            return response()->json(['error' => 'O acerto só pode ser confirmado depois que a competência é fechada.'], 422);
        }

        if ($snapshot && $snapshot->isSealed()) {
            return response()->json(['error' => 'Esta competência já foi encerrada.'], 422);
        }

        $summary = $this->cycles()->compute($group, $cycle['start'], $cycle['end']);

        $settlement = collect($summary['settlements'])->first(
            fn ($s) => $s['from_user_id'] === $debtorId && $s['to_user_id'] === (int) $data['to_user_id']
        );

        if (! $settlement) {
            return response()->json(['error' => 'Não há valor a pagar para esse credor nesta competência.'], 422);
        }

        $key = [
            'group_id' => $groupId,
            'cycle_start' => $cycle['start']->toDateString(),
            'from_user_id' => $debtorId,
            'to_user_id' => $data['to_user_id'],
        ];

        $existing = SettlementConfirmation::where($key)->first();

        // Quem enviou: nulo quando é o próprio devedor. O último a enviar vence (R7, R8), com duas exceções
        // que valem antes de gravar o arquivo: o comprovante aceito pelo credor é definitivo (R8) e o do
        // próprio devedor só ele substitui (revisão de segurança da TASK-605): quem paga por outra pessoa não
        // sobrescreve um comprovante "enviado".
        $paidOnBehalf = $debtorId !== auth()->id();
        $sentBy = $paidOnBehalf ? auth()->id() : null;

        $blockedBy = SettlementConfirmationService::resendBlockedBy($existing, $sentBy)
            ?? SettlementConfirmationService::historyBlockedBy($key, (int) auth()->id());
        if ($blockedBy !== null) {
            return response()->json(['error' => SettlementConfirmationService::blockedMessage($blockedBy)], 422);
        }

        $path = ProofStorage::store($request->file('comprovante'), (int) $groupId);

        try {
            // A gravação relê a linha com lock: se o credor aceitou entre a checagem acima e agora, ela
            // não grava (F6). Reenviar limpa `accepted_at` e `refused_at`.
            ['confirmation' => $confirmation, 'wasRefused' => $wasRefused, 'blockedBy' => $blockedBy]
                = $this->settlementConfirmations()->submitProof($key, [
                    'cycle_end' => $cycle['end']->toDateString(),
                    'amount' => $settlement['amount'],
                    'proof_path' => $path,
                    // Reenvio substitui o comprovante inteiro: sem `descricao` a nota
                    // anterior é limpa, igual à foto que é trocada.
                    'note' => $data['descricao'] ?? null,
                    'confirmed_at' => Carbon::now(),
                    'confirmed_by' => $sentBy,
                ], $existing !== null);
        } catch (\Throwable $e) {
            // O banco não apontou para o arquivo novo: não deixa órfão.
            ProofStorage::delete($path);

            throw $e;
        }

        if ($confirmation === null) {
            ProofStorage::delete($path);

            return response()->json(['error' => SettlementConfirmationService::blockedMessage((string) $blockedBy)], 422);
        }

        $this->sealCycleIfSettled($group, $groupId, $cycle['start'], $cycle['end']);

        // Ninguém é avisado da ação que ele mesmo fez (R12, item 143): o credor que é o responsável do
        // devedor e envia o comprovante não recebe nem o sino nem o WhatsApp sobre o próprio envio.
        $creditorIsSender = (int) $data['to_user_id'] === (int) auth()->id();

        // Na 1ª confirmação desse par no ciclo, ou no reenvio de um comprovante que o credor recusou
        // (ele precisa saber que há um novo para decidir). Reenviar um que não foi recusado não avisa de
        // novo.
        $firstOrAfterRefusal = $confirmation->wasRecentlyCreated || $wasRefused;

        if (! $creditorIsSender && $firstOrAfterRefusal) {
            // O acerto é do devedor: é o nome dele que o credor lê (`actorName`). Quem pagou por ele, se foi
            // outra pessoa, vai em `paidByName` (R10).
            Notifier::settlementConfirmed(
                $group,
                (int) $data['to_user_id'],
                $paidOnBehalf ? User::find($debtorId)?->name : auth()->user()->name,
                $settlement['amount'],
                $cycle['start'],
                $paidOnBehalf ? auth()->user()->name : null,
            );
        }

        // Devedor (ou quem paga por ele) confirmou o acerto com comprovante → avisa o credor por
        // WhatsApp, depois da resposta, menos quando o próprio credor enviou. No-op se a feature está
        // desligada. O devedor que reenvia o próprio comprovante avisa de novo, como sempre; quem envia
        // **por outra pessoa** segue a regra do sino (só na 1ª vez e depois de uma recusa): com o vínculo sem
        // aceite do devedor, qualquer membro poderia, senão, encher o WhatsApp do credor (revisão de
        // segurança da TASK-605).
        if (! $creditorIsSender && (! $paidOnBehalf || $firstOrAfterRefusal)) {
            $confirmationId = $confirmation->id;

            dispatch(function () use ($confirmationId) {
                $confirmation = SettlementConfirmation::with('fromUser', 'toUser')->find($confirmationId);

                if ($confirmation) {
                    WhatsAppNotifier::settlementProofConfirmed($confirmation);
                }
            })->afterResponse();
        }

        return response()->json($confirmation->fresh());
    }

    /**
     * Um ciclo [start, end] está "totalmente quitado" quando toda entrada da
     * competência está paga (`totals.pending == 0`) E todo par de `settlements`
     * tem um comprovante que vale (só o do devedor e o de responsável aceito, nunca o
     * recusado; veja `CycleSummaryService::summaryIsFullySettled`). Ciclo sem entradas
     * conta como quitado. Base da selagem (`sealCycleIfSettled`) e do endpoint
     * focus-cycle — ver docs/feature/concluidas/202609/20260902-pagamento-ciclo-fechado/plan.md §0.3.
     *
     * A regra mora em `CycleSummaryService::isFullySettled`. Este método fino
     * continua aqui porque `ExpenseControllerCycleIsFullySettledTest` o chama
     * por reflexão (`new ReflectionMethod(ExpenseController::class, ...)`).
     */
    private function cycleIsFullySettled(Group $group, $groupId, Carbon $start, Carbon $end): bool
    {
        return $this->cycles()->isFullySettled($group, $start, $end);
    }

    /**
     * Resolvido pelo container, sem construtor: os testes instanciam o
     * controller com `new ExpenseController` (reflexão), então ele não pode
     * exigir argumentos.
     */
    private function cycles(): CycleSummaryService
    {
        return app(CycleSummaryService::class);
    }

    /**
     * Gravação do comprovante de acerto com a linha travada (feature 20261110-quem-paga-se-declara-e-
     * credor-recusa). Resolvido pelo container, sem construtor, pelo mesmo motivo de `cycles()`.
     */
    private function settlementConfirmations(): SettlementConfirmationService
    {
        return app(SettlementConfirmationService::class);
    }

    /**
     * Regras do pagamento registrado no cadastro (feature
     * 20261027-pagamento-no-cadastro-despesa). Resolvido pelo container, sem
     * construtor, pelo mesmo motivo de `cycles()`.
     */
    private function payments(): ExpensePaymentService
    {
        return app(ExpensePaymentService::class);
    }

    /**
     * Regras de "quem paga por quem" (feature 20261109-responsavel-do-devedor). Resolvido pelo
     * container, sem construtor, pelo mesmo motivo de `cycles()` e `payments()`.
     */
    private function responsibles(): MemberResponsibleService
    {
        return app(MemberResponsibleService::class);
    }

    /**
     * Se o ciclo [start, end] está totalmente quitado, congela a foto num `GroupCycleSnapshot` e avisa o
     * grupo na transição para selado. Devolve `true` se selou, `false` se ainda há pendência.
     *
     * A regra mora em `CycleSealingService::sealIfSettled` (a rota de aceite do comprovante também sela,
     * feature 20261110-quem-paga-se-declara-e-credor-recusa, plan §2). Este método fino continua aqui
     * porque `pay`, `confirmSettlement`, `close` e o `focus` o chamam desde antes da extração.
     */
    private function sealCycleIfSettled(Group $group, $groupId, Carbon $start, Carbon $end): bool
    {
        return app(CycleSealingService::class)->sealIfSettled($group, $start, $end);
    }

    /**
     * Se o ciclo [start, end] tinha um snapshot selado mas deixou de estar
     * totalmente quitado (ex.: o credor desfez um pagamento), limpa
     * `settled_at` — o ciclo volta a ser recalculado ao vivo em `summary()` e
     * reentra na rotação do focus-cycle. No-op se não há snapshot, se não está
     * selado, ou se continua quitado.
     */
    private function unsealIfBroken(Group $group, $groupId, Carbon $start, Carbon $end): void
    {
        $snapshot = GroupCycleSnapshot::where('group_id', $groupId)
            ->where('cycle_start', $start->toDateString())
            ->first();

        if ($snapshot && $snapshot->isSealed() && ! $this->cycleIsFullySettled($group, $groupId, $start, $end)) {
            $snapshot->update(['settled_at' => null]);
        }
    }

    /**
     * Congela a ocorrência mensal de uma despesa FIXED numa Quota real, usando
     * o `total_value` vigente no momento da chamada. Chamar de novo para o
     * mesmo mês não duplica — devolve a Quota já materializada. A partir daqui,
     * essa competência passa a ler o valor congelado (via `CycleSummaryService::entries`),
     * independente de o `total_value` da despesa mudar depois.
     */
    private function materializeFixedOccurrenceQuota(Expense $expense, Carbon $occurrenceDate): Quota
    {
        $existing = $expense->quotas()
            ->whereDate('date_expected', $occurrenceDate->toDateString())
            ->first();

        if ($existing) {
            return $existing;
        }

        return $expense->quotas()->create([
            'date_expected' => $occurrenceDate->toDateString(),
            'number' => 1,
            'paid' => false,
            'value_quota' => $expense->total_value,
        ]);
    }

    /**
     * Quota que representa esta despesa na competência [start, end] — para
     * `FIXED`, materializa a ocorrência se ainda não existir; para as demais,
     * a Quota já existe desde a criação (uma por competência, por design).
     * `null` se a despesa não tiver ocorrência nessa competência (ex.: FIXED
     * cuja recorrência já foi cortada antes dela). A competência pode ser
     * passada (`cycles_ago > 0` em `pay()`), não só a vigente.
     */
    private function resolveQuotaForCycle(Expense $expense, Carbon $start, Carbon $end): ?Quota
    {
        if ($expense->expense_type === 'FIXED') {
            $entry = $this->cycles()->entries($expense->group_id, $start, $end)
                ->first(fn (array $entry) => $entry['expense']->id === $expense->id);

            return $entry ? $this->materializeFixedOccurrenceQuota($expense, $entry['date']) : null;
        }

        return $expense->quotas()
            ->whereBetween('date_expected', [$start->toDateString(), $end->toDateString()])
            ->first();
    }

    private function findExpenseForMember($id): Expense
    {
        $expense = Expense::where('deleted', false)->findOrFail($id);
        $group = Group::findOrFail($expense->group_id);
        $this->authorizeGroupMembership($group);

        return $expense;
    }

    /**
     * Regra de `suggested_category` no cadastro e na edição: opcional, `null` vale, e só as chaves de
     * `SpendingCategory` (a mesma lista de Meus gastos).
     *
     * @return array<int, mixed>
     */
    private function suggestedCategoryRules(): array
    {
        return ['sometimes', 'nullable', 'string', Rule::in(SpendingCategory::keys())];
    }

    private function authorizeExpenseOwner(Expense $expense): void
    {
        $isOwner = auth()->id() === $expense->user_creator_id || auth()->id() === $expense->user_payer_id;

        abort_unless($isOwner, 403);
    }
}
