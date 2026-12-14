<?php

namespace App\Services;

use App\Models\Group;
use App\Models\QuotaPrepayment;
use App\Models\User;
use App\Support\ContactPrivacy;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Visão pessoal por grupo: para cada grupo do usuário, no ciclo em foco, o que
 * ele deve (e a quem), o que tem a receber (e de quem), os itens do ciclo de
 * que participa e as flags de ação, tudo calculado aqui para o cliente não
 * recompor rateio, ciclo nem permissão. Ver
 * docs/feature/concluidas/202610/20261010-painel-financeiro-pessoal/plan.md §1.3.
 *
 * Só lê: usa `CycleSummaryService::view()`, que não sela nem notifica.
 * "Devo" e "a receber" são o acerto **líquido** par a par (`settlements`), o
 * valor que a pessoa de fato transfere; "Paga/Pendente" nos itens é só
 * informação (o que o credor marcou) e nunca entra nesses totais.
 */
class PersonalOverviewService
{
    /**
     * Teto de grupos calculados por chamada (decisão D9 do specify): o custo é
     * linear no número de grupos, e ninguém controla em quantos grupos é
     * colocado (item 083 do backlog). Com o teto, o pior caso fica fixo.
     */
    public const MAX_GROUPS = 50;

    public function __construct(private readonly CycleSummaryService $cycles) {}

