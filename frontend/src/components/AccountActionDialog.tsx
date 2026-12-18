import React, { useEffect, useState } from 'react';
import { Link as RouterLink } from 'react-router-dom';
import {
  Alert,
  Box,
  Button,
  CircularProgress,
  Dialog,
  DialogActions,
  DialogContent,
  DialogTitle,
  Link,
  TextField,
  Typography,
} from '@mui/material';
import { useAccountActions } from '../hooks/useAccountActions';
import type { AccountBlockingItem } from '../hooks/useAccountActions';

export type AccountActionMode = 'deactivate' | 'delete';

type AccountActionDialogProps = {
  open: boolean;
  mode: AccountActionMode;
  /** `false` para a conta sem senha (criada pelo Google): a confirmação é pelo e-mail da conta. */
  hasPassword: boolean;
  onClose: () => void;
  /** Deu certo. Limpar a sessão e ir para o login é com a página (plan §8). */
  onDone: (mode: AccountActionMode) => void;
};

const REASONS: Record<string, string> = {
  active_fixed: 'despesa fixa ativa',
  creditor_open_quotas: 'parcelas a receber em aberto',
};

const reasonText = (reason: string) => REASONS[reason] ?? 'pendência em aberto';

const COPY = {
  deactivate: {
    title: 'Desativar conta',
    action: 'Desativar',
    sending: 'Desativando…',
    intro:
      'Você não consegue entrar e não recebe e-mail nem WhatsApp até reativar. Para voltar, use "Esqueci minha senha" ou entre com o Google.',
    pendings:
      'Enquanto a conta estiver desativada, as parcelas que você recebe não serão confirmadas por ninguém e as suas despesas fixas continuam cobrando:',
    severity: 'warning' as const,
  },
  delete: {
    title: 'Excluir conta definitivamente',
    action: 'Excluir definitivamente',
    sending: 'Excluindo…',
    intro:
      'Esta ação é imediata e não pode ser desfeita. Seus dados pessoais (nome, e-mail, Pix, WhatsApp, foto) são apagados. O seu "Meus gastos" (lançamentos privados e classificações) é apagado de vez. As despesas, parcelas e acertos em que você participou continuam nos grupos, como "Conta excluída". O adiantamento de parcela que você enviou continua com os outros envolvidos.',
    pendings: 'Resolva estas pendências antes de excluir a conta:',
    severity: 'error' as const,
  },
};

function BlockingList({ items, intro, severity }: { items: AccountBlockingItem[]; intro: string; severity: 'warning' | 'error' }) {
  return (
    <Alert severity={severity} sx={{ mt: 2 }}>
      <Typography variant="body2" gutterBottom>
        {intro}
      </Typography>
      <Box component="ul" sx={{ m: 0, pl: 2 }}>
        {items.map((it) => (
          <li key={`${it.group_id}-${it.expense_id}`}>
            <Typography variant="body2" component="span">
              {`${it.group_name}: `}
            </Typography>
            <Link component={RouterLink} to={`/groups/${it.group_id}/expenses/${it.expense_id}`}>
              {it.description}
            </Link>
            <Typography variant="body2" component="span">
              {` (${reasonText(it.reason)})`}
            </Typography>
          </li>
        ))}
      </Box>
    </Alert>
  );
}

/**
 * Diálogo de "Desativar conta" e "Excluir conta definitivamente" (feature 20261116-exclusao-de-conta, plan §8).
 * Pede a senha, ou o e-mail da conta quando ela não tem senha (D1-A). Ao abrir consulta o impacto: ao desativar a
 * lista é só aviso (RD5); ao excluir ela impede e desabilita o botão destrutivo. O 422 `blocking` do envio (corrida
 * entre a consulta e o envio) troca a lista. Se a consulta falha, a pessoa ainda pode tentar: o servidor decide.
 */
const AccountActionDialog: React.FC<AccountActionDialogProps> = ({ open, mode, hasPassword, onClose, onDone }) => {
  const { deactivate, deleteAccount, loadImpact } = useAccountActions();
  const copy = COPY[mode];
  const field = hasPassword ? 'password' : 'email';

  const [value, setValue] = useState('');
  const [blocking, setBlocking] = useState<AccountBlockingItem[]>([]);
  const [fieldError, setFieldError] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [sending, setSending] = useState(false);

  useEffect(() => {
    if (!open) return;
    setValue('');
    setFieldError(null);
    setError(null);
    setBlocking([]);
    let cancelled = false;
    loadImpact().then((res) => {
      if (!cancelled && res.ok) setBlocking(res.blocking);
    });
    return () => {
      cancelled = true;
    };
  }, [open, loadImpact]);

  const blocked = mode === 'delete' && blocking.length > 0;

  const submit = async () => {
    setSending(true);
    setFieldError(null);
    setError(null);
    const confirmation = hasPassword ? { password: value } : { email: value };
    const res = await (mode === 'delete' ? deleteAccount(confirmation) : deactivate(confirmation));
    setSending(false);
    if (res.ok) {
      onDone(mode);
      return;
    }
    if (res.blocking) {
      setBlocking(res.blocking);
      return;
    }
    const message = res.errors?.[field];
    if (message) {
      setFieldError(message);
      return;
    }
    setError(res.message);
  };

  return (
    <Dialog open={open} onClose={sending ? undefined : onClose} fullWidth maxWidth="sm" slotProps={{ paper: { sx: { borderRadius: 2 } } }}>
      <DialogTitle>{copy.title}</DialogTitle>
      <DialogContent dividers>
        <Typography gutterBottom>{copy.intro}</Typography>
        {blocking.length > 0 && <BlockingList items={blocking} intro={copy.pendings} severity={copy.severity} />}
        {error && (
          <Alert severity="error" sx={{ mt: 2 }}>
            {error}
          </Alert>
        )}
        <TextField
          label={hasPassword ? 'Senha' : 'E-mail da conta'}
          type={hasPassword ? 'password' : 'email'}
          value={value}
          onChange={(e) => setValue(e.target.value)}
          error={fieldError !== null}
          helperText={fieldError ?? (hasPassword ? 'Digite a sua senha para confirmar.' : 'Digite o e-mail da conta para confirmar.')}
          autoComplete={hasPassword ? 'current-password' : 'off'}
          fullWidth
          margin="normal"
          disabled={sending}
        />
      </DialogContent>
      <DialogActions>
        <Button onClick={onClose} disabled={sending}>
          Cancelar
        </Button>
        <Button
          variant="contained"
          color={mode === 'delete' ? 'error' : 'primary'}
          onClick={submit}
          disabled={sending || blocked || value.trim() === ''}
          startIcon={sending ? <CircularProgress size={16} color="inherit" /> : undefined}
        >
          {sending ? copy.sending : copy.action}
        </Button>
      </DialogActions>
    </Dialog>
  );
};

export default AccountActionDialog;
