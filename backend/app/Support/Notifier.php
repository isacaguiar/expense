<?php

namespace App\Support;

use App\Models\Expense;
use App\Models\Group;
use App\Models\Notification;
use App\Models\Quota;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Grava notificações in-app (uma linha por destinatário) nos pontos de evento
 * do domínio — pagamento, ciclo, membro, despesa. Chamado inline nos
 * controllers, no mesmo espírito do `WhatsAppNotifier`, mas síncrono (só um
 * INSERT local). Best-effort: qualquer falha vira `Log::warning` e nunca
 * propaga para a ação que disparou o evento.
 *
 * O payload `data` guarda o que o cliente precisa para montar o texto e o
 * link de destino (`groupId`); o texto em si é responsabilidade do frontend.
 *
 * Ver docs/feature/concluidas/202609/20260903-notificacoes-in-app/plan.md §3.
 */
class Notifier
{
    /** Nomes de mês em pt_BR para o rótulo de competência (`data.cycleLabel`). */
    private const MESES = [
        1 => 'janeiro', 2 => 'fevereiro', 3 => 'março', 4 => 'abril',
        5 => 'maio', 6 => 'junho', 7 => 'julho', 8 => 'agosto',
        9 => 'setembro', 10 => 'outubro', 11 => 'novembro', 12 => 'dezembro',
    ];

    /** Janela em que o mesmo aviso de vínculo (grupo, devedor, responsável e tipo) não se repete: 24 h. */
    private const LINK_NOTICE_WINDOW_MINUTES = 24 * 60;

    /**
     * Janela em que o aviso do complemento não se repete para o mesmo autor, devedor, credor e ciclo: 1 h
     * (feature 20261125-janela-anti-assedio-aviso-do-complemento, D3). Menor que a do vínculo porque o
     * complemento é uma ação de trabalho, e 24 h esconderia do credor uma segunda justificativa do mesmo dia.
     */
    private const COMPLEMENT_NOTICE_WINDOW_MINUTES = 60;

    /**
     * Janela em que o aviso de envio de adiantamento não se repete para a mesma parcela e o mesmo devedor: 24 h,
     * o padrão do vínculo e do convite (feature 20261129-adiantamento-de-parcela, plan §6). Um reenvio depois de
     * uma recusa reinicia a janela.
     */
    private const PREPAYMENT_NOTICE_WINDOW_MINUTES = 1440;

    /**
     * Uma despesa foi criada (`ExpenseController@store`) → avisa os pagadores
     * dela, menos quem a criou.
     */
    public static function expenseCreated(Expense $expense): void
    {
        self::guard('expense_created', function () use ($expense) {
            $expense->loadMissing('payers', 'creator', 'group');

            $recipients = $expense->payers
                ->reject(fn ($u) => $u->id === $expense->user_creator_id)
                ->pluck('id');

            if ($recipients->isEmpty()) {
                return;
            }

            self::fanOut($recipients, 'expense_created', $expense->group_id, [
                'actorName' => $expense->creator?->name,
                'groupId' => $expense->group_id,
                'groupName' => $expense->group?->name,
                'expenseId' => $expense->id,
                'expenseDescription' => $expense->description,
                'amount' => self::amount($expense->total_value),
                'cycleLabel' => self::cycleLabel($expense->date_payment),
            ]);
        });
    }

    /**
     * Despesa parcelada retroativa nasceu com quota(s) já `paid` em nome do
     * credor (`ExpenseController@store`, ciclo já fechado) → avisa o credor,
     * só quando quem registrou não foi ele mesmo (se foi, ele já sabe).
     */
    public static function expenseBornPaid(Expense $expense, int $bornPaidQuotasCount): void
    {
        self::guard('expense_born_paid', function () use ($expense, $bornPaidQuotasCount) {
            $recipients = collect([$expense->user_payer_id])
                ->reject(fn ($id) => $id === $expense->user_creator_id);

            if ($recipients->isEmpty()) {
                return;
            }

            $expense->loadMissing('creator', 'group');

            self::fanOut($recipients, 'expense_born_paid', $expense->group_id, [
                'actorName' => $expense->creator?->name,
                'groupId' => $expense->group_id,
                'groupName' => $expense->group?->name,
                'expenseId' => $expense->id,
                'expenseDescription' => $expense->description,
                'quotasCount' => $bornPaidQuotasCount,
            ]);
        });
    }

