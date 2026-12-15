import type { GroupListItem } from '../types/group';
import type { MyOverview, OverviewGroup } from '../types/overview';

/** Um grupo do Painel: o que `GET /api/groups` traz, mais os números de `GET /api/me/overview` quando há. */
export type PainelGroup = {
  group: GroupListItem;
  /** `null` quando o overview não trouxe o grupo (acima dos 50) ou falhou: o cartão mostra "—". */
  overview: OverviewGroup | null;
};

const byNameThenId = (a: GroupListItem, b: GroupListItem): number =>
  a.name.localeCompare(b.name, 'pt-BR', { sensitivity: 'base' }) || a.id - b.id;

/**
 * Junta a lista de grupos com a visão pessoal, por `group.id`, e ordena para o Painel.
 *
 * A base é sempre `groups` (a lista completa): um grupo que só aparece no overview é ignorado, e um
 * grupo que o overview não trouxe (ele corta em 50) continua na lista, sem números. Ordem (R13): primeiro
 * os grupos presentes no overview, **na ordem que o servidor mandou** (algo em aberto primeiro); depois os
 * demais, por nome. Sem overview, todos por nome. Os argumentos não são alterados.
 *
 * docs/feature/concluidas/202612/20261214-painel-unificado-meus-grupos/plan.md §1
 */
export function joinGroupsWithOverview(groups: GroupListItem[], overview: MyOverview | null): PainelGroup[] {
  const position = new Map<number, number>();
  const overviewById = new Map<number, OverviewGroup>();

  (overview?.groups ?? []).forEach((entry, index) => {
    // Um id repetido no overview vale pela primeira ocorrência.
    if (!overviewById.has(entry.group.id)) {
      overviewById.set(entry.group.id, entry);
      position.set(entry.group.id, index);
    }
  });

  const withOverview = groups
    .filter(group => overviewById.has(group.id))
    .sort((a, b) => (position.get(a.id) as number) - (position.get(b.id) as number));
  const withoutOverview = groups.filter(group => !overviewById.has(group.id)).sort(byNameThenId);

  return [...withOverview, ...withoutOverview].map(group => ({
    group,
    overview: overviewById.get(group.id) ?? null,
  }));
}
