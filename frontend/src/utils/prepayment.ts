import type { SummaryExpense, SummaryParticipantDetail } from '../hooks/useGroupCycle';
import type { PrepaymentStatus } from '../types/prepayment';

/** Texto de cada estado do adiantamento, o mesmo em toda tela que o mostra (feature 20261129-adiantamento-de-parcela, plan §7). */
export const PREPAYMENT_STATUS_LABEL: Record<PrepaymentStatus, string> = {
  pending: 'Aguardando aceite',
  accepted: 'Aceito',
  refused: 'Recusado',
  withdrawn: 'Retirado',
  expired: 'Expirou'
};

/**
 * Os devedores por quem o usuário pode oferecer "Quitar despesa": como em `prepaymentDebtors`, ele mesmo e quem
 * ele paga, entre os participantes e nunca o credor, mas só sem quitação (lote) pendente ou aceita; o adiantamento
 * avulso não impede (a cotação deixa essas parcelas de fora). A permissão é o `canPayoff` do servidor.
 */
export function payoffDebtors(
  expense: SummaryExpense,
  viewerId: number | null,
  payForUserIds: number[]
): SummaryParticipantDetail[] {
  if (!expense.canPayoff || viewerId === null) return [];

  const taken = new Set(
    (expense.prepayments ?? [])
      .filter(row => row.batchId && (row.status === 'accepted' || row.status === 'pending'))
      .map(row => row.userId)
  );

  return (expense.participantDetails ?? []).filter(
    participant =>
      participant.id !== expense.userPayerId &&
      (participant.id === viewerId || payForUserIds.includes(participant.id)) &&
      !taken.has(participant.id)
  );
}

/**
 * Os devedores por quem o usuário pode oferecer "Adiantar" numa despesa: ele mesmo e quem ele paga
 * (`payForUserIds`), entre os participantes, nunca o credor, e sem quem já tem adiantamento aceito ou pendente
 * (o servidor recusa o segundo envio). Só escolhe **quem**: a permissão é o `canPrepay` que o servidor manda,
 * por isso sem ele a lista é vazia e o botão não aparece.
 */
export function prepaymentDebtors(
  expense: SummaryExpense,
  viewerId: number | null,
  payForUserIds: number[]
): SummaryParticipantDetail[] {
  if (!expense.canPrepay || viewerId === null) return [];

  const taken = new Set(
    (expense.prepayments ?? [])
      .filter(prepayment => prepayment.status === 'accepted' || prepayment.status === 'pending')
      .map(prepayment => prepayment.userId)
  );

  return (expense.participantDetails ?? []).filter(
    participant =>
      participant.id !== expense.userPayerId &&
      (participant.id === viewerId || payForUserIds.includes(participant.id)) &&
      !taken.has(participant.id)
  );
}
