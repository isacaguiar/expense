import { describe, expect, it } from 'vitest';
import { groupListItemFixture } from '../types/group.fixtures';
import { myOverviewFixture, overviewGroupFixture } from '../types/overview.fixtures';
import { joinGroupsWithOverview } from './painelGroups';

const group = (id: number, name: string) => groupListItemFixture({ id, name });
const overviewOf = (...entries: Array<[number, string]>) =>
  myOverviewFixture({ groups: entries.map(([id, name]) => overviewGroupFixture({ group: { id, name } })) });

const ids = (result: ReturnType<typeof joinGroupsWithOverview>) => result.map(item => item.group.id);

describe('joinGroupsWithOverview', () => {
  it('uses the group list as the base and attaches the overview of each group by id', () => {
    const casa = group(1, 'Casa');
    const viagem = group(2, 'Viagem');
    const overview = overviewOf([2, 'Viagem'], [1, 'Casa']);

    const result = joinGroupsWithOverview([casa, viagem], overview);

    expect(result).toHaveLength(2);
    expect(result.find(item => item.group.id === 1)).toEqual({ group: casa, overview: overview.groups[1] });
    expect(result.find(item => item.group.id === 2)).toEqual({ group: viagem, overview: overview.groups[0] });
  });

  it('puts the groups that are in the overview first, in the order the server sent, and the rest by name', () => {
    const groups = [group(1, 'Casa'), group(2, 'Viagem'), group(3, 'Aluguel'), group(4, 'Churrasco'), group(5, 'Zeladoria')];

    // O servidor põe o que está em aberto primeiro: aqui, 5 antes de 2. Ficam fora do overview Casa (1),
    // Aluguel (3) e Churrasco (4), que por nome são Aluguel, Casa, Churrasco = 3, 1, 4.
    const result = joinGroupsWithOverview(groups, overviewOf([5, 'Zeladoria'], [2, 'Viagem']));

    expect(ids(result)).toEqual([5, 2, 3, 1, 4]);
    expect(result.map(item => item.overview === null)).toEqual([false, false, true, true, true]);
  });

  it('orders everything by name when there is no overview, ignoring case and accents', () => {
    const groups = [group(1, 'Viagem'), group(2, 'casa'), group(3, 'Álamo')];

    expect(ids(joinGroupsWithOverview(groups, null))).toEqual([3, 2, 1]);
    expect(joinGroupsWithOverview(groups, null).every(item => item.overview === null)).toBe(true);
  });

  it('treats an overview without groups like no overview', () => {
    const groups = [group(1, 'Viagem'), group(2, 'Casa')];

    const result = joinGroupsWithOverview(groups, myOverviewFixture({ groups: [] }));

    expect(ids(result)).toEqual([2, 1]);
    expect(result.every(item => item.overview === null)).toBe(true);
  });

  it('ignores an overview entry that has no group in the list', () => {
    const result = joinGroupsWithOverview([group(1, 'Casa')], overviewOf([99, 'Fantasma'], [1, 'Casa']));

    expect(ids(result)).toEqual([1]);
    expect(result[0].overview?.group.id).toBe(1);
  });

  it('keeps every group when the overview was cut at 50: the extra ones come last, by name, without numbers', () => {
    // 60 grupos "G01".."G60"; o overview veio com 50 deles, em ordem invertida, para provar que vale a ordem do servidor.
    const name = (id: number) => `G${String(id).padStart(2, '0')}`;
    const groups = Array.from({ length: 60 }, (_, index) => group(index + 1, name(index + 1)));
    const inOverview = Array.from({ length: 50 }, (_, index) => 50 - index);

    const result = joinGroupsWithOverview(groups, overviewOf(...inOverview.map((id): [number, string] => [id, name(id)])));

    expect(result).toHaveLength(60);
    expect(ids(result).slice(0, 50)).toEqual(inOverview);
    expect(ids(result).slice(50)).toEqual([51, 52, 53, 54, 55, 56, 57, 58, 59, 60]);
    expect(result.slice(0, 50).every(item => item.overview !== null)).toBe(true);
    expect(result.slice(50).every(item => item.overview === null)).toBe(true);
  });

  it('breaks a tie between equal names by id, so the order never changes between renders', () => {
    const groups = [group(8, 'Casa'), group(2, 'casa'), group(5, 'CASA')];

    expect(ids(joinGroupsWithOverview(groups, null))).toEqual([2, 5, 8]);
  });

  it('uses the first entry when the overview repeats a group', () => {
    const first = overviewGroupFixture({ group: { id: 1, name: 'Casa' }, owe: { total: 10, confirmed: 0, open: 10 } });
    const repeated = overviewGroupFixture({ group: { id: 1, name: 'Casa' }, owe: { total: 99, confirmed: 0, open: 99 } });

    const result = joinGroupsWithOverview([group(1, 'Casa')], myOverviewFixture({ groups: [first, repeated] }));

    expect(result).toHaveLength(1);
    expect(result[0].overview?.owe.open).toBe(10);
  });

  it('returns an empty list for no groups, even with an overview', () => {
    expect(joinGroupsWithOverview([], overviewOf([1, 'Casa']))).toEqual([]);
  });

  it('does not change the arguments it receives', () => {
    const groups = [group(1, 'Viagem'), group(2, 'Casa')];
    const overview = overviewOf([1, 'Viagem']);
    const groupsBefore = [...groups];
    const overviewBefore = JSON.stringify(overview);

    joinGroupsWithOverview(groups, overview);

    expect(groups).toEqual(groupsBefore);
    expect(JSON.stringify(overview)).toBe(overviewBefore);
  });
});
