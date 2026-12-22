import { useCallback, useEffect, useState } from 'react';
import axios from 'axios';
import { useNavigate } from 'react-router-dom';
import { API_BASE_URL } from '../config';
import type { ExpenseType } from '../types/expense';
import type { MemberResponsible } from '../types/group';
import type { ExpensePrepaid, ExpensePrepayment } from '../types/prepayment';

// 'closed_manually': competência fechada manualmente (POST .../expenses/close)
// mas ainda dentro do mês vigente — revisável (reabrir) até a virada do mês,
// diferente de 'closed' (automático, definitivo, por data).
export type CycleStatus = 'closed' | 'open' | 'future' | 'closed_manually';

// `closes_at` = data de corte definitivo (fronteira + carência); até lá um
// ciclo cuja fronteira já passou continua `open`. `settled` = ciclo totalmente
// quitado e selado (foto imutável). Ambos vêm sempre do backend.
export type SummaryCycle = {
  start: string;
  end: string;
  closes_at: string;
  status: CycleStatus;
  settled: boolean;
};

export type SummaryTotals = { total: number; paid: number; pending: number };

export type SummaryParticipantDetail = {
  id: number;
  name: string;
  avatarUrl: string | null;
};

export type SummaryExpense = {
  id: number;
  description: string;
  date: string;
  value: number;
  valuePerPerson: number;
  paid: boolean;
  paymentProofUrl: string | null;
  // Descrição do pagamento (docs/feature/concluidas/202610/20261021-comprovante-ao-marcar-paga):
  // opcional porque falta num ciclo selado antes da feature (snapshot congelado).
  paymentNote?: string | null;
  payerName: string | null;
  // Opcionais: aditivos (docs/feature/20260904-avatar-usuario-listagens/plan.md
  // §1) — ausentes num ciclo selado antes dessa mudança (snapshot congelado).
  payerAvatarUrl?: string | null;
  participants: string[];
  participantDetails?: SummaryParticipantDetail[];
  isFixed: boolean;
  // Opcionais pelo mesmo motivo (docs/feature/concluidas/202609/20260904-
  // detalhe-despesa-tipo-parcela-valores/plan.md §2): distinguem À Vista de
  // Parcelada e permitem montar "Parcelada 2/6" com o total da despesa.
  // `installmentNumber` é o nº
  // da Quota que vence NESTE ciclo — numa IN_CASH ele vem 1 (a despesa tem uma
  // Quota só) e numa FIXED ainda projetada vem null; em nenhum dos dois isso
  // significa "parcela 1 de N", então só use o campo quando expenseType for
  // IN_INSTALLMENTS.
  expenseType?: ExpenseType;
  installmentNumber?: number | null;
  installmentsTotal?: number;
  totalValue?: number;
  // Só vem `true`, e só ao credor de uma compra parcelada paga no cadastro cujo desfazer
  // ainda é possível (nenhuma parcela paga em ciclo encerrado). A decisão é do servidor
  // (docs/feature/concluidas/202610/20261027-pagamento-no-cadastro-despesa, plan §5); ausente = não oferecer.
  canUndoPurchase?: boolean;
  // Adiantamento de parcela (docs/feature/20261129-adiantamento-de-parcela, plan §5), todos opcionais e
  // aditivos: `prepayments` só quando a despesa tem adiantamento; `canPrepay` só vem `true`, para quem pode
  // enviar um (a decisão é do servidor); `prepaid` só existe com adiantamento aceito (o desconto que o
  // acerto já aplicou) e também está no snapshot.
  prepayments?: ExpensePrepayment[];
  canPrepay?: boolean;
  // Quitação antecipada (docs/feature/20261222-quitacao-antecipada-despesa-parcelada, plan §4): só vem `true`,
  // na despesa Parcelada que o espectador pode quitar por algum participante (a lista real vem da cotação).
  canPayoff?: boolean;
  prepaid?: ExpensePrepaid[];
  userPayerId: number;
  userCreatorId: number;
};

export type SummaryBalance = {
  user_id: number;
  name: string;
  avatarUrl?: string | null;
  balance: number;
  // Só vem `true`, e só em quem já saiu do grupo mas ainda é ponta de um acerto do ciclo
  // (docs/feature/concluidas/202610/20261030-saida-e-remocao-de-membro, R11/D7-B): a decisão é do servidor.
  // Ausente = membro, e o cartão não muda.
  formerMember?: boolean;
};

// Estado do comprovante de um acerto, derivado no servidor (feature 20261110-quem-paga-se-declara-e-credor-
// recusa, R5/R6): `awaiting_acceptance` é o enviado por quem paga por outra pessoa, que só vale depois do
// aceite do credor; `refused` volta o par a "a pagar". O cliente só exibe, não recalcula.
export type ConfirmationStatus = 'sent' | 'awaiting_acceptance' | 'accepted' | 'refused';

// Uma entrada do histórico de comprovantes do acerto (feature 20261114-historico-de-comprovantes-e-justificativa,
// plan §6): `replaced` (substituído por um reenvio), `withdrawn` (retirado) ou `complement` (justificativa com
// foto de quem paga pelo devedor). `status` é o estado em que o comprovante estava ao sair de cena (nulo no
// complemento); `proofUrl` é a URL assinada e vem nula quando o arquivo não está mais no disco. O servidor só
// manda isto às partes do acerto e a quem enviou a entrada; o cliente só exibe.
export type SettlementProofEntry = {
  id: number;
  kind: 'replaced' | 'withdrawn' | 'complement';
  status: 'sent' | 'awaiting_acceptance' | 'refused' | null;
  sentBy: { id: number; name: string } | null;
  amount: number;
  note: string | null;
  refusalReason: string | null;
  sentAt: string | null;
  refusedAt: string | null;
  archivedAt: string | null;
  proofUrl: string | null;
};

