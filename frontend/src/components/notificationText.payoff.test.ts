import { describe, expect, it } from 'vitest';
import { notificationText } from './notificationText';

/** TASK-980 (feature 20261222-quitacao-antecipada-despesa-parcelada, plan §5): o texto do sino dos dois avisos da quitação. */
describe('notificationText: quitação antecipada', () => {
  it('payoff_submitted names who sent it, for whom, the count and the total, and asks for the creditor decision', () => {
    expect(
      notificationText('payoff_submitted', { actorName: 'Maria', debtorName: 'João', amount: '300.00', count: 3 })
    ).toMatch(/^Maria enviou a quitação de 3 parcelas, R\$\s?300,00, da parte de João\. Aguarda o seu aceite\.$/);
  });

  it('payoff_submitted says "da própria parte" when the debtor sent it himself, and singular for one quota', () => {
    expect(
      notificationText('payoff_submitted', { actorName: 'João', debtorName: 'João', amount: '100.00', count: 1 })
    ).toMatch(/^João enviou a quitação de 1 parcela, R\$\s?100,00, da própria parte\. Aguarda o seu aceite\.$/);
  });

  it('payoff_submitted without a count falls back to the total only', () => {
    expect(notificationText('payoff_submitted', { actorName: 'João', amount: '100.00' })).toMatch(
      /^João enviou a quitação de R\$\s?100,00 da própria parte\./
    );
  });

  it.each([
    ['accepted', 'aceitou'],
    ['refused', 'recusou']
  ])('payoff_decided with %s says the creditor %s it', (decision, verb) => {
    expect(
      notificationText('payoff_decided', { actorName: 'Nádia', debtorName: 'João', amount: '300.00', count: 3, decision })
    ).toMatch(new RegExp(`^Nádia ${verb} a quitação de 3 parcelas, R\\$\\s?300,00, da parte de João$`));
  });

  it('never shows the proof, the note or the refusal reason', () => {
    const text = notificationText('payoff_decided', {
      actorName: 'Nádia',
      debtorName: 'João',
      amount: '300.00',
      count: 3,
      decision: 'refused',
      reason: 'comprovante ilegível',
      note: 'pix da manhã',
      proofUrl: 'https://example.test/p.jpg'
    });

    expect(text).not.toMatch(/ilegível|manhã|example\.test/);
  });

  it('keeps the text of the single prepayment notices unchanged', () => {
    expect(notificationText('prepayment_decided', { actorName: 'Nádia', debtorName: 'João', amount: '50.00', decision: 'accepted' })).toMatch(
      /^Nádia aceitou o adiantamento de R\$\s?50,00 da parte de João$/
    );
  });
});
