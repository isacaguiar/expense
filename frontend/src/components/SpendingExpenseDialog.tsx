import React, { useEffect, useState } from 'react';
import {
  Alert,
  Button,
  Dialog,
  DialogActions,
  DialogContent,
  DialogContentText,
  DialogTitle,
  MenuItem,
  Stack,
  TextField
} from '@mui/material';
import { FIRST_SPENDING_MONTH, currentMonth } from '../utils/spendingMonth';
import type {
  PersonalExpenseInput,
  SpendingCategoryKey,
  SpendingCategoryOption,
  SpendingItem
} from '../types/spending';

export const DESCRIPTION_MAX_LENGTH = 120;
const AMOUNT_MAX = 99999999.99;

/** Hoje, `AAAA-MM-DD`, no relógio do usuário. */
const today = (): string => {
  const now = new Date();
  return `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;
};

/** Último dia do mês atual, `AAAA-MM-DD`: o teto da data, igual ao do servidor. */
const lastDayOfCurrentMonth = (): string => {
  const now = new Date();
  const last = new Date(now.getFullYear(), now.getMonth() + 1, 0).getDate();
  return `${currentMonth(now)}-${String(last).padStart(2, '0')}`;
};

/** "12,50" ou "12.5" → 12.5; `null` quando não é um valor positivo com até 2 casas dentro do limite. */
export function parseAmount(raw: string): number | null {
  const text = raw.trim();
  if (!/^\d+([.,]\d{1,2})?$/.test(text)) return null;
  const value = Number(text.replace(',', '.'));
  return value > 0 && value <= AMOUNT_MAX ? value : null;
}

type Errors = Partial<Record<'description' | 'amount' | 'date', string>>;

/** O que está errado no formulário, por campo. Vazio quando pode enviar. */
export function validateSpendingForm(form: { description: string; date: string; amount: string }): Errors {
  const errors: Errors = {};
  const description = form.description.trim();
  if (description === '') errors.description = 'Informe a descrição.';
  else if (description.length > DESCRIPTION_MAX_LENGTH) {
    errors.description = `A descrição pode ter até ${DESCRIPTION_MAX_LENGTH} caracteres.`;
  }
  if (parseAmount(form.amount) === null) errors.amount = 'Informe um valor maior que zero, com até 2 casas decimais.';
  if (!/^\d{4}-\d{2}-\d{2}$/.test(form.date)) errors.date = 'Informe a data.';
  else if (form.date < `${FIRST_SPENDING_MONTH}-01`) errors.date = 'Informe uma data a partir de janeiro de 2020.';
  else if (form.date > lastDayOfCurrentMonth()) errors.date = 'Informe uma data até o fim do mês atual.';
  return errors;
}

type SpendingExpenseDialogProps = {
  open: boolean;
  /** O lançamento a editar; `null` cria um novo. */
  item: SpendingItem | null;
  categories: SpendingCategoryOption[];
  busy: boolean;
  /** Mensagem do servidor da última tentativa. O formulário continua preenchido para repetir. */
  error: string | null;
  onClose: () => void;
  onSave: (input: PersonalExpenseInput) => void;
  /** Só na edição: confirmado o "Excluir". */
  onDelete: () => void;
};

/**
 * Diálogo de criar, editar e excluir um lançamento privado de "Meus gastos". Não fecha sozinho: quem usa
 * fecha depois do sucesso, então uma falha de rede ou uma recusa do servidor deixa o formulário como o
 * usuário o preencheu, com a mensagem, para ele repetir. Valor inválido bloqueia o envio com a mensagem no
 * campo. A descrição vira texto puro na tela, nunca HTML. Excluir pede confirmação.
 *
 * docs/feature/20261206-controle-de-gastos-pessoais/plan.md §3.3
 */
const SpendingExpenseDialog: React.FC<SpendingExpenseDialogProps> = ({
  open,
  item,
  categories,
  busy,
  error,
  onClose,
  onSave,
  onDelete
}) => {
  const [description, setDescription] = useState('');
  const [date, setDate] = useState(today());
  const [amount, setAmount] = useState('');
  const [category, setCategory] = useState<SpendingCategoryKey | ''>('');
  const [submitted, setSubmitted] = useState(false);
  const [confirmingDelete, setConfirmingDelete] = useState(false);

  // O formulário é refeito só quando o diálogo abre (ou muda o lançamento): uma falha de salvamento não o limpa.
  useEffect(() => {
    if (!open) return;
    setDescription(item?.description ?? '');
    setDate(item?.date ?? today());
    setAmount(item ? item.amount.toFixed(2).replace('.', ',') : '');
    setCategory(item?.category ?? '');
    setSubmitted(false);
    setConfirmingDelete(false);
  }, [open, item]);

  const errors = validateSpendingForm({ description, date, amount });
  const shown = submitted ? errors : {};
  const editing = item !== null;

  const save = () => {
    setSubmitted(true);
    if (Object.keys(errors).length > 0) return;
    onSave({
      description: description.trim(),
      date,
      amount: parseAmount(amount) as number,
      category: category === '' ? null : category
    });
  };

  return (
    <Dialog open={open} onClose={busy ? undefined : onClose} fullWidth maxWidth="xs">
      <DialogTitle>{confirmingDelete ? 'Excluir lançamento' : editing ? 'Editar despesa' : 'Adicionar despesa'}</DialogTitle>
      <DialogContent>
        {confirmingDelete ? (
          <DialogContentText>
            Excluir &ldquo;{item?.description}&rdquo;? Ele sai do seu mês e não aparece mais nos totais.
          </DialogContentText>
        ) : (
          <Stack spacing={2} mt={1}>
            <TextField
              label="Descrição"
              value={description}
              onChange={event => setDescription(event.target.value)}
              error={!!shown.description}
              helperText={shown.description}
              inputProps={{ maxLength: DESCRIPTION_MAX_LENGTH + 20 }}
              autoFocus
              required
            />
            <TextField
              label="Valor (R$)"
              value={amount}
              onChange={event => setAmount(event.target.value)}
              error={!!shown.amount}
              helperText={shown.amount}
              inputProps={{ inputMode: 'decimal' }}
              required
            />
            <TextField
              label="Data"
              type="date"
              value={date}
              onChange={event => setDate(event.target.value)}
              error={!!shown.date}
              helperText={shown.date}
              InputLabelProps={{ shrink: true }}
              inputProps={{ min: `${FIRST_SPENDING_MONTH}-01`, max: lastDayOfCurrentMonth() }}
              required
            />
            <TextField
              select
              label="Categoria"
              value={category}
              onChange={event => setCategory(event.target.value as SpendingCategoryKey | '')}
            >
              <MenuItem value="">Categoria não informada</MenuItem>
              {categories.map(option => (
                <MenuItem key={option.key} value={option.key}>
                  {option.label}
                </MenuItem>
              ))}
            </TextField>
          </Stack>
        )}
        {error && (
          <Alert severity="error" sx={{ mt: 2 }}>
            {error}
          </Alert>
        )}
      </DialogContent>
      <DialogActions>
        {confirmingDelete ? (
          <>
            <Button onClick={() => setConfirmingDelete(false)} disabled={busy}>
              Voltar
            </Button>
            <Button color="error" variant="contained" onClick={onDelete} disabled={busy}>
              Confirmar exclusão
            </Button>
          </>
        ) : (
          <>
            {editing && (
              <Button color="error" onClick={() => setConfirmingDelete(true)} disabled={busy} sx={{ mr: 'auto' }}>
                Excluir
              </Button>
            )}
            <Button onClick={onClose} disabled={busy}>
              Cancelar
            </Button>
            <Button variant="contained" onClick={save} disabled={busy}>
              {busy ? 'Salvando…' : 'Salvar'}
            </Button>
          </>
        )}
      </DialogActions>
    </Dialog>
  );
};

export default SpendingExpenseDialog;