    /**
     * Outra pessoa registrou o pagamento da despesa em nome do credor, no próprio
     * cadastro (`ExpenseController@store`, feature
     * 20261027-pagamento-no-cadastro-despesa, D4) → avisa o credor, só quando
     * quem registrou não foi ele mesmo (se foi, ele já sabe). `$quotasCount` é
     * quantas quotas ficaram pagas (uma compra parcelada paga todas de uma vez).
     */
    public static function expensePaidOnBehalf(Expense $expense, int $quotasCount): void
    {
        self::guard('expense_paid_on_behalf', function () use ($expense, $quotasCount) {
            $recipients = collect([$expense->user_payer_id])
                ->reject(fn ($id) => $id === $expense->user_creator_id);

            if ($recipients->isEmpty()) {
                return;
            }

            $expense->loadMissing('creator', 'group');

            self::fanOut($recipients, 'expense_paid_on_behalf', $expense->group_id, [
                'actorName' => $expense->creator?->name,
                'groupId' => $expense->group_id,
                'groupName' => $expense->group?->name,
                'expenseId' => $expense->id,
                'expenseDescription' => $expense->description,
                'quotasCount' => $quotasCount,
            ]);
        });
    }

    /**
     * O credor marcou a ocorrência de uma despesa como paga
     * (`ExpenseController@pay`) → avisa os pagadores dela, menos o próprio
     * credor. `$amount` é opcional: o cadastro de uma compra parcelada paga todas
     * as parcelas de uma vez e avisa uma só vez, com o valor da compra inteira
     * (feature 20261027-pagamento-no-cadastro-despesa, R21); sem ele vale o valor
     * da quota.
     *
     * `$actor` é quem registrou o pagamento quando não foi o credor (cadastro em
     * nome de outra pessoa, mesma feature, D4): o aviso leva o nome dele, e ele
     * não recebe o aviso do que fez. Sem `$actor` o autor é o credor, como em `pay()`.
     *
     * Quem saiu do grupo e ainda deve uma parcela continua sendo avisado, de
     * propósito: `expense->payers` não filtra por pertencer ao grupo e o aviso
     * leva o nome do grupo e a descrição da despesa. Ele continua devedor e
     * precisa saber que o credor marcou a parcela (feature
     * 20261223-correcoes-auth-e-despesas, BL-127, decisão D3-A).
     */
    public static function expensePaid(Expense $expense, Quota $quota, float|string|null $amount = null, ?User $actor = null): void
    {
        self::guard('expense_paid', function () use ($expense, $quota, $amount, $actor) {
            $expense->loadMissing('payers', 'payer', 'group');

            $recipients = $expense->payers
                ->reject(fn ($u) => $u->id === $expense->user_payer_id || $u->id === $actor?->id)
                ->pluck('id');

            if ($recipients->isEmpty()) {
                return;
            }

            self::fanOut($recipients, 'expense_paid', $expense->group_id, [
                'actorName' => ($actor ?? $expense->payer)?->name,
                'groupId' => $expense->group_id,
                'groupName' => $expense->group?->name,
                'expenseId' => $expense->id,
                'expenseDescription' => $expense->description,
                'amount' => self::amount($amount ?? $quota->value_quota),
                'cycleLabel' => self::cycleLabel($quota->date_expected),
            ]);
        });
    }

    /**
     * O ciclo transitou para "selado" (todas as pendências pagas e acertos
     * confirmados — `ExpenseController@sealCycleIfSettled`) → avisa todos os
     * membros do grupo.
     */
    public static function cycleSettled(Group $group, mixed $cycleStart): void
    {
        self::guard('cycle_settled', function () use ($group, $cycleStart) {
            $group->loadMissing('members');

            self::fanOut($group->members->pluck('id'), 'cycle_settled', $group->id, [
                'groupId' => $group->id,
                'groupName' => $group->name,
                'cycleLabel' => self::cycleLabel($cycleStart),
            ]);
        });
    }

