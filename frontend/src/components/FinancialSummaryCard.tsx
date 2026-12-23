import React, { useId, useMemo, useState } from 'react';
import { Box, ButtonBase, Card, CardContent, Chip, IconButton, Tab, Tabs, Typography } from '@mui/material';
import ExpandMoreIcon from '@mui/icons-material/ExpandMore';
import UpdateIcon from '@mui/icons-material/Update';
import PaidOutlinedIcon from '@mui/icons-material/PaidOutlined';
import BalanceCards from './BalanceCards';
import PayableBreakdown from './PayableBreakdown';
import PersonalViewToggle from './PersonalViewToggle';
import SettlementList from './SettlementList';
import type { CycleStatus, SummaryBalance, SummarySettlement, SummaryTotals } from '../hooks/useGroupCycle';
import type { PersonalView } from '../hooks/usePersonalView';
import { sortBalancesForViewer } from '../utils/cycleOrdering';
import { formatMoney } from '../utils/money';
import { paidCentsInScope } from '../utils/myShare';
import {
  filterBalancesToScope,
  filterSettlementsToScope,
  pendingTotalCents,
  type PersonalScope
} from '../utils/personalScope';

type FinancialSummaryCardProps = {
  totals: SummaryTotals;
  balances: SummaryBalance[];
  settlements: SummarySettlement[];
  cycleStatus: CycleStatus;
  currentUserId: number | null;
  // `null` = o vínculo "quem paga por quem" não carregou: vale a Visão do grupo.
  scope: PersonalScope | null;
  view: PersonalView;
  onViewChange: (view: PersonalView) => void;
  isViewAvailable: boolean;
  collapsed: boolean;
  onToggleCollapsed: () => void;
  onShowMyPayable: () => void;
};

type PanelTab = 'balance' | 'settlement';

type CellProps = {
  label: string;
  value?: string;
  color?: string;
  note?: string;
  // Com `onToggle` a célula vira um botão que abre o painel `panelId`.
  onToggle?: () => void;
  open?: boolean;
  panelId?: string;
};

const Cell: React.FC<CellProps> = ({ label, value, color, note, onToggle, open = false, panelId }) => {
  const content = (
    <>
      <Box minWidth={0}>
        <Typography variant="body2" color="text.secondary" component="span" display="block">
          {label}
        </Typography>
        {value !== undefined && (
          <Typography
            component="span"
            display="block"
            fontWeight={700}
            whiteSpace="nowrap"
            color={color}
            sx={{ fontSize: { xs: '1rem', sm: '1.15rem' } }}
          >
            {value}
          </Typography>
        )}
        {note && (
          <Typography variant="caption" color="text.secondary" component="span" display="block">
            {note}
          </Typography>
        )}
      </Box>
      {onToggle && <ExpandMoreIcon fontSize="small" sx={{ transform: open ? 'rotate(180deg)' : 'none' }} />}
    </>
  );
  // O fio de 1 px do `gap` sobre o fundo `divider` separa as células em 2 ou 4 colunas.
  const sx = {
    display: 'flex',
    justifyContent: 'space-between',
    alignItems: 'center',
    gap: 0.5,
    px: 1.5,
    py: 1,
    minWidth: 0,
    textAlign: 'left',
    bgcolor: 'background.paper'
  } as const;

  return onToggle ? (
    <ButtonBase data-cell onClick={onToggle} aria-expanded={open} aria-controls={open ? panelId : undefined} sx={sx}>
      {content}
    </ButtonBase>
  ) : (
    <Box data-cell sx={sx}>
      {content}
    </Box>
  );
};

/** `+ R$ 1,00` (a receber), `− R$ 1,00` (a pagar) ou `R$ 0,00`. */
const balanceText = (balance: number): string =>
  `${balance > 0 ? '+ ' : balance < 0 ? '− ' : ''}${formatMoney(Math.abs(balance))}`;

const balanceColor = (balance: number): string =>
  balance > 0 ? 'success.main' : balance < 0 ? 'error.main' : 'text.secondary';

/**
 * "Resumo financeiro" da Despesas: seletor de visão, faixa com os quatro valores, composição do a pagar
 * e saldos, tudo num card recolhível. Os valores vêm do `summary` (nunca da lista filtrada).
 * docs/feature/concluidas/202612/20261223-despesas-resumo-e-minha-parte/plan.md §4.
 */
