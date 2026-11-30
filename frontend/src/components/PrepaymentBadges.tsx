import React from 'react';
import { Box, Button, Chip, Typography } from '@mui/material';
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
  /** O credor da despesa: o único que aceita ou recusa. */
  creditorId?: number;
  /** Uma ação em andamento: desabilita os botões. */
  busy?: boolean;
  onAccept?: (prepayment: ExpensePrepayment) => void;
  /** Abre o diálogo do motivo; quem chama manda a recusa. */
  onRefuse?: (prepayment: ExpensePrepayment) => void;
  onWithdraw?: (prepayment: ExpensePrepayment) => void;
  /** `useProofViewer().proofLinkProps`: o comprovante abre no diálogo, não noutra aba. */
  proofLinkProps?: (url: string) => React.AnchorHTMLAttributes<HTMLAnchorElement>;
}

/**
 * O estado de cada adiantamento da despesa, um selo por devedor (pendente, aceito, recusado, retirado ou
 * expirado), **à parte** do "Paga" do credor: o adiantamento nunca troca o significado dele (plan §7). O motivo
 * da recusa, a nota e o comprovante só aparecem quando o servidor os mandou (as partes).
 *
 * Ações (feature 20261129-adiantamento-de-parcela, plan §7): o credor aceita ou recusa o **pendente**; quem
 * enviou e o devedor retiram o **pendente** ou o **recusado**; o aceito é definitivo e o expirado já está fora
 * do cálculo, então nenhum dos dois oferece ação. É só a apresentação da regra: o servidor decide de verdade.
 */
const PrepaymentBadges: React.FC<PrepaymentBadgesProps> = ({
  prepayments,
  currentUserId,
  creditorId,
  busy = false,
  onAccept,
  onRefuse,
  onWithdraw,
  proofLinkProps
}) => {
  if (prepayments.length === 0) return null;

  return (
    <Box mt={1} display="flex" flexDirection="column" gap={0.5}>
      {prepayments.map(prepayment => {
        const who = prepayment.userId === currentUserId ? 'Sua parte' : `Parte de ${prepayment.userName ?? 'participante'}`;
        const isCreditor = currentUserId !== null && currentUserId === creditorId;
        const isSenderOrDebtor =
          currentUserId !== null && (prepayment.sentBy?.id === currentUserId || prepayment.userId === currentUserId);
        const canDecide = isCreditor && prepayment.status === 'pending';
        const canWithdraw = isSenderOrDebtor && (prepayment.status === 'pending' || prepayment.status === 'refused');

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
            {prepayment.sentBy && prepayment.sentBy.id !== prepayment.userId && (
              <Typography variant="body2" color="text.secondary">
                Enviado por {prepayment.sentBy.name}
              </Typography>
            )}
            {prepayment.proofUrl && proofLinkProps && (
              <Typography variant="body2">
                <a {...proofLinkProps(prepayment.proofUrl)}>Ver comprovante do adiantamento</a>
              </Typography>
            )}
            {prepayment.note && (
              <Typography variant="body2" color="text.secondary" sx={{ overflowWrap: 'anywhere' }}>
                Descrição: {prepayment.note}
              </Typography>
            )}
            {prepayment.status === 'refused' && prepayment.refusalReason && (
              <Typography variant="body2" color="text.secondary" sx={{ overflowWrap: 'anywhere' }}>
                Motivo: {prepayment.refusalReason}
              </Typography>
            )}
            {(canDecide || canWithdraw) && (
              <Box display="flex" flexWrap="wrap" gap={1} mt={0.5}>
                {canDecide && onAccept && (
                  <Button size="small" variant="contained" disabled={busy} onClick={() => onAccept(prepayment)}>
                    Aceitar adiantamento
                  </Button>
                )}
                {canDecide && onRefuse && (
                  <Button size="small" variant="outlined" color="error" disabled={busy} onClick={() => onRefuse(prepayment)}>
                    Recusar adiantamento
                  </Button>
                )}
                {canWithdraw && onWithdraw && (
                  <Button size="small" variant="outlined" disabled={busy} onClick={() => onWithdraw(prepayment)}>
                    Retirar adiantamento
                  </Button>
                )}
              </Box>
            )}
          </Box>
        );
      })}
    </Box>
  );
};

export default PrepaymentBadges;