    /**
     * Fechamento manual da competência (`ExpenseController@close`, quando não
     * selou direto) → avisa todos os membros do grupo, menos quem fechou.
     */
    public static function cycleClosed(Group $group, mixed $cycleStart, int $actorId, ?string $actorName): void
    {
        self::guard('cycle_closed', function () use ($group, $cycleStart, $actorId, $actorName) {
            $group->loadMissing('members');

            $recipients = $group->members
                ->reject(fn ($u) => $u->id === $actorId)
                ->pluck('id');

            if ($recipients->isEmpty()) {
                return;
            }

            self::fanOut($recipients, 'cycle_closed', $group->id, [
                'actorName' => $actorName,
                'groupId' => $group->id,
                'groupName' => $group->name,
                'cycleLabel' => self::cycleLabel($cycleStart),
            ]);
        });
    }

    /**
     * Um usuário foi removido de um grupo por outro (`GroupMemberController@destroy`,
     * só quando não é a própria saída) → avisa o próprio removido.
     *
     * Sem `group_id` na linha e sem `groupId` no `data`: o sino navega para o
     * resumo do grupo quando há grupo, e quem foi removido já não pode abri-lo.
     */
    public static function groupMemberRemoved(Group $group, int $removedUserId, ?string $actorName): void
    {
        self::guard('group_member_removed', function () use ($group, $removedUserId, $actorName) {
            self::fanOut([$removedUserId], 'group_member_removed', null, [
                'actorName' => $actorName,
                'groupName' => $group->name,
            ]);
        });
    }

    /**
     * Um usuário foi convidado para um grupo (`GroupInvitationService::invite`) → avisa o
     * próprio convidado. Devolve `true` se a linha foi gravada: o convite só marca
     * `notified_at` quando o aviso de fato saiu, para uma falha não suprimir o próximo.
     *
     * Sem `group_id` na linha e sem `groupId` no `data`, como `groupMemberRemoved`: o sino
     * navega para o resumo do grupo quando há grupo, e o convidado ainda não é membro
     * (abrir o grupo daria 404). O clique leva a Meus Grupos, onde ele responde ao convite.
     */
    public static function groupInvitation(Group $group, int $inviteeId, ?string $actorName): bool
    {
        return self::guard('group_invitation', function () use ($group, $inviteeId, $actorName) {
            self::fanOut([$inviteeId], 'group_invitation', null, [
                'actorName' => $actorName,
                'groupName' => $group->name,
            ]);
        });
    }

    /**
     * O convidado aceitou o convite (`GroupInvitationService::accept`) → avisa quem
     * convidou. Quem convidou é membro e pode abrir o grupo, então a linha leva `group_id` e
     * `groupId`; quem chama só avisa se ele ainda for membro. A recusa não notifica ninguém.
     */
    public static function groupInvitationAccepted(Group $group, int $inviterId, ?string $accepterName): void
    {
        self::guard('group_invitation_accepted', function () use ($group, $inviterId, $accepterName) {
            self::fanOut([$inviterId], 'group_invitation_accepted', $group->id, [
                'actorName' => $accepterName,
                'groupId' => $group->id,
                'groupName' => $group->name,
            ]);
        });
    }

    /**
     * O devedor escolheu alguém para pagar por ele (`GroupMemberResponsibleController@update`) → avisa
     * esse responsável, um por pessoa que **entrou** na lista (quem já estava e quem saiu não recebem).
     *
     * Com `group_id` e `groupId`, ao contrário do convite: o responsável é membro do grupo e o sino pode
     * abrir o resumo dele. Feature 20261109-responsavel-do-devedor, specify R11.
     *
     * Não se repete para o mesmo par em 24 h (`LINK_NOTICE_WINDOW_MINUTES`): quem tira e põe a mesma pessoa
     * na lista não a faz receber um aviso a cada vez (feature 20261110-quem-paga-se-declara-e-credor-
     * recusa, item 141, specify R11). `$debtorId` entra na chave da janela.
     */
    public static function paymentResponsibleAssigned(Group $group, int $debtorId, int $responsibleId, ?string $debtorName): void
    {
        self::guard('payment_responsible_assigned', function () use ($group, $debtorId, $responsibleId, $debtorName) {
            self::oncePer(
                self::linkNoticeKey($group, $debtorId, $responsibleId, 'payment_responsible_assigned'),
                self::LINK_NOTICE_WINDOW_MINUTES,
                fn () => self::fanOut([$responsibleId], 'payment_responsible_assigned', $group->id, [
                    'actorName' => $debtorName,
                    'groupId' => $group->id,
                    'groupName' => $group->name,
                ])
            );
        });
    }

