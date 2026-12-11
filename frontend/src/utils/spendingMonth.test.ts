import { describe, expect, it } from 'vitest';
import {
  categoryOrUndefined,
  currentMonth,
  isSelectableMonth,
  monthLabel,
  monthOrCurrent,
  originOrUndefined,
  shiftMonth,
  viewOrDefault,
  type SpendingView
} from './spendingMonth';

const now = new Date(2026, 11, 15);

describe('spendingMonth', () => {
  it('reads the current month from the local clock', () => {
    expect(currentMonth(now)).toBe('2026-12');
    expect(currentMonth(new Date(2027, 0, 1))).toBe('2027-01');
  });

  it('accepts only well formed months from 2020-01 up to the current month', () => {
    expect(isSelectableMonth('2026-12', now)).toBe(true);
    expect(isSelectableMonth('2020-01', now)).toBe(true);
    for (const bad of [null, '', '2026-13', '2026-00', '2026-1', '26-12', '2019-12', '2027-01', '2026-12-01', 'abc']) {
      expect(isSelectableMonth(bad, now)).toBe(false);
    }
  });

  it('falls back to the current month when the URL month is missing or invalid', () => {
    expect(monthOrCurrent('2026-03', now)).toBe('2026-03');
    expect(monthOrCurrent(null, now)).toBe('2026-12');
    expect(monthOrCurrent('2030-01', now)).toBe('2026-12');
    expect(monthOrCurrent('lixo', now)).toBe('2026-12');
  });

  it('shifts months across the year boundary', () => {
    expect(shiftMonth('2026-12', 1)).toBe('2027-01');
    expect(shiftMonth('2026-01', -1)).toBe('2025-12');
    expect(shiftMonth('2026-05', -5)).toBe('2025-12');
  });

  it('labels the month in Portuguese', () => {
    expect(monthLabel('2026-12')).toBe('dezembro de 2026');
    expect(monthLabel('2026-03')).toBe('março de 2026');
  });

  it('keeps only valid origin and category filters', () => {
    expect(originOrUndefined('personal')).toBe('personal');
    expect(originOrUndefined('group:12')).toBe('group:12');
    for (const bad of [null, '', 'group:', 'group:0', 'group:abc', 'groups:1', 'personal ']) {
      expect(originOrUndefined(bad)).toBeUndefined();
    }
    expect(categoryOrUndefined('food')).toBe('food');
    expect(categoryOrUndefined('none')).toBe('none');
    for (const bad of [null, '', 'FOOD', 'comida']) expect(categoryOrUndefined(bad)).toBeUndefined();
  });

  it('reads the view from the URL: only "categoria" changes it, anything else is "dia"', () => {
    const categoria: SpendingView = viewOrDefault('categoria');
    expect(categoria).toBe('categoria');
    expect(viewOrDefault('dia')).toBe('dia');
    for (const bad of [null, '', 'qualquer', 'CATEGORIA', ' categoria', 'categoria ', 'categorias', 'categ']) expect(viewOrDefault(bad)).toBe('dia');
  });
});
