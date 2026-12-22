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

/** O estado do bloco da quitação a partir das linhas: o que ainda espera decisão vence, depois o aceito. */
export function payoffStatus(rows: ExpensePrepayment[]): PrepaymentStatus {
  const has = (status: PrepaymentStatus) => rows.some(row => row.status === status);

  if (has('pending')) return 'pending';
  if (has('accepted')) return 'accepted';
  if (has('refused')) return 'refused';

  return rows.every(row => row.status === 'withdrawn') ? 'withdrawn' : 'expired';
}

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
  /**
   * Quitação (lote de parcelas, feature 20261222-quitacao-antecipada-despesa-parcelada, plan §6): as linhas com o
   * mesmo `batchId` viram **um bloco** com um só conjunto de ações, que decide o lote inteiro; recebem o devedor.
   * As linhas de lote nunca mostram os botões de linha acima (A1).
   */
  onAcceptPayoff?: (debtorId: number) => void;
  onRefusePayoff?: (debtorId: number) => void;
  onWithdrawPayoff?: (debtorId: number) => void;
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
  onAcceptPayoff,
  onRefusePayoff,
  onWithdrawPayoff,
  proofLinkProps
}) => {
  if (prepayments.length === 0) return null;

  const singles = prepayments.filter(row => !row.batchId);
  const batches = new Map<string, ExpensePrepayment[]>();
  prepayments.filter(row => row.batchId).forEach(row => batches.set(row.batchId as string, [...(batches.get(row.batchId as string) ?? []), row]));

  // O servidor decide só o lote mais recente do devedor: as ações vão num bloco por devedor (o que espera
  // decisão, senão o último da lista); o resto é histórico.
  const actionable = new Map<number, string>();
  batches.forEach((rows, batchId) => {
    const debtorId = rows[0].userId;
    const current = actionable.get(debtorId);
    if (current === undefined || payoffStatus(batches.get(current) ?? []) !== 'pending') actionable.set(debtorId, batchId);
  });
  const isCreditor = currentUserId !== null && currentUserId === creditorId;

  return (
    <Box mt={1} display="flex" flexDirection="column" gap={0.5}>
      {[...batches.entries()].map(([batchId, rows]) => {
        const first = rows[0];
        const status = payoffStatus(rows);
        const total = rows.reduce((sum, row) => sum + row.amount, 0);
        const who = first.userId === currentUserId ? 'Sua parte' : `Parte de ${first.userName ?? 'participante'}`;
        const isSenderOrDebtor = currentUserId !== null && (first.sentBy?.id === currentUserId || first.userId === currentUserId);
        const mine = actionable.get(first.userId) === batchId;
        const canDecide = mine && isCreditor && status === 'pending';
        const canWithdraw = mine && isSenderOrDebtor && (status === 'pending' || status === 'refused');
        const label = status === 'accepted' ? 'Quitada' : PREPAYMENT_STATUS_LABEL[status];

        return (
          <Box key={batchId} data-testid="payoff-block">
            <Box display="flex" alignItems="center" flexWrap="wrap" gap={1}>
              <Typography variant="body2" color="text.secondary">
                Quitação de {rows.length === 1 ? '1 parcela' : `${rows.length} parcelas`} · {who}: R$ {formatMoney(total)}
              </Typography>
              <Chip
                label={label}
                color={STATUS_COLOR[status]}
                size="small"
                variant={status === 'withdrawn' || status === 'expired' ? 'outlined' : 'filled'}
              />
            </Box>
            {first.sentBy && first.sentBy.id !== first.userId && (
              <Typography variant="body2" color="text.secondary">
                Enviado por {first.sentBy.name}
              </Typography>
            )}
            {first.proofUrl && proofLinkProps && (
              <Typography variant="body2">
                <a {...proofLinkProps(first.proofUrl)}>Ver comprovante da quitação</a>
              </Typography>
            )}
            {first.note && (
              <Typography variant="body2" color="text.secondary" sx={{ overflowWrap: 'anywhere' }}>
                Descrição: {first.note}
              </Typography>
            )}
            {status === 'refused' && rows.find(row => row.refusalReason)?.refusalReason && (
              <Typography variant="body2" color="text.secondary" sx={{ overflowWrap: 'anywhere' }}>
                Motivo: {rows.find(row => row.refusalReason)?.refusalReason}
              </Typography>
            )}
            {(canDecide || canWithdraw) && (
              <Box display="flex" flexWrap="wrap" gap={1} mt={0.5}>
                {canDecide && onAcceptPayoff && (
                  <Button size="small" variant="contained" disabled={busy} onClick={() => onAcceptPayoff(first.userId)}>
                    Aceitar quitação
                  </Button>
                )}
                {canDecide && onRefusePayoff && (
                  <Button size="small" variant="outlined" color="error" disabled={busy} onClick={() => onRefusePayoff(first.userId)}>
                    Recusar quitação
                  </Button>
                )}
                {canWithdraw && onWithdrawPayoff && (
                  <Button size="small" variant="outlined" disabled={busy} onClick={() => onWithdrawPayoff(first.userId)}>
                    Retirar quitação
                  </Button>
                )}
              </Box>
            )}
          </Box>
        );
      })}
      {singles.map(prepayment => {
        const who = prepayment.userId === currentUserId ? 'Sua parte' : `Parte de ${prepayment.userName ?? 'participante'}`;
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