    /**
     * Alguém se declarou como quem paga por esse devedor (`GroupPaysForController@update`), sem o aceite
     * dele → avisa o devedor: é a única chance de um adulto notar, e ele pode remover o vínculo em
     * "Quem paga por mim" (feature 20261110-quem-paga-se-declara-e-credor-recusa, specify D2). `actorName`
     * é quem se declarou. Uma vez por 24 h por par (R11), como `paymentResponsibleAssigned`.
     */
    public static function paymentResponsibleSelfDeclared(Group $group, int $debtorId, int $responsibleId, ?string $responsibleName): void
    {
        self::guard('payment_responsible_self_declared', function () use ($group, $debtorId, $responsibleId, $responsibleName) {
            self::oncePer(
                self::linkNoticeKey($group, $debtorId, $responsibleId, 'payment_responsible_self_declared'),
                self::LINK_NOTICE_WINDOW_MINUTES,
                fn () => self::fanOut([$debtorId], 'payment_responsible_self_declared', $group->id, [
                    'actorName' => $responsibleName,
                    'groupId' => $group->id,
                    'groupName' => $group->name,
                ])
            );
        });
    }

    /**
     * O devedor confirmou o acerto do ciclo via Pix, com comprovante
     * (`ExpenseController@confirmSettlement`) → avisa o credor.
     *
     * `$debtorName` é o nome do devedor, de quem é o acerto (`actorName`). Quando outra pessoa pagou por
     * ele, `$paidByName` é o nome dela e entra no `data` como `paidByName`; sem ele (o próprio devedor
     * enviou) a chave não existe, e a notificação é idêntica à de antes. Feature
     * 20261109-responsavel-do-devedor, specify R10.
     */
    public static function settlementConfirmed(
        Group $group,
        int $creditorId,
        ?string $debtorName,
        float|string $amount,
        mixed $cycleStart,
        ?string $paidByName = null
    ): void {
        self::guard('settlement_confirmed', function () use ($group, $creditorId, $debtorName, $amount, $cycleStart, $paidByName) {
            self::fanOut([$creditorId], 'settlement_confirmed', $group->id, [
                'actorName' => $debtorName,
                'groupId' => $group->id,
                'groupName' => $group->name,
                'amount' => self::amount($amount),
                'cycleLabel' => self::cycleLabel($cycleStart),
            ] + ($paidByName !== null ? ['paidByName' => $paidByName] : []));
        });
    }

    /**
     * O credor aceitou o comprovante que um responsável enviou (`SettlementDecisionController@accept`)
     * → avisa quem enviou. `$creditorName` é o credor (`actorName`). Quem chama não avisa o próprio credor
     * quando foi ele quem enviou (feature 20261110-quem-paga-se-declara-e-credor-recusa, specify R12).
     */
    public static function settlementAccepted(
        Group $group,
        int $senderId,
        ?string $creditorName,
        float|string $amount,
        mixed $cycleStart
    ): void {
        self::guard('settlement_accepted', function () use ($group, $senderId, $creditorName, $amount, $cycleStart) {
            self::fanOut([$senderId], 'settlement_accepted', $group->id, [
                'actorName' => $creditorName,
                'groupId' => $group->id,
                'groupName' => $group->name,
                'amount' => self::amount($amount),
                'cycleLabel' => self::cycleLabel($cycleStart),
            ]);
        });
    }

