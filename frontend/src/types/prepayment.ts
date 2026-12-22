/**
 * Tipos do adiantamento de parcela: o devedor (ou quem paga por ele) paga a própria parte de uma parcela que
 * o credor já marcou paga, antes de o ciclo fechar; o credor aceita ou recusa.
 *
 * Espelham o contrato de `summary`/`close`/`reopen` (`QuotaPrepaymentService::decorate`) e das quatro rotas
 * `/expenses/{id}/prepayment` (feature 20261129-adiantamento-de-parcela, plan §5). Tudo vem calculado do
 * servidor: o cliente só exibe e manda de volta o que recebeu.
 */

/**
 * Estado do adiantamento. `expired` é o pendente cujo ciclo deixou de aceitar decisão (o acerto já traz o valor
 * cheio); `withdrawn` é o retirado por quem enviou ou pelo devedor. Só `accepted` desconta o acerto.
 */
export type PrepaymentStatus = 'pending' | 'accepted' | 'refused' | 'withdrawn' | 'expired';

/**
 * Um adiantamento numa despesa do ciclo (`expenses[].prepayments`). `proofUrl`, `note` e `refusalReason` só vêm
 * preenchidos para o credor, o devedor e quem enviou; para os demais membros são nulos.
 */
export type ExpensePrepayment = {
  userId: number;
  userName: string | null;
  amount: number;
  status: PrepaymentStatus;
  sentBy: { id: number; name: string } | null;
  proofUrl: string | null;
  note: string | null;
  refusalReason: string | null;
  /**
   * Identifica a quitação (lote de parcelas decidido de uma vez) a que a linha pertence; `null`/ausente na
   * linha avulsa da 075. Linha de lote não tem ações de linha: só as do lote (`useQuotaPayoff`).
   */
  batchId?: string | null;
};

/** O que o desconto aceito deixa no ciclo (`expenses[].prepaid`): só existe com adiantamento aceito. */
export type ExpensePrepaid = { userId: number; amount: number };

/** Ações do hook `useQuotaPrepayment`; `onSuccess` recebe a que terminou. */
export type PrepaymentAction = 'send' | 'accept' | 'refuse' | 'withdraw';

/**
 * Quitação antecipada (feature 20261222-quitacao-antecipada-despesa-parcelada): o devedor quita de uma vez todas
 * as parcelas em aberto de uma despesa Parcelada, com um comprovante e um total; o credor decide o lote inteiro.
 */

/** Motivo de uma parcela ficar de fora da quitação: já adiantada (pendente ou aceita) ou de ciclo já fechado. */
export type PayoffExcludedReason = 'already_prepaid' | 'closed';

/** Uma parcela incluída na cotação (`GET /expenses/{id}/payoff`). `amount` é a parte do devedor, já arredondada. */
export type PayoffQuotaLine = {
  number: number;
  dateExpected: string;
  cycleStart: string;
  amount: number;
  paid: boolean;
};

/** Uma parcela que não entra no total, com o motivo (R3/R6). */
export type PayoffExcludedLine = { number: number; reason: PayoffExcludedReason };

/** A cotação: o que a quitação cobraria agora, calculado do servidor e sem gravar nada. */
export type PayoffQuote = {
  total: number;
  count: number;
  quotas: PayoffQuotaLine[];
  excluded: PayoffExcludedLine[];
};

/** Ações do hook `useQuotaPayoff`; `onSuccess` recebe a que terminou. */
export type PayoffAction = 'send' | 'accept' | 'refuse' | 'withdraw';
