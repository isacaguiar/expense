<?php

namespace App\Services;

use App\Models\Group;

/**
 * A parte da saída de um membro que roda **sob o lock do grupo** (item 086, extraída de
 * `GroupMemberController::destroy` na feature 20261116-exclusao-de-conta, plan §3). Sem mudar comportamento.
 *
 * Quem chama já abriu a transação, travou o grupo (`Group::lockForUpdate()`) e conferiu o que depende da
 * requisição (grupo existente, membro, permissão). Aqui só se confere o bloqueio e, sem ele, grava: tira a
 * linha de `ex_groups_members`, apaga os vínculos "quem paga por quem" nas duas direções (R12) e deixa o
 * grupo `deleted = true` quando fica sem membros (D5-A). Despesas, quotas e participantes não são tocados (R3).
 */
class MemberExitService
{
    /**
     * @param  Group  $locked  o grupo já travado e relido dentro da transação de quem chama
     * @return list<array{expense_id: int, description: string, reason: string}> os bloqueios, ou `[]` se saiu
     */
    public function exit(Group $locked, int $userId): array
    {
        $blocking = app(MemberExitBlockers::class)->for($locked, $userId);
        if ($blocking !== []) {
            return $blocking;
        }

        $locked->members()->detach($userId);

        // Os vínculos "quem paga por quem" de quem saiu somem, como devedor e como responsável (R12).
        // Depois do bloqueio acima: o 422 não apaga nada.
        app(MemberResponsibleService::class)->clearFor($locked->id, $userId);

        if ($locked->members()->count() === 0) {
            $locked->update(['deleted' => true]);
        }

        return [];
    }
}