    /**
     * @return array{user: array{id: int, name: string}, groups: array<int, array<string, mixed>>, truncated: bool}
     */
    public function forUser(User $user): array
    {
        // O escopo é a própria consulta: só grupos não deletados em que o
        // usuário é membro (mesmo filtro de GroupController::index). O teto é
        // aplicado aqui, ANTES de calcular, ou não limitaria custo nenhum: ficam
        // os grupos mais antigos (menor id), e grupos criados depois para encher
        // a lista são os que saem. A linha a mais só diz se houve corte.
        $groups = Group::where('deleted', 0)
            ->whereHas('members', fn ($query) => $query->where('user_id', $user->id))
            ->orderBy('id')
            ->limit(self::MAX_GROUPS + 1)
            ->with('members')
            ->get();

        $truncated = $groups->count() > self::MAX_GROUPS;

        $items = $groups->take(self::MAX_GROUPS)->map(fn (Group $group) => $this->forGroup($group, $user))->all();

        // Com algo em aberto primeiro, depois por nome (sem acento, sem caixa).
        usort($items, fn (array $a, array $b) => ($b['has_open'] <=> $a['has_open'])
            ?: strcasecmp(Str::ascii($a['group']['name']), Str::ascii($b['group']['name'])));

        return [
            'user' => ['id' => $user->id, 'name' => $user->name],
            'groups' => $items,
            'truncated' => $truncated,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function forGroup(Group $group, User $user): array
    {
        $cyclesAgo = $this->cycles->focus($group);
        $view = $this->cycles->view($group, $cyclesAgo);

        $cycle = $view['cycle'] + ['cycles_ago' => $cyclesAgo];
        $summary = $view['summary'];

        // Mesma condição de `confirmSettlement`: ciclo fechado (por data ou
        // manualmente) e ainda não selado.
        $canConfirm = in_array($cycle['status'], ['closed', 'closed_manually'], true) && ! $cycle['settled'];

        $members = $group->members->keyBy('id');
        $formerDebtors = $this->formerDebtors($summary['settlements'], $members, $user->id);
        $toPay = [];
        $toReceive = [];

        foreach ($summary['settlements'] as $settlement) {
            $fromId = (int) $settlement['from_user_id'];
            $toId = (int) $settlement['to_user_id'];

            if ($fromId === $user->id) {
                $toPay[] = [
                    'to_user' => $this->person($members, $toId, withContact: true, viewerId: $user->id),
                    'amount' => (float) $settlement['amount'],
                    'confirmed_at' => $settlement['confirmedAt'] ?? null,
                    'confirmed_proof_url' => $settlement['confirmedProofUrl'] ?? null,
                    'can_confirm' => $canConfirm,
                ];
            } elseif ($toId === $user->id) {
                $toReceive[] = [
                    'from_user' => $this->person($members, $fromId, withContact: false, formerMembers: $formerDebtors),
                    'amount' => (float) $settlement['amount'],
                    'confirmed_at' => $settlement['confirmedAt'] ?? null,
                    'confirmed_proof_url' => $settlement['confirmedProofUrl'] ?? null,
                ];
            }
        }

        $owe = $this->totals($toPay);
        $receive = $this->totals($toReceive);
        $myItems = $this->itemsOf($summary['expenses'], $group, $user->id, $this->ownPrepayments($group, $cycle['start'], $user->id));

        return [
            'group' => ['id' => $group->id, 'name' => $group->name],
            'cycle' => $cycle,
            'owe' => $owe,
            'receive' => $receive,
            'to_pay' => $toPay,
            'to_receive' => $toReceive,
            'my_items' => $myItems,
            'pending_items_count' => count(array_filter($myItems, fn (array $item) => ! $item['paid'])),
            'has_open' => $owe['open'] > 0 || $receive['open'] > 0,
        ];
    }

    /**
     * Soma dos acertos, dos já confirmados com comprovante e do que falta.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array{total: float, confirmed: float, open: float}
     */
    private function totals(array $rows): array
    {
        $total = round(array_sum(array_column($rows, 'amount')), 2);
        $confirmed = round(array_sum(array_column(
            array_filter($rows, fn (array $row) => $row['confirmed_at'] !== null),
            'amount'
        )), 2);

        return ['total' => $total, 'confirmed' => $confirmed, 'open' => round($total - $confirmed, 2)];
    }

    /**
     * Quem deve ao usuário e já não é membro do grupo (item 086, D6-B): o credor
     * precisa saber quem lhe deve, então esses devedores saem pelo nome. Uma só
     * consulta por grupo, e só quando há algum, para o caso comum não pagar nada.
     * Só `id` e `name` são lidos: e-mail, Pix e foto de quem saiu nunca passam daqui.
     *
     * @param  array<int, array<string, mixed>>  $settlements
     * @param  Collection<int, User>  $members
     * @return Collection<int, User>
     */
    private function formerDebtors(array $settlements, Collection $members, int $userId): Collection
    {
        $ids = [];

        foreach ($settlements as $settlement) {
            $fromId = (int) $settlement['from_user_id'];

            if ((int) $settlement['to_user_id'] === $userId && ! $members->has($fromId)) {
                $ids[] = $fromId;
            }
        }

        if ($ids === []) {
            return new Collection;
        }

        return User::whereIn('id', array_unique($ids))->get(['id', 'name'])->keyBy('id');
    }

    /**
     * A pessoa do outro lado de um acerto. Só o credor (a quem o usuário vai
     * pagar) leva e-mail e Pix, que o Pix precisa; o devedor não. Quem já não é
     * membro só tem o nome revelado, e só se vier em `$formerMembers`: o credor
     * que saiu segue `Desconhecido` e sem contato (TASK-432).
     *
     * O Pix do credor respeita a opção dele de mostrar o contato aos membros dos grupos (`ContactPrivacy`, feature
     * 20261212-privacidade-do-pix-e-whatsapp-aos-membros): com ela desligada sai `null` para quem pede (`$viewerId`), e
     * `has_pix` diz só se há chave gravada, que é o que o botão "Pagar via Pix" precisa. Sem `$viewerId` a conta falha
     * para o lado seguro (esconde). Quem saiu do grupo não tem chave nem `has_pix`.
     *
     * @param  Collection<int, User>  $members
     * @param  Collection<int, User>|null  $formerMembers
     * @return array<string, mixed>
     */
    private function person(Collection $members, int $userId, bool $withContact, ?Collection $formerMembers = null, ?int $viewerId = null): array
    {
        $member = $members->get($userId);

        $person = ['id' => $userId, 'name' => $member?->name ?? $formerMembers?->get($userId)?->name ?? 'Desconhecido'];

        if ($withContact) {
            $person += [
                'email' => $member?->email,
                'pix' => $member ? ContactPrivacy::pix($member, $viewerId) : null,
                'has_pix' => filled($member?->pix),
            ];
        }

        return $person + ['avatar_url' => $member?->avatar_url];
    }

    /**
     * Os itens do ciclo de que o usuário participa ou que ele pagou, sem as
     * parcelas retroativas nascidas quitadas (histórico, não dívida — a mesma
     * regra do cálculo dos acertos).
     *
     * `my_share` é líquida do adiantamento **aceito** do próprio usuário (a parte que ele já pagou e o credor
     * aceitou), de modo que a soma dos itens reconcilia com o acerto (`owe`); `my_share_prepaid` é esse valor
     * aceito e `prepayment` (`{status, amount}`) é o adiantamento do usuário em qualquer estado, ou nulo
     * (feature 20261129-adiantamento-de-parcela, plan §8). `paid` não muda.
     *
     * @param  array<int, array<string, mixed>>  $expenses
     * @param  array<int, array{status: string, amount: float}>  $ownPrepayments  por `expense_id`
     * @return array<int, array<string, mixed>>
     */
    private function itemsOf(array $expenses, Group $group, int $userId, array $ownPrepayments = []): array
    {
        // Para snapshot antigo, que só tem nomes. Nome repetido entre membros não
        // identifica ninguém: fica de fora do mapa, e o item não vai para nenhum
        // dos homônimos (falha fechado; `pluck('id', 'name')` daria ao último).
        $idsByName = $group->members
            ->groupBy('name')
            ->filter(fn (Collection $sameName) => $sameName->count() === 1)
            ->map(fn (Collection $sameName) => $sameName->first()->id);
        $items = [];

        foreach ($expenses as $expense) {
            if (! empty($expense['bornPaid'])) {
                continue;
            }

            $participantIds = $this->participantIds($expense, $idsByName);
            $creditorId = isset($expense['userPayerId']) ? (int) $expense['userPayerId'] : null;

            $isCreditor = $creditorId === $userId;
            $isParticipant = in_array($userId, $participantIds, true);

            if (! $isCreditor && ! $isParticipant) {
                continue;
            }

            $paid = (bool) $expense['paid'];
            $prepaid = $this->prepaidBy($expense, $userId);

            $items[] = [
                'expense_id' => (int) $expense['id'],
                'description' => $expense['description'],
                'date' => $expense['date'],
                'value' => (float) $expense['value'],
                'my_share' => $isParticipant ? round($this->shareOf($expense) - $prepaid, 2) : 0.0,
                'my_share_prepaid' => $prepaid,
                'prepayment' => $ownPrepayments[(int) $expense['id']] ?? null,
                'paid' => $paid,
                'role' => $isCreditor ? 'creditor' : 'debtor',
                'creditor' => ['id' => $creditorId, 'name' => $expense['payerName'] ?? null],
                'installment' => $this->installmentOf($expense),
                'can_pay' => $isCreditor && ! $paid,
                'can_unpay' => $isCreditor && $paid,
            ];
        }

        return $items;
    }

    /**
     * O adiantamento aceito de `$userId` na despesa (`expenses[].prepaid`, só com aceito), ou 0.
     *
     * @param  array<string, mixed>  $expense
     */
    private function prepaidBy(array $expense, int $userId): float
    {
        $sum = 0.0;

        foreach ($expense['prepaid'] ?? [] as $entry) {
            if ((int) ($entry['userId'] ?? 0) === $userId) {
                $sum += (float) $entry['amount'];
            }
        }

        return round($sum, 2);
    }

    /**
     * Os adiantamentos do próprio usuário no ciclo, por despesa, em qualquer estado (`expired` para o
     * pendente cujo ciclo deixou de decidir). Uma consulta por grupo.
     *
     * @return array<int, array{status: string, amount: float}>
     */
    private function ownPrepayments(Group $group, mixed $cycleStart, int $userId): array
    {
        $start = Carbon::parse($cycleStart);
        $rows = QuotaPrepayment::where('group_id', $group->id)
            ->where('user_id', $userId)
            ->where('cycle_start', $start->toDateString())
            ->get();

        if ($rows->isEmpty()) {
            return [];
        }

        $decidable = app(QuotaPrepaymentService::class)->isCycleDecidable($group, $start);

        return $rows->mapWithKeys(fn (QuotaPrepayment $row) => [
            (int) $row->expense_id => [
                'status' => $row->status() === QuotaPrepayment::STATUS_PENDING && ! $decidable ? 'expired' : $row->status(),
                'amount' => (float) $row->amount,
            ],
        ])->all();
    }

    /**
     * Ids dos participantes da despesa. Snapshots antigos não têm
     * `participantDetails`: nesse caso resolve pelos nomes, pelos membros do grupo.
     *
     * @param  array<string, mixed>  $expense
     * @param  Collection<string, int>  $idsByName
     * @return array<int, int>
     */
    private function participantIds(array $expense, Collection $idsByName): array
    {
        $details = $expense['participantDetails'] ?? [];

        if (! empty($details)) {
            return array_map(fn (array $participant) => (int) $participant['id'], $details);
        }

        $ids = [];
        foreach ($expense['participants'] ?? [] as $name) {
            if ($idsByName->has($name)) {
                $ids[] = (int) $idsByName->get($name);
            }
        }

        return $ids;
    }

    /**
     * A parte de cada participante: o `valuePerPerson` do ciclo, ou valor ÷
     * participantes quando o snapshot é antigo demais para trazê-lo.
     *
     * @param  array<string, mixed>  $expense
     */
    private function shareOf(array $expense): float
    {
        if (isset($expense['valuePerPerson'])) {
            return (float) $expense['valuePerPerson'];
        }

        return round((float) $expense['value'] / max(count($expense['participants'] ?? []), 1), 2);
    }

    /**
     * `{number, total}` só em despesa parcelada; À Vista e Fixa não têm
     * semântica de "parcela n de N".
     *
     * @param  array<string, mixed>  $expense
     * @return array{number: int, total: int}|null
     */
    private function installmentOf(array $expense): ?array
    {
        if (($expense['expenseType'] ?? null) !== 'IN_INSTALLMENTS' || ! isset($expense['installmentNumber'])) {
            return null;
        }

        return [
            'number' => (int) $expense['installmentNumber'],
            'total' => (int) ($expense['installmentsTotal'] ?? 0),
        ];
    }
}
