import { describe, expect, it } from 'vitest';
import { paidPercent, pendingPercent } from './paymentShare';

describe('paidPercent', () => {
  it('does not show 100% while something is pending (R$ 8,00 of R$ 13.976,62)', () => {
    expect(paidPercent(13968.62, 13976.62)).toBe(99);
  });

  it('shows 100% only when nothing is pending', () => {
    expect(paidPercent(100, 100)).toBe(100);
  });

  it('rounds the usual shares as before', () => {
    expect(paidPercent(300, 1234.5)).toBe(24);
    expect(paidPercent(100, 300)).toBe(33);
    expect(paidPercent(0, 300)).toBe(0);
  });

  it('is 0 when the cycle has no expenses', () => {
    expect(paidPercent(0, 0)).toBe(0);
  });
});

describe('pendingPercent', () => {
  it('does not show 0% while something is pending', () => {
    expect(pendingPercent(8, 13976.62, 13968.62)).toBe(1);
  });

  it('shows 0% without pending and 100% when nothing is paid', () => {
    expect(pendingPercent(0, 100, 100)).toBe(0);
    expect(pendingPercent(100, 100, 0)).toBe(100);
  });

  it('does not show 100% when part of it is already paid', () => {
    expect(pendingPercent(99.8, 100, 0.2)).toBe(99);
  });

  it('rounds the usual shares as before and is 0 for an empty cycle', () => {
    expect(pendingPercent(934.5, 1234.5, 300)).toBe(76);
    expect(pendingPercent(200, 300, 100)).toBe(67);
    expect(pendingPercent(0, 0, 0)).toBe(0);
  });
});
