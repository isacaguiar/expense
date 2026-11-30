import React from 'react';
import { Box, Chip, Typography } from '@mui/material';
import type { ExpensePrepayment, PrepaymentStatus } from '../types/prepayment';
import { PREPAYMENT_STATUS_LABEL } from '../utils/prepayment';

const STATUS_COLOR: Record<PrepaymentStatus, 'warning' | 'success' | 'error' | 'default'> = {
  pending: 'warning',
  accepted: 'success',
  refused: 'error',
  withdrawn: 'default',
  expired: 'default'
};

const formatMoney = (value: number): string =>
  value.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

interface PrepaymentBadgesProps {
  prepayments: ExpensePrepayment[];
  currentUserId: number | null;
}

/**
 * O estado de cada adiantamento da despesa, um selo por devedor (pendente, aceito, recusado, retirado ou
 * expirado), **à parte** do "Paga" do credor: o adiantamento nunca troca o significado dele (plan §7). O motivo
 * da recusa só aparece quando o servidor o mandou (as partes). Só exibe o que a API calculou.
 */
const PrepaymentBadges: React.FC<PrepaymentBadgesProps> = ({ prepayments, currentUserId }) => {
  if (prepayments.length === 0) return null;

  return (
    <Box mt={1} display="flex" flexDirection="column" gap={0.5}>
      {prepayments.map(prepayment => {
        const who = prepayment.userId === currentUserId ? 'Sua parte' : `Parte de ${prepayment.userName ?? 'participante'}`;

        return (
          <Box key={prepayment.userId} data-testid="prepayment-badge">
            <Box display="flex" alignItems="center" flexWrap="wrap" gap={1}>
              <Typography variant="body2" color="text.secondary">
                Adiantamento · {who}: R$ {formatMoney(prepayment.amount)}
              </Typography>
              <Chip
                label={PREPAYMENT_STATUS_LABEL[prepayment.status]}
                color={STATUS_COLOR[prepayment.status]}
                size="small"
                variant={prepayment.status === 'withdrawn' || prepayment.status === 'expired' ? 'outlined' : 'filled'}
              />
            </Box>
            {prepayment.status === 'refused' && prepayment.refusalReason && (
              <Typography variant="body2" color="text.secondary" sx={{ overflowWrap: 'anywhere' }}>
                Motivo: {prepayment.refusalReason}
              </Typography>
            )}
          </Box>
        );
      })}
    </Box>
  );
};

export default PrepaymentBadges;
