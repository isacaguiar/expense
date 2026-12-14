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
import { buildInstallmentQuotas } from '../utils/installments';
import { formatMoney } from '../utils/money';
import { FIRST_SPENDING_MONTH, currentMonth, monthLabel } from '../utils/spendingMonth';
import type {
  PersonalExpenseInput,
  SpendingCategoryKey,
  SpendingCategoryOption,
  SpendingExpenseType,
  SpendingItem
} from '../types/spending';

export const DESCRIPTION_MAX_LENGTH = 120;
/** Os mesmos limites do grupo (`InstallmentSchedule::MAX_INSTALLMENTS`). */
export const INSTALLMENTS_MIN = 2;
export const INSTALLMENTS_MAX = 120;

const TYPE_OPTIONS: { value: SpendingExpenseType; label: string }[] = [
  { value: 'IN_CASH', label: 'À Vista' },
  { value: 'IN_INSTALLMENTS', label: 'Parcelada' },
  { value: 'FIXED', label: 'Fixa' }
];

const AMOUNT_LABEL: Record<SpendingExpenseType, string> = {
  IN_CASH: 'Valor (R$)',
  IN_INSTALLMENTS: 'Valor total (R$)',
  FIXED: 'Valor mensal (R$)'
};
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

type Errors = Partial<Record<'description' | 'amount' | 'date' | 'installments', string>>;

/** Número de parcelas: inteiro de 2 a 120; `null` se não for. */
export function parseInstallments(raw: string): number | null {
  if (!/^\d+$/.test(raw.trim())) return null;
  const value = Number(raw.trim());
  return value >= INSTALLMENTS_MIN && value <= INSTALLMENTS_MAX ? value : null;
}

/** O que está errado no formulário, por campo. Vazio quando pode enviar. */
export function validateSpendingForm(form: {
  description: string;
  date: string;
  amount: string;
  expense_type?: SpendingExpenseType;
  installments?: string;
}): Errors {
  const errors: Errors = {};
  if (form.expense_type === 'IN_INSTALLMENTS' && parseInstallments(form.installments ?? '') === null) {
    errors.installments = `Informe de ${INSTALLMENTS_MIN} a ${INSTALLMENTS_MAX} parcelas.`;
  }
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
  /** Mês da tela (`AAAA-MM`): a exclusão de uma Fixa vale a partir dele. */
  month: string;
};

