import React from 'react';
import {
  Button,
  Dialog,
  DialogActions,
  DialogContent,
  DialogContentText,
  DialogTitle,
  List,
  ListItem,
  ListItemText,
  Typography
} from '@mui/material';
import type { PayoffExcludedReason, PayoffQuote } from '../types/prepayment';
import { formatShortDate } from '../utils/dates';

/** Por que uma parcela não entra no total da quitação (R3/R6). */
export const PAYOFF_EXCLUDED_LABEL: Record<PayoffExcludedReason, string> = {
  already_prepaid: 'já adiantada (pendente ou aceita)',
  closed: 'ciclo já fechado'
};

const formatMoney = (value: number): string =>
  value.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

interface PayoffQuoteDialogProps {
  open: boolean;
  quote: PayoffQuote | null;
  /** De quem é a parte: "sua" quando o próprio usuário, o nome quando paga por outra pessoa. */
  debtorLabel: string;
  onCancel: () => void;
  onConfirm: () => void;
}

/**
 * A cotação da quitação antecipada (feature 20261222-quitacao-antecipada-despesa-parcelada, plan §6): antes de
 * pagar, mostra o total, as parcelas incluídas e as que ficam de fora com o motivo. Só exibe o que o servidor
 * calculou; confirmar leva ao Pix do total.
 */
const PayoffQuoteDialog: React.FC<PayoffQuoteDialogProps> = ({ open, quote, debtorLabel, onCancel, onConfirm }) => (
  <Dialog open={open && quote !== null} onClose={onCancel} fullWidth maxWidth="xs">
    <DialogTitle>Quitar despesa</DialogTitle>
    <DialogContent>
      {quote && (
        <>
          <DialogContentText sx={{ mb: 1 }}>
            {quote.count === 1 ? '1 parcela' : `${quote.count} parcelas`} de {debtorLabel} em um só pagamento. O credor aceita ou recusa a
            quitação inteira.
          </DialogContentText>
          <Typography variant="h6" component="p" fontWeight={700} data-testid="payoff-total">
            Total: R$ {formatMoney(quote.total)}
          </Typography>

          <Typography variant="subtitle2" sx={{ mt: 2 }}>
            Parcelas incluídas
          </Typography>
          <List dense disablePadding aria-label="Parcelas incluídas">
            {quote.quotas.map(line => (
              <ListItem key={line.number} disableGutters>
                <ListItemText
                  primary={`Parcela ${line.number} · R$ ${formatMoney(line.amount)}`}
                  secondary={`Vence em ${formatShortDate(line.dateExpected)}${line.paid ? ' · já paga ao credor' : ''}`}
                />
              </ListItem>
            ))}
          </List>

          {quote.excluded.length > 0 && (
            <>
              <Typography variant="subtitle2" sx={{ mt: 2 }}>
                Parcelas que ficam de fora
              </Typography>
              <List dense disablePadding aria-label="Parcelas que ficam de fora">
                {quote.excluded.map(line => (
                  <ListItem key={line.number} disableGutters>
                    <ListItemText primary={`Parcela ${line.number}`} secondary={PAYOFF_EXCLUDED_LABEL[line.reason]} />
                  </ListItem>
                ))}
              </List>
            </>
          )}
        </>
      )}
    </DialogContent>
    <DialogActions>
      <Button onClick={onCancel}>Cancelar</Button>
      <Button variant="contained" onClick={onConfirm}>
        Continuar para o Pix
      </Button>
    </DialogActions>
  </Dialog>
);

export default PayoffQuoteDialog;