const FinancialSummaryCard: React.FC<FinancialSummaryCardProps> = ({
  totals,
  balances,
  settlements,
  cycleStatus,
  currentUserId,
  scope,
  view,
  onViewChange,
  isViewAvailable,
  collapsed,
  onToggleCollapsed,
  onShowMyPayable
}) => {
  const titleId = useId();
  const payableId = useId();
  const balanceId = useId();
  const [payableOpen, setPayableOpen] = useState(false);
  const [balanceOpen, setBalanceOpen] = useState(false);
  const [tab, setTab] = useState<PanelTab>('balance');

  const isMine = scope !== null && currentUserId !== null && view === 'mine';

  const shownBalances = useMemo(
    () => sortBalancesForViewer(isMine ? filterBalancesToScope(balances, scope!) : balances, currentUserId),
    [balances, currentUserId, isMine, scope]
  );
  const shownSettlements = useMemo(
    () => (isMine ? filterSettlementsToScope(settlements, scope!, currentUserId!) : settlements),
    [settlements, currentUserId, isMine, scope]
  );

  const paid = isMine ? paidCentsInScope(settlements, scope!) / 100 : totals.paid;
  const payable = isMine ? pendingTotalCents(settlements, scope!, currentUserId!) / 100 : totals.pending;
  const own = balances.find(balance => balance.user_id === currentUserId)?.balance;

  const balanceTitle = isMine ? 'Meu saldo' : 'Saldos';
  const balanceSuffix =
    own === undefined || own === 0 ? '' : `${isMine ? '' : ' o seu,'} ${own > 0 ? 'a receber' : 'a pagar'}`;
  const balanceLabel = balanceSuffix ? `${balanceTitle} ·${balanceSuffix}` : balanceTitle;
  const payableLabel = isMine ? 'Meu a pagar' : 'A pagar pelo grupo';

  const changeView = (next: PersonalView) => {
    setPayableOpen(false);
    onViewChange(next);
  };
  const toggleCollapsed = () => {
    setPayableOpen(false);
    setBalanceOpen(false);
    onToggleCollapsed();
  };

  // 'open'/'future' são calculados ao vivo e mudam até o ciclo fechar; 'closed*' é definitivo.
  const isVolatile = cycleStatus === 'open' || cycleStatus === 'future';
  const canDetail = isMine && payable > 0;

  return (
    <Card variant="outlined" component="section" aria-labelledby={titleId} sx={{ mb: 3 }}>
      <CardContent sx={{ py: 1.5, '&:last-child': { pb: 1.5 } }}>
        <Box display="flex" alignItems="center" flexWrap="wrap" columnGap={2} rowGap={1}>
          <Typography id={titleId} variant="subtitle1" component="h2" fontWeight={700}>
            Resumo financeiro
          </Typography>
          <Box sx={{ order: { xs: 3, sm: 0 }, width: { xs: '100%', sm: 'auto' } }}>
            <PersonalViewToggle compact view={view} onChange={changeView} isAvailable={isViewAvailable} />
          </Box>
          {collapsed && (
            <Typography
              data-testid="resumo-recolhido"
              variant="body2"
              color="text.secondary"
              sx={{ order: { xs: 4, sm: 0 }, width: { xs: '100%', sm: 'auto' } }}
            >
              {isMine ? 'A pagar' : 'A pagar pelo grupo'} <b>{formatMoney(payable)}</b>
              {own !== undefined && (
                <>
                  {' · Saldo '}
                  <b>{balanceText(own)}</b>
                </>
              )}
            </Typography>
          )}
          <Box ml="auto" display="flex" alignItems="center" gap={0.5}>
            <Chip
              size="small"
              variant="outlined"
              color={isVolatile ? 'info' : 'success'}
              icon={isVolatile ? <UpdateIcon fontSize="small" /> : <PaidOutlinedIcon fontSize="small" />}
              label={isVolatile ? 'Prévia' : 'Definitivo'}
            />
            <IconButton
              size="small"
              onClick={toggleCollapsed}
              aria-expanded={!collapsed}
              aria-label={collapsed ? 'Mostrar resumo' : 'Recolher resumo'}
            >
              <ExpandMoreIcon fontSize="small" sx={{ transform: collapsed ? 'none' : 'rotate(180deg)' }} />
            </IconButton>
          </Box>
        </Box>

        {!collapsed && (
          <>
            <Box
              mt={1}
              display="grid"
              gap="1px"
              bgcolor="divider"
              border={1}
              borderColor="divider"
              borderRadius={1}
              overflow="hidden"
              sx={{ gridTemplateColumns: { xs: 'repeat(2, minmax(0, 1fr))', sm: 'repeat(4, minmax(0, 1fr))' } }}
            >
              <Cell label="Total do grupo" value={formatMoney(totals.total)} />
              <Cell
                label={isMine ? 'Meu pago' : 'Pago pelo grupo'}
                value={formatMoney(paid)}
                color="success.main"
              />
              <Cell
                label={payableLabel}
                value={formatMoney(payable)}
                color="warning.main"
                note={isMine && payable === 0 ? 'Você não tem valores a pagar neste ciclo.' : undefined}
                onToggle={canDetail ? () => setPayableOpen(value => !value) : undefined}
                open={payableOpen}
                panelId={payableId}
              />
              <Cell
                label={balanceLabel}
                value={own === undefined ? undefined : balanceText(own)}
                color={own === undefined ? undefined : balanceColor(own)}
                onToggle={() => setBalanceOpen(value => !value)}
                open={balanceOpen}
                panelId={balanceId}
              />
            </Box>

            {canDetail && payableOpen && (
              <Box id={payableId} mt={1.5}>
                <PayableBreakdown
                  settlements={settlements}
                  balances={balances}
                  scope={scope!}
                  viewerId={currentUserId!}
                  onShowExpenses={onShowMyPayable}
                />
              </Box>
            )}

            {balanceOpen && (
              <Box id={balanceId} mt={1.5}>
                <Tabs value={tab} onChange={(_, value: PanelTab) => setTab(value)} sx={{ mb: 2 }}>
                  <Tab label="Saldo" value="balance" />
                  <Tab label="À pagar" value="settlement" />
                </Tabs>
                {tab === 'balance' ? (
                  <BalanceCards balances={shownBalances} />
                ) : shownSettlements.length > 0 ? (
                  <SettlementList settlements={shownSettlements} balances={balances} />
                ) : (
                  <Typography color="text.secondary">
                    {isMine && settlements.length > 0
                      ? 'Nenhuma pendência sua neste ciclo.'
                      : 'Nenhuma pendência entre os membros neste ciclo.'}
                  </Typography>
                )}
              </Box>
            )}
          </>
        )}
      </CardContent>
    </Card>
  );
};

export default FinancialSummaryCard;
