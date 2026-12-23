import React, { useMemo } from 'react';
import { Box, Button, List, ListItem, Typography } from '@mui/material';
import type { SummaryBalance, SummarySettlement } from '../hooks/useGroupCycle';
import { formatMoney } from '../utils/money';
import { pendingByPerson, type PersonalScope } from '../utils/personalScope';

type PayableBreakdownProps = {
  settlements: SummarySettlement[];
  // Os nomes vêm dos saldos do ciclo (todos, não só os do conjunto).
  balances: SummaryBalance[];
  scope: PersonalScope;
  viewerId: number;
  onShowExpenses: () => void;
};

// Tons da barra, o usuário primeiro; repetem em ciclo se houver mais gente que cores.
const SEGMENT_COLORS = ['primary.main', 'primary.dark', 'success.light', 'info.main', 'secondary.main'];

/**
 * Composição do "Meu a pagar": uma barra proporcional e uma linha por pessoa do conjunto. Valor e
 * linhas saem de `pendingByPerson`, então a soma das linhas é o total.
 * docs/feature/concluidas/202612/20261223-despesas-resumo-e-minha-parte/plan.md §3.
 */
const PayableBreakdown: React.FC<PayableBreakdownProps> = ({
  settlements,
  balances,
  scope,
  viewerId,
  onShowExpenses
}) => {
  const names = useMemo(
    () => Object.fromEntries(balances.map(balance => [balance.user_id, balance.name])) as Record<number, string>,
    [balances]
  );
  const rows = useMemo(
    () => pendingByPerson(settlements, scope, viewerId, names),
    [settlements, scope, viewerId, names]
  );
  const totalCents = rows.reduce((sum, row) => sum + row.cents, 0);
  const colorOf = (index: number): string => SEGMENT_COLORS[index % SEGMENT_COLORS.length];

  return (
    <Box>
      <Typography variant="caption" color="text.secondary" display="block">
        {scope.payingForIds.length > 0 ? 'Acertos pendentes · inclui quem você paga' : 'Acertos pendentes'}
      </Typography>
      <Typography variant="caption" color="text.secondary" display="block">
        "Meu pago" soma os acertos já confirmados.
      </Typography>

      <Box aria-hidden="true" display="flex" height={8} borderRadius={4} overflow="hidden" my={1}>
        {rows.map((row, index) =>
          row.cents > 0 ? (
            <Box component="span" key={row.userId} flexBasis={0} flexGrow={row.cents} bgcolor={colorOf(index)} />
          ) : null
        )}
      </Box>

      <List disablePadding>
        {rows.map((row, index) => (
          <ListItem key={row.userId} disableGutters sx={{ py: 0.5, gap: 1 }}>
            <Box component="span" width={8} height={8} borderRadius="50%" flexShrink={0} bgcolor={colorOf(index)} />
            <Box flexGrow={1} minWidth={0}>
              <Typography variant="body2" component="span" fontWeight={600}>
                {names[row.userId] ?? 'Membro'}
              </Typography>{' '}
              <Typography variant="caption" color="text.secondary">
                {row.userId === viewerId ? 'Você' : 'Você paga por essa pessoa'}
              </Typography>
            </Box>
            <Typography variant="body2" whiteSpace="nowrap">
              {formatMoney(row.cents / 100)}
            </Typography>
          </ListItem>
        ))}
      </List>

      <Box display="flex" justifyContent="space-between" borderTop={1} borderColor="divider" pt={0.5}>
        <Typography variant="body2" fontWeight={600}>
          Total
        </Typography>
        <Typography variant="body2" fontWeight={600}>
          {formatMoney(totalCents / 100)}
        </Typography>
      </Box>

      <Button size="small" sx={{ mt: 1, px: 0 }} onClick={onShowExpenses}>
        Ver na lista
      </Button>
    </Box>
  );
};

export default PayableBreakdown;