// O comprovante que o credor recusou, visível só às partes (o resumo esconde o recusado de todos os outros).
export type RefusedProof = {
  proofUrl: string | null;
  note: string | null;
  reason: string | null;
};

export type SummarySettlement = {
  from_user_id: number;
  to_user_id: number;
  amount: number;
  confirmedProofUrl: string | null;
  // Descrição enviada pelo devedor junto do comprovante (opcional: decorada ao
  // vivo pelo backend, mas fixtures e respostas antigas podem não trazê-la).
  confirmedNote?: string | null;
  confirmedAt: string | null;
  // Quem enviou o comprovante, só quando difere do devedor (o responsável que pagou por ele); `null`
  // quando foi o próprio devedor ou ninguém confirmou. Opcional pelo mesmo motivo de `confirmedNote`.
  confirmedBy?: MemberResponsible | null;
  // Estado do comprovante; `null` quando ninguém enviou. Opcional: fixtures e respostas antigas não o trazem,
  // e a tela trata a ausência como "enviado" (o comportamento de antes).
  confirmationStatus?: ConfirmationStatus | null;
  // Quando o credor recusou; só vem preenchido no estado `refused`.
  refusedAt?: string | null;
  // O comprovante recusado e o histórico do acerto, só para as partes (credor e devedor) e para quem enviou
  // cada entrada. Opcionais: fixtures e respostas antigas não os trazem.
  refusedProof?: RefusedProof | null;
  proofHistory?: SettlementProofEntry[];
};

export type Summary = {
  cycle: SummaryCycle;
  totals: SummaryTotals;
  expenses: SummaryExpense[];
  balances: SummaryBalance[];
  settlements: SummarySettlement[];
};

export const cycleStatusChip: Record<
  CycleStatus,
  { label: string; color: 'default' | 'info' | 'warning'; variant?: 'outlined' }
> = {
  closed: { label: 'Ciclo fechado', color: 'default' },
  open: { label: 'Ciclo em andamento', color: 'info' },
  future: { label: 'Ciclo futuro', color: 'default', variant: 'outlined' },
  closed_manually: { label: 'Fechado (revisável)', color: 'warning' },
};

type UseGroupCycleResult = {
  summary: Summary | null;
  loading: boolean;
  error: string | null;
  cyclesAgo: number;
  goToPreviousCycle: () => void;
  goToNextCycle: () => void;
  reload: () => void;
};

/**
 * Busca o resumo de despesas/saldos do grupo na competência selecionada
 * (`GET /groups/{groupId}/expenses/summary`) e expõe a navegação por ciclo
 * (`cyclesAgo`) — compartilhado entre a tela de despesas (`ExpenseManager`) e a
 * de pagamentos (`Payments`), que devem navegar pela mesma noção
 * real de competência (`BillingCycle` do backend), não por mês calendário.
 *
 * Ao trocar de grupo, resolve primeiro em qual ciclo abrir via
 * `GET .../expenses/focus-cycle` (o ciclo fechado/em carência mais recente
 * ainda com pendência, ou 0) e só então busca o `summary` — `focusResolved`
 * segura o fetch de summary para evitar o flash "abre no 0 e pula".
 */
export function useGroupCycle(groupId: string | undefined): UseGroupCycleResult {
  const navigate = useNavigate();

  const [summary, setSummary] = useState<Summary | null>(null);
  const [loading, setLoading] = useState<boolean>(true);
  const [error, setError] = useState<string | null>(null);
  const [cyclesAgo, setCyclesAgo] = useState<number>(0);
  const [focusResolved, setFocusResolved] = useState<boolean>(false);
  const [reloadToken, setReloadToken] = useState<number>(0);

  // Ao trocar de grupo: reseta e pergunta ao backend qual ciclo focar.
  useEffect(() => {
    if (!groupId) return;

    setFocusResolved(false);

    const token = localStorage.getItem('accessToken');
    axios
      .get<{ cycles_ago: number }>(`${API_BASE_URL}/api/groups/${groupId}/expenses/focus-cycle`, {
        headers: { Authorization: token ? `Bearer ${token}` : '' }
      })
      .then(res => setCyclesAgo(res.data.cycles_ago ?? 0))
      .catch(() => setCyclesAgo(0))
      .finally(() => setFocusResolved(true));
  }, [groupId]);

  useEffect(() => {
    if (!groupId || !focusResolved) return;

    setLoading(true);
    setError(null);

    const token = localStorage.getItem('accessToken');
    axios
      .get<Summary>(`${API_BASE_URL}/api/groups/${groupId}/expenses/summary`, {
        headers: { Authorization: token ? `Bearer ${token}` : '' },
        params: { cycles_ago: cyclesAgo }
      })
      .then(res => setSummary(res.data))
      .catch(err => {
        console.error('Erro ao carregar resumo do grupo:', err);
        if (err.response?.status === 401) {
          navigate('/', { replace: true });
          return;
        }
        setError('Falha ao carregar o resumo do grupo.');
      })
      .finally(() => setLoading(false));
  }, [groupId, cyclesAgo, focusResolved, reloadToken, navigate]);

  const goToPreviousCycle = useCallback(() => setCyclesAgo(prev => prev + 1), []);
  const goToNextCycle = useCallback(() => setCyclesAgo(prev => prev - 1), []);
  const reload = useCallback(() => setReloadToken(prev => prev + 1), []);

  return { summary, loading, error, cyclesAgo, goToPreviousCycle, goToNextCycle, reload };
}