/**
 * Diálogo de criar, editar e excluir um lançamento privado de "Meus gastos". Não fecha sozinho: quem usa
 * fecha depois do sucesso, então uma falha de rede ou uma recusa do servidor deixa o formulário como o
 * usuário o preencheu, com a mensagem, para ele repetir. Valor inválido bloqueia o envio com a mensagem no
 * campo. A descrição vira texto puro na tela, nunca HTML. Excluir pede confirmação.
 *
 * Tipo (feature 20261213-meus-gastos-tipo-de-despesa, plan §5): À Vista, Parcelada (valor total e nº de
 * parcelas) ou Fixa (valor mensal). Na edição o tipo e as parcelas ficam travados; numa Parcelada já iniciada
 * valor e data também, e não há "Excluir". A exclusão de uma Fixa explica que vale do mês da tela em diante.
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
  onDelete,
  month
}) => {
  const [description, setDescription] = useState('');
  const [date, setDate] = useState(today());
  const [amount, setAmount] = useState('');
  const [category, setCategory] = useState<SpendingCategoryKey | ''>('');
  const [expenseType, setExpenseType] = useState<SpendingExpenseType>('IN_CASH');
  const [installments, setInstallments] = useState('');
  const [submitted, setSubmitted] = useState(false);
  const [confirmingDelete, setConfirmingDelete] = useState(false);

  // O formulário é refeito só quando o diálogo abre (ou muda o lançamento): uma falha de salvamento não o limpa.
  useEffect(() => {
    if (!open) return;
    // Na edição valem o valor e a data **gravados** (`personal`), não os da ocorrência do mês na lista.
    const stored = item?.personal ?? null;
    setDescription(item?.description ?? '');
    setDate(stored?.start_date ?? item?.date ?? today());
    setAmount(item ? (stored?.total_amount ?? item.amount).toFixed(2).replace('.', ',') : '');
    setCategory(item?.category ?? '');
    setExpenseType(item?.expense_type ?? 'IN_CASH');
    setInstallments(item?.expense_type === 'IN_INSTALLMENTS' && stored ? String(stored.installments) : '');
    setSubmitted(false);
    setConfirmingDelete(false);
  }, [open, item]);

  const errors = validateSpendingForm({ description, date, amount, expense_type: expenseType, installments });
  const shown = submitted ? errors : {};
  const editing = item !== null;
  // Parcelada já iniciada: só descrição e categoria mudam, e a exclusão não é oferecida (decidido no servidor).
  const locked = item?.personal?.edit_locked === true;
  const canDelete = item?.personal?.can_delete !== false;
  const startMonth = (item?.personal?.start_date ?? item?.date ?? '').slice(0, 7);
  const endsFromMonth = expenseType === 'FIXED' && editing && month > startMonth;

  // Quanto vale cada parcela, só como conferência para quem digita: o servidor é quem divide.
  const installmentCount = parseInstallments(installments);
  const amountValue = parseAmount(amount);
  let installmentHint: string | undefined;
  if (expenseType === 'IN_INSTALLMENTS' && installmentCount !== null && amountValue !== null && /^\d{4}-\d{2}-\d{2}$/.test(date)) {
    const quotas = buildInstallmentQuotas(amountValue, installmentCount, date);
    const first = quotas[0].value_quota;
    const last = quotas[quotas.length - 1].value_quota;
    installmentHint = `${installmentCount} parcelas de ${formatMoney(first)}${last !== first ? ` (a última, ${formatMoney(last)})` : ''}`;
  }

  const save = () => {
    setSubmitted(true);
    if (Object.keys(errors).length > 0) return;
    onSave({
      description: description.trim(),
      date,
      amount: parseAmount(amount) as number,
      category: category === '' ? null : category,
      expense_type: expenseType,
      ...(expenseType === 'IN_INSTALLMENTS' ? { installments: installmentCount as number } : {})
    });
  };

  return (
    <Dialog open={open} onClose={busy ? undefined : onClose} fullWidth maxWidth="xs">
      <DialogTitle>{confirmingDelete ? 'Excluir lançamento' : editing ? 'Editar despesa' : 'Adicionar despesa'}</DialogTitle>
      <DialogContent>
        {confirmingDelete ? (
          <DialogContentText>
            {endsFromMonth ? (
              <>
                Excluir &ldquo;{item?.description}&rdquo;? Esta despesa fixa deixa de aparecer de {monthLabel(month)} em
                diante; os meses anteriores continuam.
              </>
            ) : (
              <>Excluir &ldquo;{item?.description}&rdquo;? Ele sai do seu mês e não aparece mais nos totais.</>
            )}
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
            {locked && (
              <Alert severity="info">
                Esta despesa parcelada já começou: ela não pode ser excluída e só a descrição e a categoria podem ser
                alteradas.
              </Alert>
            )}
            <TextField
              select
              label="Tipo"
              value={expenseType}
              onChange={event => setExpenseType(event.target.value as SpendingExpenseType)}
              disabled={editing}
            >
              {TYPE_OPTIONS.map(option => (
                <MenuItem key={option.value} value={option.value}>
                  {option.label}
                </MenuItem>
              ))}
            </TextField>
            {expenseType === 'IN_INSTALLMENTS' && (
              <TextField
                label="Parcelas"
                value={installments}
                onChange={event => setInstallments(event.target.value)}
                error={!!shown.installments}
                helperText={shown.installments}
                inputProps={{ inputMode: 'numeric' }}
                disabled={editing}
                required
              />
            )}
            <TextField
              label={AMOUNT_LABEL[expenseType]}
              value={amount}
              onChange={event => setAmount(event.target.value)}
              error={!!shown.amount}
              helperText={shown.amount ?? installmentHint}
              inputProps={{ inputMode: 'decimal' }}
              disabled={locked}
              required
            />
            <TextField
              label={expenseType === 'IN_CASH' ? 'Data' : expenseType === 'FIXED' ? 'Data de início' : 'Data da 1ª parcela'}
              type="date"
              value={date}
              onChange={event => setDate(event.target.value)}
              error={!!shown.date}
              helperText={shown.date}
              InputLabelProps={{ shrink: true }}
              inputProps={{ min: `${FIRST_SPENDING_MONTH}-01`, max: lastDayOfCurrentMonth() }}
              disabled={locked}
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
            {editing && canDelete && (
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
