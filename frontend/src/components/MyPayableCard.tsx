import React, { useId, useMemo, useState } from 'react';
import { Box, Button, Card, CardContent, Collapse, Stack, Typography } from '@mui/material';
import ExpandMoreIcon from '@mui/icons-material/ExpandMore';
import UserAvatar from './UserAvatar';
import type { SummaryBalance, SummarySettlement } from '../hooks/useGroupCycle';
import { formatMoney } from '../utils/money';
import { pendingByPerson, type PersonalScope } from '../utils/personalScope';

type MyPayableCardProps = {
  settlements: SummarySettlement[];
  // Nomes e avatares vêm dos saldos do ciclo (todos, não só os do conjunto).
  balances: SummaryBalance[];
  scope: PersonalScope;
  viewerId: number;
  // Atalho opcional (D7): aplica na lista de despesas os filtros do meu conjunto e dos pendentes.
  onShowExpenses?: () => void;
};

/**
 * "Meu total a pagar" da Minha visão: a soma, em centavos, dos acertos ainda pendentes cujo devedor é
 * o usuário ou alguém por quem ele paga, com o detalhe por pessoa num `Collapse`. O valor e as linhas
 * saem da mesma função (`pendingByPerson`), então a soma das linhas é o total. Não calcula nada
 * novo: soma o que o backend já compensou
 * (docs/feature/concluidas/202612/20261222-visao-financeira-personalizada/plan.md §4).
 */
const MyPayableCard: React.FC<MyPayableCardProps> = ({
  settlements,
  balances,
  scope,
  viewerId,
  onShowExpenses,
}) => {
  const [open, setOpen] = useState(false);
  const detailId = useId();

  const people = useMemo(() => new Map(balances.map(balance => [balance.user_id, balance])), [balances]);
  const names = useMemo(
    () => Object.fromEntries(balances.map(balance => [balance.user_id, balance.name])) as Record<number, string>,
    [balances]
  );
  const rows = useMemo(
    () => pendingByPerson(settlements, scope, viewerId, names),
    [settlements, scope, viewerId, names]
  );
  const totalCents = rows.reduce((sum, row) => sum + row.cents, 0);

  return (
    <Card variant="outlined" sx={{ mb: 2 }}>
      <CardContent sx={{ '&:last-child': { pb: 2 } }}>
        <Typography variant="body2" color="text.secondary">
          Meu total a pagar
        </Typography>

        {totalCents === 0 ? (
          <Typography variant="body1" sx={{ mt: 0.5 }}>
            Você não tem valores a pagar neste ciclo.
          </Typography>
        ) : (
          <>
            <Typography variant="h5" color="warning.main">
              {formatMoney(totalCents / 100)}
            </Typography>
            {scope.payingForIds.length > 0 && (
              <Typography variant="caption" color="text.secondary" display="block">
                Inclui quem paga por você
              </Typography>
            )}
            {onShowExpenses && (
              <Button size="small" sx={{ mt: 1, mr: 2, px: 0 }} onClick={onShowExpenses}>
                Ver na lista
              </Button>
            )}
            <Button
              size="small"
              sx={{ mt: 1, px: 0 }}
              aria-expanded={open}
              aria-controls={detailId}
              endIcon={<ExpandMoreIcon sx={{ transform: open ? 'rotate(180deg)' : 'none' }} />}
              onClick={() => setOpen(value => !value)}
            >
              {open ? 'Ocultar detalhe' : 'Detalhar'}
            </Button>
            <Collapse in={open} id={detailId} unmountOnExit>
              <Stack spacing={1} mt={1}>
                {rows.map(row => {
                  const person = people.get(row.userId);
                  return (
                    <Box key={row.userId} display="flex" alignItems="center" gap={1.5}>
                      <UserAvatar name={person?.name ?? ''} avatarUrl={person?.avatarUrl} />
                      <Box flexGrow={1} minWidth={0}>
                        <Typography variant="body2" noWrap>
                          {person?.name ?? 'Membro'}
                        </Typography>
                        <Typography variant="caption" color="text.secondary">
                          {row.userId === viewerId ? 'Você' : 'Paga por você'}
                        </Typography>
                      </Box>
                      <Typography variant="body2">{formatMoney(row.cents / 100)}</Typography>
                    </Box>
                  );
                })}
              </Stack>
            </Collapse>
          </>
        )}
      </CardContent>
    </Card>
  );
};

export default MyPayableCard;