    /**
     * O credor recusou o comprovante que um responsável enviou (`SettlementDecisionController@refuse`)
     * → avisa quem enviou e o devedor, de quem é o acerto. `$creditorName` é o credor (`actorName`) e
     * `$debtorName`, o devedor (`debtorName`), para o texto dizer de quem é o comprovante. Quem chama monta
     * `$recipientIds` sem o autor da ação (feature 20261110-quem-paga-se-declara-e-credor-recusa, R12).
     *
     * @param  array<int, int>  $recipientIds
     */
    public static function settlementRefused(
        Group $group,
        array $recipientIds,
        ?string $creditorName,
        ?string $debtorName,
        float|string $amount,
        mixed $cycleStart
    ): void {
        self::guard('settlement_refused', function () use ($group, $recipientIds, $creditorName, $debtorName, $amount, $cycleStart) {
            self::fanOut($recipientIds, 'settlement_refused', $group->id, [
                'actorName' => $creditorName,
                'debtorName' => $debtorName,
                'groupId' => $group->id,
                'groupName' => $group->name,
                'amount' => self::amount($amount),
                'cycleLabel' => self::cycleLabel($cycleStart),
            ]);
        });
    }

    /**
     * Quem paga pelo devedor adicionou uma justificativa com foto ao comprovante que o próprio devedor
     * enviou (`SettlementDecisionController@complement`) → avisa o credor e o devedor. `$authorName` é
     * quem adicionou (`actorName`) e `$debtorName`, o devedor (`debtorName`), de quem é o acerto. Quem
     * chama monta `$recipientIds` sem o autor da ação (feature
     * 20261114-historico-de-comprovantes-e-justificativa, R10 e R12). **A justificativa não vai no
     * `data`**: ela só aparece no histórico, para quem é parte (D8).
     *
     * Não se repete em 1 h (`COMPLEMENT_NOTICE_WINDOW_MINUTES`) para o mesmo autor, devedor, credor e ciclo
     * (item 155, ponto 4): quem paga pelo devedor não enche o sino do credor e do devedor com avisos iguais.
     * Só o **aviso** é contido: o complemento já foi gravado e o teto de 10 não muda. Os dois avisos (credor e
     * devedor) saem juntos ou ficam juntos de fora. `$debtorId`, `$creditorId` e `$authorId` entram na chave.
     *
     * @param  array<int, int>  $recipientIds
     */
    public static function settlementComplementAdded(
        Group $group,
        array $recipientIds,
        ?string $authorName,
        ?string $debtorName,
        float|string $amount,
        mixed $cycleStart,
        int $debtorId,
        int $creditorId,
        int $authorId
    ): void {
        self::guard('settlement_complement_added', function () use ($group, $recipientIds, $authorName, $debtorName, $amount, $cycleStart, $debtorId, $creditorId, $authorId) {
            self::oncePer(
                self::complementNoticeKey($group, $cycleStart, $debtorId, $creditorId, $authorId),
                self::COMPLEMENT_NOTICE_WINDOW_MINUTES,
                fn () => self::fanOut($recipientIds, 'settlement_complement_added', $group->id, [
                    'actorName' => $authorName,
                    'debtorName' => $debtorName,
                    'groupId' => $group->id,
                    'groupName' => $group->name,
                    'amount' => self::amount($amount),
                    'cycleLabel' => self::cycleLabel($cycleStart),
                ])
            );
        });
    }

    /**
     * Alguém enviou o adiantamento da parte de `$debtorName` (`QuotaPrepaymentController@store`) → avisa o
     * credor, que decide (feature 20261129-adiantamento-de-parcela, plan §6). `$senderName` é quem enviou
     * (`actorName`; o próprio devedor ou quem paga por ele). Quem chama não avisa o credor quando foi ele
     * mesmo quem enviou (R12 do item 143).
     *
     * Não se repete em 24 h (`PREPAYMENT_NOTICE_WINDOW_MINUTES`) para a mesma parcela e o mesmo devedor, para
     * quem paga por ele não encher o sino do credor. `$resent` (reenvio depois de uma recusa) **reinicia** a
     * janela: o credor recusou e precisa saber do novo comprovante. Só o **aviso** é contido: o adiantamento já
     * foi gravado. A nota e o arquivo não vão no `data`.
     */
    public static function prepaymentSubmitted(
        Group $group,
        int $creditorId,
        ?string $senderName,
        ?string $debtorName,
        float|string $amount,
        mixed $cycleStart,
        int $quotaId,
        int $debtorId,
        bool $resent = false
    ): void {
        self::guard('prepayment_submitted', function () use ($group, $creditorId, $senderName, $debtorName, $amount, $cycleStart, $quotaId, $debtorId, $resent) {
            $key = "prepayment-submitted:{$quotaId}:{$debtorId}";

            if ($resent) {
                Cache::forget($key);
            }

            self::oncePer(
                $key,
                self::PREPAYMENT_NOTICE_WINDOW_MINUTES,
                fn () => self::fanOut([$creditorId], 'prepayment_submitted', $group->id, [
                    'actorName' => $senderName,
                    'debtorName' => $debtorName,
                    'groupId' => $group->id,
                    'groupName' => $group->name,
                    'amount' => self::amount($amount),
                    'cycleLabel' => self::cycleLabel($cycleStart),
                ])
            );
        });
    }

