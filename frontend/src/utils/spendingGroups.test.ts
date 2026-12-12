import { describe, expect, it } from 'vitest';
import { personalItemFixture, sharedItemFixture } from '../types/spending.fixtures';
import { groupByDay } from './spendingGroups';

const item = (key: string, date: string, amount: number) =>
  personalItemFixture({ key, personal_id: Number(key.slice(2)) || 1, date, amount });

describe('groupByDay', () => {
  it('groups by day in the received order and sums each day when nothing else is coming', () => {
    const groups = groupByDay(
      [
        item('p:1', '2026-12-11', 10),
        sharedItemFixture({ key: 's:9:2026-12-11', date: '2026-12-11', amount: 33.33 }),
        item('p:3', '2026-12-10', 240),
        item('p:4', '2026-12-10', 100),
        item('p:5', '2026-12-09', 75)
      ],
      false
    );

    expect(groups.map(group => group.date)).toEqual(['2026-12-11', '2026-12-10', '2026-12-09']);
    expect(groups.map(group => group.subtotal)).toEqual([43.33, 340, 75]);
    expect(groups.map(group => group.items.map(entry => entry.key))).toEqual([
      ['p:1', 's:9:2026-12-11'],
      ['p:3', 'p:4'],
      ['p:5']
    ]);
  });

  it('sums in whole cents, so 0,10 + 0,20 is exactly 0,30', () => {
    const [group] = groupByDay([item('p:1', '2026-12-11', 0.1), item('p:2', '2026-12-11', 0.2)], false);

    expect(group.subtotal).toBe(0.3);
  });

  it('keeps the cents exact where a float sum would drift (1,15 + 4,35 = 5,50; 3 × 0,57 = 1,71)', () => {
    const [first] = groupByDay([item('p:1', '2026-12-11', 1.15), item('p:2', '2026-12-11', 4.35)], false);
    const [second] = groupByDay(
      [item('p:1', '2026-12-11', 0.57), item('p:2', '2026-12-11', 0.57), item('p:3', '2026-12-11', 0.57)],
      false
    );

    expect(first.subtotal).toBe(5.5);
    expect(second.subtotal).toBe(1.71);
  });

  it('does not let a newer day after it close an earlier one (only an older day does)', () => {
    const groups = groupByDay([item('p:1', '2026-12-10', 20), item('p:2', '2026-12-11', 10)], true);

    expect(groups.map(group => group.subtotal)).toEqual([null, null]);
  });

  it('leaves the last day without a subtotal while more pages exist, and keeps the earlier ones', () => {
    const groups = groupByDay([item('p:1', '2026-12-11', 10), item('p:2', '2026-12-10', 20), item('p:3', '2026-12-10', 5)], true);

    expect(groups.map(group => group.subtotal)).toEqual([10, null]);
  });

  it('treats a day as complete once an older day appears after it, even with more pages', () => {
    const groups = groupByDay([item('p:1', '2026-12-11', 10), item('p:2', '2026-12-10', 20)], true);

    expect(groups[0].subtotal).toBe(10);
    expect(groups[1].subtotal).toBeNull();
  });

  it('completes the single day of a list when there is no next page', () => {
    expect(groupByDay([item('p:1', '2026-12-11', 12.5)], false)[0].subtotal).toBe(12.5);
    expect(groupByDay([item('p:1', '2026-12-11', 12.5)], true)[0].subtotal).toBeNull();
  });

  it('returns no groups for an empty list', () => {
    expect(groupByDay([], false)).toEqual([]);
    expect(groupByDay([], true)).toEqual([]);
  });
});
