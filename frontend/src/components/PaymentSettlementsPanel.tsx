import React, { useMemo } from 'react';
import { Box, Tab, Tabs } from '@mui/material';
import PayableSettlementList from './PayableSettlementList';
import type { SummaryBalance, SummarySettlement } from '../hooks/useGroupCycle';
import { orderSettlementsForViewer, splitSettlementsByConfirmation } from '../utils/cycleOrdering';
import { filterSettlementsToScope, type PersonalScope } from '../utils/personalScope';
import type { PersonalView } from '../hooks/usePersonalView';

export type SettlementsTab = 'toPay' | 'paid';

type PaymentSettlementsPanelProps = {
  // `null`/`undefined`: snapshot anterior à migration de `settlements` — vira lista vazia.
  settlements: SummarySettlement[] | null | undefined;
  balances: SummaryBalance[];
  currentUserId: number | null;
  canConfirm: boolean;
  cycleSettled: boolean;
  // Controlado: `Payments` guarda a aba, porque a página troca o conteúdo por um
  // spinner a cada busca de ciclo e um estado daqui se perderia.
  tab: SettlementsTab;
  onTabChange: (tab: SettlementsTab) => void;
  onPayWithPix: (settlement: SummarySettlement) => void;
  onSendProof: (settlement: SummarySettlement) => void;
  // Ids de quem o usuário logado paga (feature 20261109-responsavel-do-devedor): vão à lista e à ordenação.
  payForUserIds?: readonly number[];
  // Aceitar, recusar e excluir o comprovante (feature 20261110-quem-paga-se-declara-e-credor-recusa):
  // repassados à lista, que decide quem os vê.
  onAccept?: (settlement: SummarySettlement) => void;
  onRefuse?: (settlement: SummarySettlement, reason?: string) => void;
  onDelete?: (settlement: SummarySettlement) => void;
  onComplement?: (settlement: SummarySettlement) => void;
  decisionBusy?: boolean;
  // Minha visão (feature 20261222-visao-pagamentos-personalizada): com `scope` e `view = 'mine'`, só os
  // acertos em que o devedor está no meu conjunto ou o credor é o usuário. Sem `scope` (ou na Visão do
  // grupo) o painel é o de sempre.
  scope?: PersonalScope | null;
  view?: PersonalView;
};

const NO_ONE: readonly number[] = [];

const TAB_ID = (tab: SettlementsTab) => `settlements-tab-${tab}`;
const PANEL_ID = 'settlements-tabpanel';

const EMPTY_MESSAGE: Record<SettlementsTab, string> = {
  toPay: 'Nenhum valor a pagar neste ciclo.',
  paid: 'Nenhum valor pago neste ciclo ainda.'
};
const NO_SETTLEMENTS_MESSAGE = 'Ninguém deve nada a ninguém neste ciclo.';
const NO_PERSONAL_SETTLEMENTS_MESSAGE = 'Nenhum acerto seu neste ciclo.';

/**
 * Acertos do ciclo em duas abas, "Valores a pagar" e "Valores pagos", repartidas só
 * por `confirmedAt` (nunca por `Quota.paid` da despesa nem pela URL do comprovante).
 * Cada aba mostra as saídas do usuário logado primeiro e, depois, os demais devedores
 * pelo total da própria aba. Só repartição e ordem: valores, Pix e envio de
 * comprovante são os de `PayableSettlementList`.
 * docs/feature/concluidas/202610/20261026-organizacao-despesas-pagamentos/plan.md §8.
 */
const PaymentSettlementsPanel: React.FC<PaymentSettlementsPanelProps> = ({
  settlements,
  balances,
  currentUserId,
  canConfirm,
  cycleSettled,
  tab,
  onTabChange,
  onPayWithPix,
  onSendProof,
  payForUserIds = NO_ONE,
  onAccept,
  onRefuse,
  onDelete,
  onComplement,
  decisionBusy,
  scope = null,
  view = 'group'
}) => {
  const isMine = view === 'mine' && scope !== null && currentUserId !== null;

  // O recorte vem antes da repartição por `confirmedAt`: as contagens das abas e as listas saem do
  // mesmo conjunto (R4). Só tira linhas da tela; valores e ações são os de sempre.
  const shown = useMemo(
    () => (isMine ? filterSettlementsToScope(settlements ?? [], scope, currentUserId) : settlements),
    [currentUserId, isMine, scope, settlements]
  );
  const { toPay, paid } = useMemo(() => splitSettlementsByConfirmation(shown), [shown]);

  const visible = useMemo(() => {
    const nameById = new Map(balances.map(balance => [balance.user_id, balance.name]));
    const nameFor = (userId: number): string => nameById.get(userId) ?? 'Desconhecido';
    return orderSettlementsForViewer(tab === 'toPay' ? toPay : paid, currentUserId, nameFor, payForUserIds);
  }, [balances, currentUserId, paid, payForUserIds, tab, toPay]);

  const hasAny = toPay.length + paid.length > 0;
  const hadAnyInGroup = (settlements ?? []).length > 0;

  return (
    <Box>
      <Tabs
        value={tab}
        onChange={(_, value: SettlementsTab) => onTabChange(value)}
        variant="fullWidth"
        selectionFollowsFocus
        aria-label="Acertos entre membros"
        sx={{ mb: 2 }}
      >
        <Tab
          value="toPay"
          id={TAB_ID('toPay')}
          aria-controls={PANEL_ID}
          label={`Valores a pagar (${toPay.length})`}
        />
        <Tab value="paid" id={TAB_ID('paid')} aria-controls={PANEL_ID} label={`Valores pagos (${paid.length})`} />
      </Tabs>

      <Box role="tabpanel" id={PANEL_ID} aria-labelledby={TAB_ID(tab)}>
        <PayableSettlementList
          settlements={visible}
          balances={balances}
          currentUserId={currentUserId}
          canConfirm={canConfirm}
          cycleSettled={cycleSettled}
          onPayWithPix={onPayWithPix}
          onSendProof={onSendProof}
          payForUserIds={payForUserIds}
          onAccept={onAccept}
          onRefuse={onRefuse}
          onDelete={onDelete}
          onComplement={onComplement}
          decisionBusy={decisionBusy}
          rowLayout="route"
          emptyMessage={
            hasAny
              ? EMPTY_MESSAGE[tab]
              : isMine && hadAnyInGroup
                ? NO_PERSONAL_SETTLEMENTS_MESSAGE
                : NO_SETTLEMENTS_MESSAGE
          }
        />
      </Box>
    </Box>
  );
};

export default PaymentSettlementsPanel;
