import React, { useCallback, useEffect, useMemo, useState } from 'react';
import axios from 'axios';
import { apiErrorMessage } from '../utils/expenseRequest';
import {
  Box,
  Button,
  Card,
  CardContent,
  Chip,
  CircularProgress,
  Dialog,
  DialogActions,
  DialogContent,
  DialogContentText,
  DialogTitle,
  Grid,
  IconButton,
  Snackbar,
  Alert,
  Stack,
  Typography
} from '@mui/material';
import { useParams } from 'react-router-dom';
import ArrowBackIosNewIcon from '@mui/icons-material/ArrowBackIosNew';
import ArrowForwardIosIcon from '@mui/icons-material/ArrowForwardIos';
import PhotoCameraOutlinedIcon from '@mui/icons-material/PhotoCameraOutlined';
import UndoIcon from '@mui/icons-material/Undo';
import AttachFileOutlinedIcon from '@mui/icons-material/AttachFileOutlined';
import PaymentsOutlinedIcon from '@mui/icons-material/PaymentsOutlined';
import { API_BASE_URL } from '../config';
import { useGroupCycle, cycleStatusChip, SummaryExpense, SummarySettlement } from '../hooks/useGroupCycle';
import { usePaymentActions } from '../hooks/usePaymentActions';
import { useCurrentUserId } from '../hooks/useCurrentUserId';
import { useSettlementDecision, type SettlementDecisionAction } from '../hooks/useSettlementDecision';
import { useSettlementComplement } from '../hooks/useSettlementComplement';
import { useQuotaPrepayment } from '../hooks/useQuotaPrepayment';
import { useQuotaPayoff } from '../hooks/useQuotaPayoff';
import useProofViewer from '../hooks/useProofViewer';
import SettlementComplementDialog from '../components/SettlementComplementDialog';
import PrepaymentBadges from '../components/PrepaymentBadges';
import PayoffQuoteDialog from '../components/PayoffQuoteDialog';
import RefuseReasonDialog from '../components/RefuseReasonDialog';
import PaymentSettlementsPanel, { SettlementsTab } from '../components/PaymentSettlementsPanel';
import PaymentProofDialog, { PaymentProofValue } from '../components/PaymentProofDialog';
import PixPaymentDialog from '../components/PixPaymentDialog';
import UserAvatar from '../components/UserAvatar';
import DespesasThemeScope from '../theme/DespesasThemeScope';
import type { MemberResponsible } from '../types/group';
import { formatShortDate } from '../utils/dates';
import { expenseRowKey, sortExpensesByOccurrence } from '../utils/cycleOrdering';
import { prepaymentDebtors, payoffDebtors } from '../utils/prepayment';
import { hasPixKey } from '../utils/pixKey';
import type { PayoffAction, PayoffQuote, PrepaymentAction } from '../types/prepayment';
import ExpenseFilterBar from '../components/ExpenseFilterBar';
import { useExpenseFilters } from '../hooks/useExpenseFilters';
import { usePersonalView } from '../hooks/usePersonalView';
import PersonalViewToggle from '../components/PersonalViewToggle';
import { buildPersonalScope } from '../utils/personalScope';

const DECISION_NOTICE: Record<SettlementDecisionAction, string> = {
  accept: 'Comprovante aceito.',
  refuse: 'Comprovante recusado.',
  destroy: 'Comprovante retirado.'
};

const PREPAYMENT_NOTICE: Record<PrepaymentAction, string> = {
  send: 'Adiantamento enviado. Falta o credor aceitar.',
  accept: 'Adiantamento aceito.',
  refuse: 'Adiantamento recusado.',
  withdraw: 'Adiantamento retirado.'
};

const PAYOFF_NOTICE: Record<PayoffAction, string> = {
  send: 'Quitação enviada. Falta o credor aceitar.',
  accept: 'Quitação aceita.',
  refuse: 'Quitação recusada.',
  withdraw: 'Quitação retirada.'
};

const formatMoney = (value: number): string =>
  value.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

type GroupMemberPix = {
  id: number;
  name: string;
  email: string;
  // `pix` falta quando o membro escolheu esconder o contato; `has_pix` diz se há chave (use `hasPixKey`).
  pix?: string | null;
  has_pix?: boolean;
  avatar_url: string | null;
  // Quem paga por este membro neste grupo (feature 20261109-responsavel-do-devedor).
  responsibles?: MemberResponsible[];
};

