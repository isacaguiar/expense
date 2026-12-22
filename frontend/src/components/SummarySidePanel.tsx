import React, { useMemo, useState } from 'react';
import { Box, Card, CardContent, Chip, Tabs, Tab, Typography } from '@mui/material';
import UpdateIcon from '@mui/icons-material/Update';
import PaidOutlinedIcon from '@mui/icons-material/PaidOutlined';
import BalanceCards from './BalanceCards';
import SettlementList from './SettlementList';
import type { CycleStatus, SummaryBalance, SummarySettlement } from '../hooks/useGroupCycle';
import { sortBalancesForViewer } from '../utils/cycleOrdering';
import { filterBalancesToScope, filterSettlementsToScope, type PersonalScope } from '../utils/personalScope';
import { usePersonalView } from '../hooks/usePersonalView';
import PersonalViewToggle from './PersonalViewToggle';
import MyPayableCard from './MyPayableCard';

type SummarySidePanelProps = {
  balances: SummaryBalance[];
  settlements: SummarySettlement[];
  cycleStatus: CycleStatus;
  // Usuário logado: aparece primeiro na aba Saldo. Opcional — sem ele (ainda não
  // carregou, ou quem monta o painel não o conhece) vale só a ordem dos demais.
  currentUserId?: number | null;
  // Minha visão (feature 20261222-visao-financeira-personalizada). `undefined` = quem monta o painel
  // não usa a visão pessoal (ex.: Relatório de Fechamento): sem seletor, tudo como antes. `null` =
  // vínculo ainda não carregou: seletor desabilitado e Visão do grupo. Com `scope`, a Minha visão
  // (padrão) mostra só os saldos e acertos do usuário e de quem ele paga; os valores seguem como o
  // backend calculou, só o que aparece é recortado.
  scope?: PersonalScope | null;
  groupId?: string;
  // Atalho do "Meu total a pagar" (D7): quem monta a tela decide o que fazer com a lista.
  onShowMyPayable?: () => void;
};

type PanelTab = 'balance' | 'settlement';

/**
 * Painel lateral da tela de Despesas do grupo (`ExpenseManager`): concentra
 * "Saldos por pessoa" e "Quem paga a quem" em duas abas de um único card,
 * no lugar dos dois blocos empilhados que existiam antes desta feature
 * (`docs/feature/concluidas/202608/20260822-reestruturacao-resumo/`).
 */
const SummarySidePanel: React.FC<SummarySidePanelProps> = ({
  balances,
  settlements,
  cycleStatus,
  currentUserId,
  scope,
  groupId,
  onShowMyPayable,
}) => {
  const [tab, setTab] = useState<PanelTab>('balance');
  const personal = usePersonalView(groupId, scope ?? null);
  const isMine = scope != null && currentUserId != null && personal.view === 'mine';

  // O usuário logado primeiro, os demais por saldo decrescente — só apresentação,
  // `balances` continua como o backend calculou
  // (docs/feature/concluidas/202610/20261026-organizacao-despesas-pagamentos/plan.md §6).
  const orderedBalances = useMemo(
    () => sortBalancesForViewer(isMine ? filterBalancesToScope(balances, scope!) : balances, currentUserId),
    [balances, currentUserId, isMine, scope]
  );

  // Acertos já compensados pelo backend; a Minha visão só tira da tela os que não dizem respeito ao usuário.
  const shownSettlements = useMemo(
    () => (isMine ? filterSettlementsToScope(settlements, scope!, currentUserId!) : settlements),
    [settlements, currentUserId, isMine, scope]
  );

  // 'open'/'future': o resumo do grupo expõe status calculado ao vivo a cada
  // request (ExpenseController::computeCycleSummary), muda até o ciclo
  // fechar — 'closed'/'closed_manually' já são snapshot imutável.
  const isVolatile = cycleStatus === 'open' || cycleStatus === 'future';

  return (
    <Card variant="outlined">
      <CardContent>
        <Box display="flex" justifyContent="flex-end" mb={1}>
          {isVolatile ? (
            <Chip
              size="small"
              variant="outlined"
              color="info"
              icon={<UpdateIcon fontSize="small" />}
              label="Prévia"
            />
          ) : (
            <Chip
              size="small"
              variant="outlined"
              color="success"
              icon={<PaidOutlinedIcon fontSize="small" />}
              label="Definitivo"
            />
          )}
        </Box>

        {scope !== undefined && (
          <PersonalViewToggle view={personal.view} onChange={personal.setView} isAvailable={personal.isAvailable} />
        )}

        {isMine && (
          <MyPayableCard settlements={settlements} balances={balances} scope={scope!}
            viewerId={currentUserId!}
            onShowExpenses={onShowMyPayable}
          />
        )}

        <Tabs value={tab} onChange={(_, value: PanelTab) => setTab(value)} sx={{ mb: 2 }}>
          <Tab label="Saldo" value="balance" />
          <Tab label="À pagar" value="settlement" />
        </Tabs>

        {tab === 'balance' ? (
          <BalanceCards balances={orderedBalances} />
        ) : shownSettlements.length > 0 ? (
          <SettlementList settlements={shownSettlements} balances={balances} />
        ) : (
          <Typography color="text.secondary">
            {isMine && settlements.length > 0
              ? 'Nenhuma pendência sua neste ciclo.'
              : 'Nenhuma pendência entre os membros neste ciclo.'}
          </Typography>
        )}
      </CardContent>
    </Card>
  );
};

export default SummarySidePanel;