    /**
     * O credor aceitou ou recusou o adiantamento (`QuotaPrepaymentController@accept` e `@refuse`) → avisa
     * quem enviou e o devedor. `$creditorName` é o credor (`actorName`); `$accepted` diz a decisão
     * (`data.decision`: `accepted` ou `refused`). Quem chama monta `$recipientIds` sem o autor da ação (R12).
     * **O motivo da recusa não vai no `data`**: só aparece na tela, para quem é parte (como no acerto).
     *
     * @param  array<int, int>  $recipientIds
     */
    public static function prepaymentDecided(
        Group $group,
        array $recipientIds,
        ?string $creditorName,
        ?string $debtorName,
        float|string $amount,
        mixed $cycleStart,
        bool $accepted
    ): void {
        self::guard('prepayment_decided', function () use ($group, $recipientIds, $creditorName, $debtorName, $amount, $cycleStart, $accepted) {
            self::fanOut($recipientIds, 'prepayment_decided', $group->id, [
                'actorName' => $creditorName,
                'debtorName' => $debtorName,
                'groupId' => $group->id,
                'groupName' => $group->name,
                'amount' => self::amount($amount),
                'cycleLabel' => self::cycleLabel($cycleStart),
                'decision' => $accepted ? 'accepted' : 'refused',
            ]);
        });
    }

    /**
     * Alguém enviou a quitação da despesa parcelada de `$debtorName` (`QuotaPayoffController@store`) → avisa o
     * credor, **um aviso por lote** (feature 20261222-quitacao-antecipada-despesa-parcelada, plan §5): o
     * `amount` é o total e `count` o número de parcelas. Não se repete em 24 h para a mesma despesa e o mesmo
     * devedor; `$resent` (reenvio depois de recusa) reinicia a janela. Quem chama não avisa o credor quando
     * foi ele mesmo quem enviou. A nota e o arquivo não vão no `data`.
     */
    public static function payoffSubmitted(
        Group $group,
        int $creditorId,
        ?string $senderName,
        ?string $debtorName,
        float|string $total,
        int $count,
        int $expenseId,
        int $debtorId,
        bool $resent = false
    ): void {
        self::guard('payoff_submitted', function () use ($group, $creditorId, $senderName, $debtorName, $total, $count, $expenseId, $debtorId, $resent) {
            $key = "payoff-submitted:{$expenseId}:{$debtorId}";

            if ($resent) {
                Cache::forget($key);
            }

            self::oncePer(
                $key,
                self::PREPAYMENT_NOTICE_WINDOW_MINUTES,
                fn () => self::fanOut([$creditorId], 'payoff_submitted', $group->id, [
                    'actorName' => $senderName,
                    'debtorName' => $debtorName,
                    'groupId' => $group->id,
                    'groupName' => $group->name,
                    'amount' => self::amount($total),
                    'count' => $count,
                ])
            );
        });
    }

    /**
     * O credor aceitou ou recusou a quitação (`QuotaPayoffController@accept` e `@refuse`) → avisa quem enviou e
     * o devedor, sem o autor da ação. **O motivo da recusa não vai no `data`.**
     *
     * @param  array<int, int>  $recipientIds
     */
    public static function payoffDecided(
        Group $group,
        array $recipientIds,
        ?string $creditorName,
        ?string $debtorName,
        float|string $total,
        int $count,
        bool $accepted
    ): void {
        self::guard('payoff_decided', function () use ($group, $recipientIds, $creditorName, $debtorName, $total, $count, $accepted) {
            self::fanOut($recipientIds, 'payoff_decided', $group->id, [
                'actorName' => $creditorName,
                'debtorName' => $debtorName,
                'groupId' => $group->id,
                'groupName' => $group->name,
                'amount' => self::amount($total),
                'count' => $count,
                'decision' => $accepted ? 'accepted' : 'refused',
            ]);
        });
    }