const Payments: React.FC = () => {
  const { id: groupId } = useParams<{ id: string }>();
  // O comprovante abre num diálogo em vez de outra aba (feature 20261120-ver-comprovante-em-modal, TASK-660).
  const { proofLinkProps, proofViewer } = useProofViewer();
  const { summary, loading, error, cyclesAgo, goToPreviousCycle, goToNextCycle, reload } = useGroupCycle(groupId);

  const currentUserId = useCurrentUserId();

  // Aba de acertos escolhida. Mora aqui, e não no painel, porque `useGroupCycle` marca
  // `loading` a cada busca (navegar de ciclo, recarregar) e a página troca o conteúdo
  // por um spinner: um estado do painel se perderia
  // (docs/feature/concluidas/202610/20261026-organizacao-despesas-pagamentos/plan.md §8).
  const [settlementsTab, setSettlementsTab] = useState<SettlementsTab>('toPay');

  // Membros do grupo com email/chave Pix — usado só pra resolver, ao clicar
  // num valor a pagar, se o credor tem Pix cadastrado e qual o e-mail pra
  // chamar /pix/generate (docs/feature/concluidas/202608/20260825-pagamentos-grid-pix/plan.md §1).
  const [members, setMembers] = useState<GroupMemberPix[]>([]);

  useEffect(() => {
    if (!groupId) return;

    const token = localStorage.getItem('accessToken');
    axios
      .get<GroupMemberPix[]>(`${API_BASE_URL}/api/groups/${groupId}/members`, {
        headers: { Authorization: token ? `Bearer ${token}` : '' }
      })
      .then(res => setMembers(res.data))
      .catch(err => console.error('Erro ao carregar membros do grupo:', err));
  }, [groupId]);

  // Ids de quem o usuário logado paga: os membros cuja lista `responsibles` o contém. Nos acertos deles
  // a tela oferece os mesmos botões do devedor (feature 20261109-responsavel-do-devedor, plan.md §10).
  const payForUserIds = useMemo(
    () =>
      currentUserId === null
        ? []
        : members
            .filter(member => (member.responsibles ?? []).some(responsible => responsible.id === currentUserId))
            .map(member => member.id),
    [members, currentUserId]
  );

  // Minha visão do painel de acertos (feature 20261222-visao-pagamentos-personalizada): o vínculo é o
  // mesmo `members` de cima e a escolha é a mesma da tela de Despesas (uma preferência por grupo).
  // `members` começa vazio e um grupo real tem ao menos o usuário: lista vazia = ainda não carregou,
  // e aí vale a Visão do grupo, nunca uma Minha visão incompleta.
  const personalScope = useMemo(
    () => (members.length > 0 ? buildPersonalScope(members, currentUserId) : null),
    [members, currentUserId]
  );
  const personalView = usePersonalView(groupId, personalScope);

  const {
    payingExpenseId,
    payError,
    paySuccess,
    unpaySuccess,
    editSuccess,
    dismissPayError,
    dismissPaySuccess,
    dismissUnpaySuccess,
    dismissEditSuccess,
    canPay,
    canUnpay,
    canEditProof,
    handlePay,
    handleUnpay,
    handleEditProof
  } = usePaymentActions(currentUserId, summary, cyclesAgo, reload);

  // Popup "Confirmar pagamento" do credor: foto OU descrição, o mesmo
  // componente do ✓ de Despesas (docs/feature/concluidas/202610/20261021-comprovante-ao-marcar-paga,
  // decisão D2 — antes a foto era obrigatória aqui, plan.md §6 da tela de Pagamentos).
  const [confirmExpenseId, setConfirmExpenseId] = useState<number | null>(null);

  const confirmPayment = ({ file, note }: PaymentProofValue) => {
    if (confirmExpenseId === null) return;
    handlePay(confirmExpenseId, file ? { proof: file, note } : { note });
    setConfirmExpenseId(null);
  };

  // "Editar comprovante" (despesa já paga): popup próprio, com estado separado do
  // `confirmExpenseId` acima — docs/feature/concluidas/202610/20261022-editar-comprovante-depois-de-paga.
  // O id do alvo não é zerado ao fechar: o popup continua mostrando a mesma
  // despesa durante a animação de saída. Quem manda abrir é `editProofOpen`.
  const [editProofExpenseId, setEditProofExpenseId] = useState<number | null>(null);
  const [editProofOpen, setEditProofOpen] = useState<boolean>(false);

  const openEditProof = (expenseId: number) => {
    setEditProofExpenseId(expenseId);
    setEditProofOpen(true);
  };

  const confirmEditProof = ({ file, note, removeProof }: PaymentProofValue) => {
    if (editProofExpenseId === null) return;
    handleEditProof(editProofExpenseId, { proof: file ?? undefined, removeProof, note });
    setEditProofOpen(false);
  };

  // Valor a pagar por pessoa: ao clicar num settlement, abre o Pix do credor
  // se ele tiver chave cadastrada, senão avisa (docs/feature/concluidas/202608/20260825-pagamentos-grid-pix/plan.md §2).
  const [pixTarget, setPixTarget] = useState<{ settlement: SummarySettlement; member: GroupMemberPix } | null>(null);
  const [noPixWarning, setNoPixWarning] = useState<string | null>(null);

  const handleSelectSettlement = (settlement: SummarySettlement) => {
    const creditor = members.find(m => m.id === settlement.to_user_id);

    if (!creditor) {
      setNoPixWarning('Não foi possível identificar esse credor.');
      return;
    }

    if (!hasPixKey(creditor)) {
      setNoPixWarning(`${creditor.name} ainda não cadastrou uma chave Pix.`);
      return;
    }

    setPixTarget({ settlement, member: creditor });
  };

  // Enviar comprovante do pagamento do settlement (devedor) — conceito
  // distinto de confirmar uma despesa (isso continua com o credor, acima).
  // Ver docs/feature/concluidas/202608/20260825-pagamentos-grid-pix/plan.md §6.
  const [confirmSettlementTarget, setConfirmSettlementTarget] = useState<SummarySettlement | null>(null);
  const [confirmingSettlement, setConfirmingSettlement] = useState<boolean>(false);
  const [settlementConfirmError, setSettlementConfirmError] = useState<string | null>(null);
  const [settlementConfirmSuccess, setSettlementConfirmSuccess] = useState<boolean>(false);

  const openConfirmSettlementDialog = (settlement: SummarySettlement) => {
    setConfirmSettlementTarget(settlement);
    setSettlementConfirmError(null);
  };

  const closeConfirmSettlementDialog = () => {
    setConfirmSettlementTarget(null);
  };

  // Aqui a foto continua obrigatória (o backend exige `comprovante`); a
  // descrição é só um complemento opcional (specify R2).
  const confirmSettlementPayment = ({ file, note }: PaymentProofValue) => {
    if (!confirmSettlementTarget || !file || !groupId) return;

    setConfirmingSettlement(true);
    setSettlementConfirmError(null);

    const token = localStorage.getItem('accessToken');
    const form = new FormData();
    form.append('to_user_id', String(confirmSettlementTarget.to_user_id));
    // Só ao pagar por um dependente: o backend confere o vínculo (403 sem ele). Pagar por si mesmo segue
    // como sempre, sem o campo.
    if (confirmSettlementTarget.from_user_id !== currentUserId) {
      form.append('from_user_id', String(confirmSettlementTarget.from_user_id));
    }
    form.append('comprovante', file);
    if (note) form.append('descricao', note);
    // Sem isto o backend assume o ciclo corrente (aberto) e recusa o acerto de um
    // ciclo anterior já fechado: "só pode ser confirmado depois que a competência
    // é fechada". Mesmo parâmetro que `handlePay`/`handleUnpay` já mandam.
    form.append('cycles_ago', String(cyclesAgo));

    axios
      .post(`${API_BASE_URL}/api/groups/${groupId}/settlements/confirm`, form, {
        headers: { Authorization: token ? `Bearer ${token}` : '' }
      })
      .then(() => {
        setSettlementConfirmSuccess(true);
        closeConfirmSettlementDialog();
        reload();
      })
      .catch(err => {
        console.error('Erro ao confirmar pagamento do settlement:', err);
        setSettlementConfirmError(apiErrorMessage(err, 'Falha ao enviar o comprovante.'));
      })
      .finally(() => setConfirmingSettlement(false));
  };

  // Aceitar, recusar e excluir o comprovante de um acerto (feature 20261110-quem-paga-se-declara-e-credor-
  // recusa, plan §11). Depois de cada ação a tela avisa e recarrega o ciclo; a falha mostra a mensagem do
  // servidor e reabilita os botões.
  const [decisionNotice, setDecisionNotice] = useState<string | null>(null);
  const handleDecisionSuccess = useCallback(
    (action: SettlementDecisionAction) => {
      setDecisionNotice(DECISION_NOTICE[action]);
      reload();
    },
    [reload]
  );
  const decision = useSettlementDecision(groupId, handleDecisionSuccess);

  // Justificativa com foto de quem paga pelo devedor (feature 20261114-historico-de-comprovantes-e-justificativa,
  // plan §12): o diálogo fica aberto até o sucesso; a falha mostra a mensagem do servidor dentro dele.
  const [complementing, setComplementing] = useState<SummarySettlement | null>(null);
  const handleComplementSuccess = useCallback(() => {
    setComplementing(null);
    setDecisionNotice('Justificativa e comprovante enviados.');
    reload();
  }, [reload]);
  const complement = useSettlementComplement(groupId, handleComplementSuccess);

  // Adiantamento da parte de uma parcela já paga pelo credor (feature 20261129-adiantamento-de-parcela, plan §7):
  // primeiro o Pix do credor (o valor é a parte do devedor), depois o comprovante obrigatório. O diálogo do
  // comprovante fica aberto até o sucesso; a falha mostra a mensagem do servidor dentro dele.
  const [prepayTarget, setPrepayTarget] = useState<{
    expenseId: number;
    debtorId: number;
    creditorId: number;
    amount: number;
    step: 'pix' | 'proof';
  } | null>(null);

  const handlePrepaymentSuccess = useCallback(
    (action: PrepaymentAction) => {
      setDecisionNotice(PREPAYMENT_NOTICE[action]);
      if (action === 'send') setPrepayTarget(null);
      reload();
    },
    [reload]
  );
  const prepayment = useQuotaPrepayment(handlePrepaymentSuccess);

  const startPrepayment = (exp: SummaryExpense, debtorId: number) => {
    prepayment.clearError();
    const creditor = members.find(m => m.id === exp.userPayerId);
    const target = { expenseId: exp.id, debtorId, creditorId: exp.userPayerId, amount: exp.valuePerPerson };

    // Sem chave Pix a pessoa pode ter pago por outro meio: avisa e vai direto ao comprovante.
    if (!hasPixKey(creditor)) {
      setNoPixWarning(creditor ? `${creditor.name} ainda não cadastrou uma chave Pix.` : 'Não foi possível identificar esse credor.');
      setPrepayTarget({ ...target, step: 'proof' });
      return;
    }

    setPrepayTarget({ ...target, step: 'pix' });
  };

  type PrepaymentRef = { expenseId: number; debtorId: number };

  // Quitação antecipada (feature 20261222-quitacao-antecipada-despesa-parcelada, plan §6): a cotação (total,
  // parcelas incluídas e excluídas) vem do servidor antes de tudo; confirmar leva ao Pix do total e depois ao
  // comprovante obrigatório, como no adiantamento avulso. Sem `cycles_ago`: o lote atravessa os ciclos.
  const [payoffTarget, setPayoffTarget] = useState<{
    expenseId: number;
    debtorId: number;
    creditorId: number;
    quote: PayoffQuote;
    step: 'quote' | 'pix' | 'proof';
  } | null>(null);

  const handlePayoffSuccess = useCallback(
    (action: PayoffAction) => {
      setDecisionNotice(PAYOFF_NOTICE[action]);
      if (action === 'send') setPayoffTarget(null);
      reload();
    },
    [reload]
  );
  const payoff = useQuotaPayoff(handlePayoffSuccess);

  const startPayoff = async (exp: SummaryExpense, debtorId: number) => {
    payoff.clearError();
    const quote = await payoff.quote(exp.id, debtorId);
    if (quote) setPayoffTarget({ expenseId: exp.id, debtorId, creditorId: exp.userPayerId, quote, step: 'quote' });
  };

  const continuePayoff = () => {
    if (!payoffTarget) return;
    const creditor = members.find(m => m.id === payoffTarget.creditorId);

    // Sem chave Pix a pessoa pode ter pago por outro meio: avisa e vai direto ao comprovante.
    if (!hasPixKey(creditor)) {
      setNoPixWarning(creditor ? `${creditor.name} ainda não cadastrou uma chave Pix.` : 'Não foi possível identificar esse credor.');
      setPayoffTarget({ ...payoffTarget, step: 'proof' });
      return;
    }

    setPayoffTarget({ ...payoffTarget, step: 'pix' });
  };

  // Recusar (com motivo) e retirar a quitação inteira: o mesmo desenho do adiantamento, sem `cycles_ago`.
  const [refusingPayoff, setRefusingPayoff] = useState<PrepaymentRef | null>(null);
  const [withdrawingPayoff, setWithdrawingPayoff] = useState<PrepaymentRef | null>(null);

  const payoffCreditor = payoffTarget ? members.find(m => m.id === payoffTarget.creditorId) : undefined;
  const payoffDebtorName = payoffTarget
    ? payoffTarget.debtorId === currentUserId
      ? 'você'
      : members.find(m => m.id === payoffTarget.debtorId)?.name ?? 'quem você paga'
    : '';

  // Recusar e retirar um adiantamento abrem um diálogo antes de chamar o servidor (o motivo; a confirmação).
  const [refusingPrepayment, setRefusingPrepayment] = useState<PrepaymentRef | null>(null);
  const [withdrawingPrepayment, setWithdrawingPrepayment] = useState<PrepaymentRef | null>(null);

  const prepayCreditor = prepayTarget ? members.find(m => m.id === prepayTarget.creditorId) : undefined;

  const expenses = summary?.expenses ?? [];

  // Ordem de apresentação: em aberto antes das pagas e, em cada grupo, data da ocorrência
  // decrescente, desempate por id (item 160); `expenses` (a lista da API, sem ordenar) segue
  // alimentando o estado vazio e a busca por id do popup de comprovante
  // (docs/feature/concluidas/202610/20261026-organizacao-despesas-pagamentos/plan.md §5).
  const sortedExpenses = useMemo(() => sortExpensesByOccurrence(summary?.expenses ?? []), [summary]);

  // Busca, tipo, credor, devedores e status: os mesmos de Despesas (mesmo hook e mesma barra),
  // sobre a lista já ordenada e só para ela — estado local desta tela, sem persistência (plan.md §4).
  const filters = useExpenseFilters(sortedExpenses);
  const { filteredExpenses } = filters;
  // Sempre da lista atual (nunca um objeto guardado): depois de recarregar, o
  // popup abre com a descrição e a foto que estão gravadas agora.
  const editProofExpense = expenses.find(exp => exp.id === editProofExpenseId) ?? null;

  return (
    <DespesasThemeScope>
      {loading ? (
        <Box display="flex" justifyContent="center" mt={4}>
          <CircularProgress />
        </Box>
      ) : error ? (
        <Typography color="error">{error}</Typography>
      ) : summary ? (
        <>
          <Box display="flex" alignItems="center" justifyContent="center" mb={1} gap={1}>
            <IconButton onClick={goToPreviousCycle} aria-label="Ciclo anterior">
              <ArrowBackIosNewIcon />
            </IconButton>
            <Typography
              variant="h6"
              textTransform="capitalize"
              sx={{ flexGrow: 1, minWidth: 0, textAlign: 'center', fontSize: { xs: '1rem', md: '1.25rem' } }}
            >
              {formatShortDate(summary.cycle.start)} – {formatShortDate(summary.cycle.end)}
            </Typography>
            <IconButton onClick={goToNextCycle} aria-label="Próximo ciclo">
              <ArrowForwardIosIcon />
            </IconButton>
          </Box>

          <Box display="flex" justifyContent="center" mb={3}>
            <Chip
              label={cycleStatusChip[summary.cycle.status].label}
              color={cycleStatusChip[summary.cycle.status].color}
              variant={cycleStatusChip[summary.cycle.status].variant}
              size="small"
            />
          </Box>

          <Grid container spacing={3}>
            <Grid size={{ xs: 12, md: 7 }}>
              <Typography variant="subtitle1" fontWeight={700} gutterBottom>
                Despesas do ciclo
              </Typography>

              {/* Os filtros só afetam esta lista: os acertos e os saldos ao lado seguem representando a competência inteira. */}
              <ExpenseFilterBar filters={filters} />

              {expenses.length === 0 ? (
                <Typography color="text.secondary">Nenhuma despesa nesta competência.</Typography>
              ) : filteredExpenses.length === 0 ? (
                <Typography color="text.secondary">Nenhuma despesa encontrada para esse filtro.</Typography>
              ) : (
                <Stack spacing={2}>
                  {filteredExpenses.map((exp: SummaryExpense) => (
                    <Card key={expenseRowKey(exp)} variant="outlined">
                      <CardContent>
                        <Box display="flex" justifyContent="space-between" alignItems="flex-start" gap={1}>
                          <Typography variant="subtitle1" fontWeight="bold">
                            {exp.description}
                          </Typography>
                          <Chip
                            label={exp.paid ? 'Paga' : 'Pendente'}
                            color={exp.paid ? 'success' : 'warning'}
                            size="small"
                          />
                        </Box>

                        <Typography variant="body2" color="text.secondary" sx={{ mt: 0.5 }}>
                          Data: {formatShortDate(exp.date)}
                        </Typography>

                        <Box display="flex" alignItems="center" gap={1} sx={{ my: 0.5 }}>
                          <Typography variant="body2" color="text.secondary">
                            Credor:
                          </Typography>
                          <UserAvatar
                            name={exp.payerName ?? '-'}
                            avatarUrl={exp.payerAvatarUrl}
                            sx={{ width: 24, height: 24, fontSize: '0.7rem' }}
                          />
                          <Typography variant="body2" color="text.secondary">
                            {exp.payerName ?? '-'}
                          </Typography>
                        </Box>
                        <Typography variant="body2" color="text.secondary">
                          Valor Total: R$ {formatMoney(exp.value)}
                        </Typography>
                        <Typography variant="body2" color="text.secondary">
                          Valor por pessoa: R$ {formatMoney(exp.valuePerPerson)}
                        </Typography>
                        <Typography variant="body2" color="text.secondary">
                          Pagadores: {exp.participants.join(', ')}
                        </Typography>

                        {exp.prepayments && exp.prepayments.length > 0 && (
                          <PrepaymentBadges
                            prepayments={exp.prepayments}
                            currentUserId={currentUserId}
                            creditorId={exp.userPayerId}
                            busy={prepayment.busy || payoff.busy}
                            proofLinkProps={proofLinkProps}
                            onAccept={row => prepayment.accept(exp.id, row.userId, cyclesAgo)}
                            onRefuse={row => setRefusingPrepayment({ expenseId: exp.id, debtorId: row.userId })}
                            onWithdraw={row => setWithdrawingPrepayment({ expenseId: exp.id, debtorId: row.userId })}
                            onAcceptPayoff={debtorId => payoff.accept(exp.id, debtorId)}
                            onRefusePayoff={debtorId => setRefusingPayoff({ expenseId: exp.id, debtorId })}
                            onWithdrawPayoff={debtorId => setWithdrawingPayoff({ expenseId: exp.id, debtorId })}
                          />
                        )}

                        {exp.paid && exp.paymentProofUrl && (
                          <Typography variant="body2" mt={1}>
                            <a {...proofLinkProps(exp.paymentProofUrl)}>
                              Ver comprovante
                            </a>
                          </Typography>
                        )}

                        {exp.paid && exp.paymentNote && (
                          <Typography variant="body2" color="text.secondary" mt={1} sx={{ overflowWrap: 'anywhere' }}>
                            Descrição do pagamento: {exp.paymentNote}
                          </Typography>
                        )}

                        <Box display="flex" justifyContent="flex-end" flexWrap="wrap" mt={2} gap={1}>
                          {prepaymentDebtors(exp, currentUserId, payForUserIds).map(debtor => (
                            <Button
                              key={debtor.id}
                              size="small"
                              variant="outlined"
                              startIcon={<PaymentsOutlinedIcon />}
                              disabled={prepayment.busy}
                              onClick={() => startPrepayment(exp, debtor.id)}
                            >
                              {debtor.id === currentUserId ? 'Adiantar minha parte' : `Adiantar a parte de ${debtor.name}`}
                            </Button>
                          ))}
                          {payoffDebtors(exp, currentUserId, payForUserIds).map(debtor => (
                            <Button
                              key={`payoff-${debtor.id}`}
                              size="small"
                              variant="outlined"
                              startIcon={<PaymentsOutlinedIcon />}
                              disabled={prepayment.busy || payoff.busy}
                              onClick={() => startPayoff(exp, debtor.id)}
                            >
                              {debtor.id === currentUserId ? 'Quitar despesa' : `Quitar despesa de ${debtor.name}`}
                            </Button>
                          ))}
                          {canPay(exp) && (
                            <Button
                              size="small"
                              variant="contained"
                              startIcon={<PhotoCameraOutlinedIcon />}
                              disabled={payingExpenseId === exp.id}
                              onClick={() => setConfirmExpenseId(exp.id)}
                            >
                              Confirmar pagamento
                            </Button>
                          )}
                          {canEditProof(exp) && (
                            <Button
                              size="small"
                              variant="outlined"
                              startIcon={<AttachFileOutlinedIcon />}
                              disabled={payingExpenseId === exp.id}
                              onClick={() => openEditProof(exp.id)}
                            >
                              Editar comprovante
                            </Button>
                          )}
                          {canUnpay(exp) && (
                            <Button
                              size="small"
                              variant="outlined"
                              startIcon={<UndoIcon />}
                              disabled={payingExpenseId === exp.id}
                              onClick={() => handleUnpay(exp.id)}
                            >
                              Desfazer pagamento
                            </Button>
                          )}
                        </Box>
                      </CardContent>
                    </Card>
                  ))}
                </Stack>
              )}
            </Grid>

            <Grid size={{ xs: 12, md: 5 }}>
              <PersonalViewToggle
                view={personalView.view}
                onChange={personalView.setView}
                isAvailable={personalView.isAvailable}
              />
              <PaymentSettlementsPanel
                scope={personalScope}
                view={personalView.view}
                settlements={summary.settlements}
                balances={summary.balances}
                currentUserId={currentUserId}
                canConfirm={
                  (summary.cycle.status === 'closed' || summary.cycle.status === 'closed_manually') &&
                  !summary.cycle.settled
                }
                cycleSettled={summary.cycle.settled}
                tab={settlementsTab}
                onTabChange={setSettlementsTab}
                onPayWithPix={handleSelectSettlement}
                onSendProof={openConfirmSettlementDialog}
                payForUserIds={payForUserIds}
                onAccept={settlement => decision.accept(settlement.from_user_id, settlement.to_user_id, cyclesAgo)}
                onRefuse={(settlement, reason) => decision.refuse(settlement.from_user_id, settlement.to_user_id, cyclesAgo, reason)}
                onDelete={settlement => decision.destroy(settlement.from_user_id, settlement.to_user_id, cyclesAgo)}
                onComplement={settlement => {
                  complement.clearError();
                  setComplementing(settlement);
                }}
                decisionBusy={decision.busy}
              />
            </Grid>
          </Grid>
        </>
      ) : null}

      <PaymentProofDialog
        open={confirmExpenseId !== null}
        title="Confirmar pagamento"
        description="Anexe uma foto do comprovante ou descreva o pagamento."
        photoLabel="Selecionar foto"
        requirePhoto={false}
        onClose={() => setConfirmExpenseId(null)}
        onConfirm={confirmPayment}
      />

      {/* Popup de edição do comprovante de uma despesa já paga */}
      <PaymentProofDialog
        open={editProofOpen && editProofExpense !== null}
        title="Editar comprovante"
        description="Troque a foto, remova-a ou ajuste a descrição. O pagamento continua marcado como pago."
        photoLabel={editProofExpense?.paymentProofUrl ? 'Trocar a foto' : 'Selecionar foto'}
        requirePhoto={false}
        confirmLabel="Salvar"
        initialNote={editProofExpense?.paymentNote ?? ''}
        currentProofUrl={editProofExpense?.paymentProofUrl ?? null}
        onClose={() => setEditProofOpen(false)}
        onConfirm={confirmEditProof}
      />

      {pixTarget && (
        <PixPaymentDialog
          open={pixTarget !== null}
          onClose={() => setPixTarget(null)}
          targetEmail={pixTarget.member.email}
          targetName={pixTarget.member.name}
          targetAvatarUrl={pixTarget.member.avatar_url}
          amount={pixTarget.settlement.amount}
        />
      )}

      {prepayTarget?.step === 'pix' && prepayCreditor && hasPixKey(prepayCreditor) && (
        <PixPaymentDialog
          open
          onClose={() => setPrepayTarget(null)}
          targetEmail={prepayCreditor.email}
          targetName={prepayCreditor.name}
          targetAvatarUrl={prepayCreditor.avatar_url}
          amount={prepayTarget.amount}
          onContinue={() => setPrepayTarget({ ...prepayTarget, step: 'proof' })}
        />
      )}

      <PayoffQuoteDialog
        open={payoffTarget?.step === 'quote'}
        quote={payoffTarget?.quote ?? null}
        debtorLabel={payoffDebtorName}
        onCancel={() => setPayoffTarget(null)}
        onConfirm={continuePayoff}
      />

      {payoffTarget?.step === 'pix' && payoffCreditor && hasPixKey(payoffCreditor) && (
        <PixPaymentDialog
          open
          onClose={() => setPayoffTarget(null)}
          targetEmail={payoffCreditor.email}
          targetName={payoffCreditor.name}
          targetAvatarUrl={payoffCreditor.avatar_url}
          amount={payoffTarget.quote.total}
          onContinue={() => setPayoffTarget({ ...payoffTarget, step: 'proof' })}
        />
      )}

      <Snackbar
        open={payoff.error !== null && payoffTarget?.step !== 'proof'}
        autoHideDuration={6000}
        onClose={payoff.clearError}
        anchorOrigin={{ vertical: 'bottom', horizontal: 'center' }}
      >
        <Alert onClose={payoff.clearError} severity="error" variant="filled">
          {payoff.error}
        </Alert>
      </Snackbar>

      <PaymentProofDialog
        open={payoffTarget?.step === 'proof'}
        title="Enviar comprovante da quitação"
        description="Anexe o comprovante do Pix com o total. O credor decide se aceita a quitação inteira; só depois de aceita as parcelas entram no acerto."
        photoLabel="Selecionar comprovante"
        requirePhoto
        busy={payoff.busy}
        error={payoff.error}
        onClose={() => setPayoffTarget(null)}
        onConfirm={({ file, note }) => {
          if (!payoffTarget || !file) return;
          payoff.send(payoffTarget.expenseId, { debtorId: payoffTarget.debtorId, proof: file, note });
        }}
      />

      <RefuseReasonDialog
        open={refusingPayoff !== null}
        busy={payoff.busy}
        title="Recusar quitação?"
        description="A quitação inteira deixa de valer e as parcelas continuam devidas. Quem enviou poderá corrigir e reenviar. Se quiser, diga o motivo."
        onCancel={() => setRefusingPayoff(null)}
        onConfirm={reason => {
          if (refusingPayoff) payoff.refuse(refusingPayoff.expenseId, refusingPayoff.debtorId, reason);
          setRefusingPayoff(null);
        }}
      />

      <Dialog open={withdrawingPayoff !== null} onClose={() => setWithdrawingPayoff(null)} fullWidth maxWidth="xs">
        <DialogTitle>Retirar quitação?</DialogTitle>
        <DialogContent>
          <DialogContentText>O comprovante deixa de valer e as parcelas voltam a ser cobradas. Você poderá enviar outra quitação.</DialogContentText>
        </DialogContent>
        <DialogActions>
          <Button onClick={() => setWithdrawingPayoff(null)}>Cancelar</Button>
          <Button
            color="error"
            onClick={() => {
              if (withdrawingPayoff) payoff.withdraw(withdrawingPayoff.expenseId, withdrawingPayoff.debtorId);
              setWithdrawingPayoff(null);
            }}
          >
            Retirar
          </Button>
        </DialogActions>
      </Dialog>

      <RefuseReasonDialog
        open={refusingPrepayment !== null}
        busy={prepayment.busy}
        title="Recusar adiantamento?"
        description="O adiantamento deixa de valer e o acerto continua com o valor cheio. Quem enviou poderá corrigir e reenviar. Se quiser, diga o motivo."
        onCancel={() => setRefusingPrepayment(null)}
        onConfirm={reason => {
          if (refusingPrepayment) prepayment.refuse(refusingPrepayment.expenseId, refusingPrepayment.debtorId, cyclesAgo, reason);
          setRefusingPrepayment(null);
        }}
      />

      <Dialog open={withdrawingPrepayment !== null} onClose={() => setWithdrawingPrepayment(null)} fullWidth maxWidth="xs">
        <DialogTitle>Retirar adiantamento?</DialogTitle>
        <DialogContent>
          <DialogContentText>O comprovante deixa de valer e a parte volta a ser cobrada no acerto. Você poderá enviar outro.</DialogContentText>
        </DialogContent>
        <DialogActions>
          <Button onClick={() => setWithdrawingPrepayment(null)}>Cancelar</Button>
          <Button
            color="error"
            onClick={() => {
              if (withdrawingPrepayment) prepayment.withdraw(withdrawingPrepayment.expenseId, withdrawingPrepayment.debtorId, cyclesAgo);
              setWithdrawingPrepayment(null);
            }}
          >
            Retirar
          </Button>
        </DialogActions>
      </Dialog>

      <Snackbar
        open={prepayment.error !== null && prepayTarget?.step !== 'proof'}
        autoHideDuration={6000}
        onClose={prepayment.clearError}
        anchorOrigin={{ vertical: 'bottom', horizontal: 'center' }}
      >
        <Alert onClose={prepayment.clearError} severity="error" variant="filled">
          {prepayment.error}
        </Alert>
      </Snackbar>

      <PaymentProofDialog
        open={prepayTarget?.step === 'proof'}
        title="Enviar comprovante do adiantamento"
        description="Anexe o comprovante do Pix. O credor decide se aceita; só depois de aceito o valor entra no acerto."
        photoLabel="Selecionar comprovante"
        requirePhoto
        busy={prepayment.busy}
        error={prepayment.error}
        onClose={() => setPrepayTarget(null)}
        onConfirm={({ file, note }) => {
          if (!prepayTarget || !file) return;
          prepayment.send(prepayTarget.expenseId, { debtorId: prepayTarget.debtorId, cyclesAgo, proof: file, note });
        }}
      />

      <PaymentProofDialog
        open={confirmSettlementTarget !== null}
        title="Enviar comprovante do Pix"
        description="Anexe o comprovante do seu pagamento via Pix para confirmar."
        photoLabel="Selecionar comprovante"
        requirePhoto
        busy={confirmingSettlement}
        error={settlementConfirmError}
        onClose={closeConfirmSettlementDialog}
        onConfirm={confirmSettlementPayment}
      />

      <Snackbar
        open={paySuccess}
        autoHideDuration={4000}
        onClose={dismissPaySuccess}
        anchorOrigin={{ vertical: 'bottom', horizontal: 'center' }}
      >
        <Alert onClose={dismissPaySuccess} severity="success" variant="filled">
          Pagamento confirmado.
        </Alert>
      </Snackbar>

      <Snackbar
        open={unpaySuccess}
        autoHideDuration={4000}
        onClose={dismissUnpaySuccess}
        anchorOrigin={{ vertical: 'bottom', horizontal: 'center' }}
      >
        <Alert onClose={dismissUnpaySuccess} severity="success" variant="filled">
          Pagamento desfeito.
        </Alert>
      </Snackbar>

      <Snackbar
        open={editSuccess}
        autoHideDuration={4000}
        onClose={dismissEditSuccess}
        anchorOrigin={{ vertical: 'bottom', horizontal: 'center' }}
      >
        <Alert onClose={dismissEditSuccess} severity="success" variant="filled">
          Comprovante atualizado.
        </Alert>
      </Snackbar>

      <Snackbar
        open={payError !== null}
        autoHideDuration={6000}
        onClose={dismissPayError}
        anchorOrigin={{ vertical: 'bottom', horizontal: 'center' }}
      >
        <Alert onClose={dismissPayError} severity="error" variant="filled">
          {payError}
        </Alert>
      </Snackbar>

      <Snackbar
        open={settlementConfirmSuccess}
        autoHideDuration={4000}
        onClose={() => setSettlementConfirmSuccess(false)}
        anchorOrigin={{ vertical: 'bottom', horizontal: 'center' }}
      >
        <Alert onClose={() => setSettlementConfirmSuccess(false)} severity="success" variant="filled">
          Comprovante enviado.
        </Alert>
      </Snackbar>

      <Snackbar
        open={decisionNotice !== null}
        autoHideDuration={4000}
        onClose={() => setDecisionNotice(null)}
        anchorOrigin={{ vertical: 'bottom', horizontal: 'center' }}
      >
        <Alert onClose={() => setDecisionNotice(null)} severity="success" variant="filled">
          {decisionNotice}
        </Alert>
      </Snackbar>

      <SettlementComplementDialog
        open={complementing !== null}
        debtorName={summary?.balances.find(balance => balance.user_id === complementing?.from_user_id)?.name ?? 'quem deve'}
        busy={complement.busy}
        error={complement.error}
        onCancel={() => setComplementing(null)}
        onSubmit={(proof, justification) => {
          if (complementing) complement.complement(complementing.from_user_id, complementing.to_user_id, cyclesAgo, proof, justification);
        }}
      />

      <Snackbar
        open={decision.error !== null}
        autoHideDuration={6000}
        onClose={decision.clearError}
        anchorOrigin={{ vertical: 'bottom', horizontal: 'center' }}
      >
        <Alert onClose={decision.clearError} severity="error" variant="filled">
          {decision.error}
        </Alert>
      </Snackbar>

      <Snackbar
        open={noPixWarning !== null}
        autoHideDuration={5000}
        onClose={() => setNoPixWarning(null)}
        anchorOrigin={{ vertical: 'bottom', horizontal: 'center' }}
      >
        <Alert onClose={() => setNoPixWarning(null)} severity="info" variant="filled">
          {noPixWarning}
        </Alert>
      </Snackbar>
      {proofViewer}
    </DespesasThemeScope>
  );
};

export default Payments;
