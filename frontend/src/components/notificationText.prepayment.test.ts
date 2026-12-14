import { describe, expect, it } from 'vitest';
import { notificationText } from './notificationText';

/** TASK-705 (feature 20261129-adiantamento-de-parcela, plan §6 e §8): o texto do sino dos dois avisos do adiantamento. */
describe('notificationText: adiantamento', () => {
  it('prepayment_submitted names who sent it, for whom and the amount, and asks for the creditor decision', () => {
    expect(
      notificationText('prepayment_submitted', { actorName: 'Maria', debtorName: 'João', amount: '50.00' })
    ).toMatch(/^Maria enviou o adiantamento de R\$\s?50,00 da parte de João\. Aguarda o seu aceite\.$/);
  });

  it('prepayment_submitted says "da própria parte" when the debtor sent it himself', () => {
    expect(
      notificationText('prepayment_submitted', { actorName: 'João', debtorName: 'João', amount: '50.00' })
    ).toMatch(/^João enviou o adiantamento de R\$\s?50,00 da própria parte\. Aguarda o seu aceite\.$/);
  });

  it('prepayment_submitted without debtorName falls back to the own-share text', () => {
    expect(notificationText('prepayment_submitted', { actorName: 'João', amount: '50.00' })).toMatch(
      /da própria parte\./
    );
  });

  it('prepayment_decided with accepted says the creditor accepted', () => {
    expect(
      notificationText('prepayment_decided', {
        actorName: 'Nádia',
        debtorName: 'João',
        amount: '50.00',
        decision: 'accepted'
      })
    ).toMatch(/^Nádia aceitou o adiantamento de R\$\s?50,00 da parte de João$/);
  });

  it('prepayment_decided with refused says the creditor refused', () => {
    expect(
      notificationText('prepayment_decided', {
        actorName: 'Nádia',
        debtorName: 'João',
        amount: '50.00',
        decision: 'refused'
      })
    ).toMatch(/^Nádia recusou o adiantamento de R\$\s?50,00 da parte de João$/);
  });

  it('never shows the proof, the note or the refusal reason', () => {
    const text = notificationText('prepayment_decided', {
      actorName: 'Nádia',
      debtorName: 'João',
      amount: '50.00',
      decision: 'refused',
      reason: 'comprovante ilegível',
      note: 'pix da manhã',
      proofUrl: 'https://example.test/p.jpg'
    });

    expect(text).not.toMatch(/ilegível|manhã|example\.test/);
  });
});