    /**
     * Grava uma linha por destinatário.
     *
     * @param  iterable<int>  $userIds
     * @param  array<string, mixed>  $data
     */
    private static function fanOut(iterable $userIds, string $type, ?int $groupId, array $data): void
    {
        foreach ($userIds as $userId) {
            Notification::create([
                'user_id' => $userId,
                'type' => $type,
                'group_id' => $groupId,
                'data' => $data,
            ]);
        }
    }

    /**
     * A chave da janela de um aviso de vínculo: um por (grupo, devedor, responsável, tipo), para que um
     * par não afete outro nem um tipo de aviso o outro.
     */
    private static function linkNoticeKey(Group $group, int $debtorId, int $responsibleId, string $type): string
    {
        return "payment-responsible:{$group->id}:{$debtorId}:{$responsibleId}:{$type}";
    }

    /**
     * A chave da janela do aviso do complemento: um por (grupo, ciclo, devedor, credor, autor). O autor
     * entra para que um segundo responsável legítimo não seja calado pelo primeiro; o ciclo, para que o
     * ciclo seguinte do mesmo par não fique mudo. O prefixo próprio não colide com o dos avisos de vínculo.
     */
    private static function complementNoticeKey(Group $group, mixed $cycleStart, int $debtorId, int $creditorId, int $authorId): string
    {
        $cycle = Carbon::parse($cycleStart)->toDateString();

        return "settlement-complement:{$group->id}:{$cycle}:{$debtorId}:{$creditorId}:{$authorId}";
    }

    /**
     * Roda `$send` só se `$key` ainda não existia no cache: `Cache::add` marca a chave por `$minutes`
     * minutos e devolve `false` se já estava marcada. Se o envio falha, a marca é desfeita (`forget`) e a
     * exceção sobe, para a próxima tentativa não esperar a janela inteira por um aviso que nem saiu. Fica
     * dentro de `guard`: se o próprio cache lançar, vira log e a ação segue, **sem** o aviso (o assédio
     * que a janela evita pesa mais que um aviso perdido, e o aviso é best effort, R13).
     *
     * `add` não é atômico em todo driver (o de arquivo faz `get` e `put`): dois pedidos no mesmo
     * milissegundo podem passar os dois, o que custa um aviso a mais, nunca um a menos.
     */
    private static function oncePer(string $key, int $minutes, callable $send): void
    {
        if (! Cache::add($key, true, now()->addMinutes($minutes))) {
            return;
        }

        try {
            $send();
        } catch (\Throwable $e) {
            try {
                Cache::forget($key);
            } catch (\Throwable) {
                // O cache também falhou: a exceção que importa é a do envio.
            }

            throw $e;
        }
    }

    /**
     * Roda `$fn`; qualquer exceção só vira log e não sobe — a notificação é
     * best-effort e não pode quebrar a ação que a disparou. Devolve `false` quando
     * capturou uma exceção, para quem precisa saber se o aviso saiu; os demais métodos
     * ignoram o retorno.
     *
     * O log leva só o tipo do aviso e a classe da exceção, nunca a mensagem: numa `QueryException` ela traz o
     * SQL com os bindings (nomes de usuário e do grupo). Feature 20261124-notifier-nao-loga-sql-com-bindings,
     * TASK-676, D1-A.
     */
    private static function guard(string $type, callable $fn): bool
    {
        try {
            $fn();

            return true;
        } catch (\Throwable $e) {
            Log::warning('Notifier: falha ao gravar notificação', [
                'type' => $type,
                'exception' => $e::class,
            ]);

            return false;
        }
    }

    /** Valor numérico cru (`"45.00"`) — o frontend formata para `R$ 45,00`. */
    private static function amount(float|string $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }

    /** Rótulo de competência em pt_BR: `"setembro/2026"`. */
    private static function cycleLabel(mixed $date): string
    {
        $carbon = Carbon::parse($date);

        return self::MESES[$carbon->month].'/'.$carbon->year;
    }
}
