import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { parseAmount, validateSpendingForm } from './SpendingExpenseDialog';

describe('SpendingExpenseDialog helpers (TASK-724)', () => {
  beforeEach(() => {
    vi.useFakeTimers({ toFake: ['Date'] });
    vi.setSystemTime(new Date(2026, 11, 15, 12));
  });

  afterEach(() => vi.useRealTimers());

  it('parses a positive amount with up to 2 decimals, with comma or dot', () => {
    expect(parseAmount('12,50')).toBe(12.5);
    expect(parseAmount('12.5')).toBe(12.5);
    expect(parseAmount(' 100 ')).toBe(100);
    expect(parseAmount('0,01')).toBe(0.01);
    expect(parseAmount('99999999.99')).toBe(99999999.99);
    for (const bad of ['', '0', '0,00', '-5', 'abc', '12,345', '1.234,56', '12,', '100000000']) {
      expect(parseAmount(bad)).toBeNull();
    }
  });

  it('accepts a valid form and points at each wrong field', () => {
    const ok = { description: 'Padaria', date: '2026-12-05', amount: '12,50' };
    expect(validateSpendingForm(ok)).toEqual({});

    expect(validateSpendingForm({ ...ok, description: '   ' })).toHaveProperty('description');
    expect(validateSpendingForm({ ...ok, description: 'a'.repeat(121) })).toHaveProperty('description');
    expect(validateSpendingForm({ ...ok, description: 'a'.repeat(120) })).toEqual({});
    expect(validateSpendingForm({ ...ok, amount: '0' })).toHaveProperty('amount');
    expect(validateSpendingForm({ ...ok, date: '' })).toHaveProperty('date');
  });

  it('keeps the date between January 2020 and the end of the current month', () => {
    const ok = { description: 'Padaria', amount: '10' };
    expect(validateSpendingForm({ ...ok, date: '2020-01-01' })).toEqual({});
    expect(validateSpendingForm({ ...ok, date: '2026-12-31' })).toEqual({});
    expect(validateSpendingForm({ ...ok, date: '2019-12-31' })).toHaveProperty('date');
    expect(validateSpendingForm({ ...ok, date: '2027-01-01' })).toHaveProperty('date');
  });
});
