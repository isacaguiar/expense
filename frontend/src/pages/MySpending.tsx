import React, { useRef, useState } from 'react';
import { useSearchParams } from 'react-router-dom';
import {
  Alert,
  Box,
  Button,
  Card,
  CardContent,
  Chip,
  CircularProgress,
  IconButton,
  MenuItem,
  Stack,
  TextField,
  Typography
} from '@mui/material';
import ArrowBackIosNewIcon from '@mui/icons-material/ArrowBackIosNew';
import ArrowForwardIosIcon from '@mui/icons-material/ArrowForwardIos';
import AddIcon from '@mui/icons-material/Add';
import EditOutlinedIcon from '@mui/icons-material/EditOutlined';
import SpendingExpenseDialog from '../components/SpendingExpenseDialog';
import { useMySpending } from '../hooks/useMySpending';
import { useSpendingActions } from '../hooks/useSpendingActions';
import DespesasThemeScope from '../theme/DespesasThemeScope';
import {
  FIRST_SPENDING_MONTH,
  categoryOrUndefined,
  currentMonth,
  monthLabel,
  monthOrCurrent,
  originOrUndefined,
  shiftMonth
} from '../utils/spendingMonth';
import { formatShortDate } from '../utils/dates';
import type {
  PersonalExpenseInput,
  SpendingCategoryKey,
  SpendingCategoryOption,
  SpendingItem,
  SpendingOrigin
} from '../types/spending';

const formatMoney = (value: number): string =>
  `R$ ${value.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;

const originValue = (origin: SpendingOrigin): string =>
  origin.type === 'personal' ? 'personal' : `group:${origin.group_id}`;

/** Uma linha da lista: o quê, quando, quanto, em que categoria e de onde vem (Pessoal ou o nome do grupo). */
type SpendingRowProps = {
  item: SpendingItem;
  categories: SpendingCategoryOption[];
  /** `true` enquanto a categoria desse item está sendo gravada. */
  classifying: boolean;
  onEdit: (item: SpendingItem) => void;
  onClassify: (item: SpendingItem, category: SpendingCategoryKey | null) => void;
};

const SpendingRow: React.FC<SpendingRowProps> = ({ item, categories, classifying, onEdit, onClassify }) => (
  <Card component="li" variant="outlined">
    <CardContent sx={{ display: 'flex', alignItems: 'center', gap: 1.5, flexWrap: 'wrap', '&:last-child': { pb: 2 } }}>
      <Box flexGrow={1} minWidth={0}>
        <Typography variant="body1" noWrap>
          {item.description}
        </Typography>
        <Typography variant="caption" color="text.secondary" display="block">
          {formatShortDate(item.date)}
          {item.installment ? ` · Parcela ${item.installment.number}/${item.installment.total}` : ''}
        </Typography>
        <Stack direction="row" gap={0.5} mt={0.5} flexWrap="wrap">
          <Chip size="small" variant="outlined" label={item.origin.name} />
          {item.kind === 'personal' ? (
            <Chip size="small" label={item.category_label} />
          ) : null}
        </Stack>
        {/* A cota de grupo ganha só a categoria privada do usuário; o valor e o rateio são do grupo. */}
        {item.kind === 'shared' && item.expense_id !== null && (
          <TextField
            select
            size="small"
            value={item.category ?? ''}
            disabled={classifying}
            onChange={event => onClassify(item, (event.target.value || null) as SpendingCategoryKey | null)}
            sx={{ mt: 1, minWidth: 180 }}
            SelectProps={{ displayEmpty: true, SelectDisplayProps: { 'aria-label': `Categoria de ${item.description}` } as React.HTMLAttributes<HTMLDivElement> }}
          >
            <MenuItem value="">Categoria não informada</MenuItem>
            {categories.map(option => (
              <MenuItem key={option.key} value={option.key}>
                {option.label}
              </MenuItem>
            ))}
          </TextField>
        )}
      </Box>
      <Typography variant="h6" component="p">
        {formatMoney(item.amount)}
      </Typography>
      {/* Só o lançamento privado se edita aqui; a cota de grupo é do grupo e só ganha categoria (TASK-725). */}
      {item.kind === 'personal' && (
        <IconButton size="small" aria-label={`Editar ${item.description}`} onClick={() => onEdit(item)}>
          <EditOutlinedIcon fontSize="small" />
        </IconButton>
      )}
    </CardContent>
  </Card>
);

/**
 * "Meus gastos" (`/meus-gastos`): o mês do usuário entre as cotas dos grupos e os lançamentos privados dele.
 * O mês e os filtros de origem e categoria moram na URL (`?mes=AAAA-MM&origem=…&categoria=…`), então
 * recarregar a página ou compartilhar o link mantém a seleção; valor inválido na URL vale como "mês atual" ou
 * "todas". O total do mês e os subtotais por categoria vêm prontos de `GET /api/me/spending` e cobrem o mês
 * inteiro, não só a página carregada. A lista traz cada item com descrição, data, valor, categoria e
 * origem, e "Carregar mais" busca a próxima página sem repetir item. "Adicionar despesa" e o lápis dos
 * lançamentos privados abrem o diálogo de criar, editar e excluir; depois de salvar, a tela vai para o mês do
 * lançamento (ou recarrega o atual), então o mês antigo e o novo sempre vêm frescos do servidor. O seletor de
 * categoria dos itens de grupo entra na tarefa seguinte.
 *
 * docs/feature/20261206-controle-de-gastos-pessoais/plan.md §1.2
 */
const MySpending: React.FC = () => {
  const [searchParams, setSearchParams] = useSearchParams();

  const month = monthOrCurrent(searchParams.get('mes'));
  const origin = originOrUndefined(searchParams.get('origem'));
  const category = categoryOrUndefined(searchParams.get('categoria'));

  const { data, loading, loadingMore, error, loadMoreError, hasMore, reload, loadMore } = useMySpending({
    month,
    origin,
    category
  });

  const actions = useSpendingActions();
  // As categorias não mudam de um mês para o outro: lembrar a última lista evita que o diálogo, que fecha com
  // animação enquanto o mês novo carrega, perca as opções do que está selecionado.
  const knownCategories = useRef<SpendingCategoryOption[]>([]);
  if (data) knownCategories.current = data.categories;
  // `undefined`: fechado; `null`: criando; um item: editando.
  const [classifyingKey, setClassifyingKey] = useState<string | null>(null);
  const [editing, setEditing] = useState<SpendingItem | null | undefined>(undefined);

  const openDialog = (item: SpendingItem | null) => {
    actions.clearError();
    setEditing(item);
  };

  /**
   * Depois de salvar ou excluir: fecha e mostra o mês do lançamento, ou recarrega o mês que já está na tela.
   * Lançamento **novo** limpa os filtros: com "Viagem" ativo, por exemplo, o gasto pessoal recém-criado ficaria
   * fora da lista e a pessoa acharia que não salvou. Editar e excluir mantêm o filtro.
   */
  const afterChange = (savedDate?: string, created = false) => {
    setEditing(undefined);
    const savedMonth = savedDate?.slice(0, 7);
    const changes: Record<string, string | undefined> = {};
    if (savedMonth && savedMonth !== month) changes.mes = savedMonth === currentMonth() ? undefined : savedMonth;
    if (created && hasFilter) Object.assign(changes, { origem: undefined, categoria: undefined });

    if (Object.keys(changes).length > 0) update(changes);
    else reload();
  };

  const save = async (input: PersonalExpenseInput) => {
    const creating = !editing || editing.personal_id === null;
    const saved = creating
      ? await actions.createPersonal(input)
      : await actions.updatePersonal(editing.personal_id as number, input);
    if (saved) afterChange(saved.date, creating);
  };

  /**
   * Troca a categoria de uma cota de grupo. A lista não muda localmente: só depois da resposta o mês é
   * recarregado (item e totais vêm do servidor). Em falha o item continua na categoria anterior e a mensagem
   * aparece acima da lista.
   */
  const classify = async (item: SpendingItem, next: SpendingCategoryKey | null) => {
    if (item.expense_id === null) return;
    setClassifyingKey(item.key);
    const done = await actions.classify(item.expense_id, next);
    setClassifyingKey(null);
    if (done) reload();
  };

  const remove = async () => {
    if (!editing || editing.personal_id === null) return;
    if (await actions.deletePersonal(editing.personal_id)) afterChange();
  };

  const atCurrentMonth = month === currentMonth();
  const atFirstMonth = month === FIRST_SPENDING_MONTH;
  const hasFilter = origin !== undefined || category !== undefined;

  /** Troca um parâmetro da URL; sem valor, tira o parâmetro. Mês e filtros convivem na mesma URL. */
  const update = (changes: Record<string, string | undefined>) => {
    const next = new URLSearchParams(searchParams);
    for (const [key, value] of Object.entries(changes)) {
      if (value === undefined || value === '') next.delete(key);
      else next.set(key, value);
    }
    setSearchParams(next);
  };

  const goToMonth = (target: string) => update({ mes: target === currentMonth() ? undefined : target });

  // As origens do mês, mais a que está selecionada: o seletor nunca perde a opção escolhida, mesmo que o
  // mês navegado não tenha item nela.
  const originOptions = (data?.origins ?? []).map(item => ({ value: originValue(item), label: item.name }));
  if (origin && !originOptions.some(option => option.value === origin)) {
    originOptions.push({ value: origin, label: origin === 'personal' ? 'Pessoal' : 'Grupo sem gastos no mês' });
  }

  return (
    <DespesasThemeScope>
      <Box display="flex" alignItems="center" justifyContent="center" mb={2} gap={1}>
        <IconButton onClick={() => goToMonth(shiftMonth(month, -1))} disabled={atFirstMonth} aria-label="Mês anterior">
          <ArrowBackIosNewIcon />
        </IconButton>
        <Typography
          variant="h6"
          component="p"
          textTransform="capitalize"
          sx={{ minWidth: 0, textAlign: 'center', fontSize: { xs: '1rem', md: '1.25rem' } }}
        >
          {monthLabel(month)}
        </Typography>
        {atCurrentMonth ? (
          // Mesmo espaço do botão, para o nome do mês não pular de lugar ao chegar no mês atual.
          <Box width={40} height={40} aria-hidden />
        ) : (
          <IconButton onClick={() => goToMonth(shiftMonth(month, 1))} aria-label="Próximo mês">
            <ArrowForwardIosIcon />
          </IconButton>
        )}
      </Box>

      <Stack direction={{ xs: 'column', sm: 'row' }} spacing={1.5} mb={2} alignItems={{ sm: 'center' }}>
        <TextField
          select
          size="small"
          label="Origem"
          value={origin ?? ''}
          onChange={event => update({ origem: event.target.value })}
          sx={{ minWidth: 200 }}
        >
          <MenuItem value="">Todas</MenuItem>
          {originOptions.map(option => (
            <MenuItem key={option.value} value={option.value}>
              {option.label}
            </MenuItem>
          ))}
        </TextField>
        <TextField
          select
          size="small"
          label="Categoria"
          value={category ?? ''}
          onChange={event => update({ categoria: event.target.value })}
          sx={{ minWidth: 200 }}
        >
          <MenuItem value="">Todas</MenuItem>
          {(data?.categories ?? []).map(option => (
            <MenuItem key={option.key} value={option.key}>
              {option.label}
            </MenuItem>
          ))}
          <MenuItem value="none">Categoria não informada</MenuItem>
        </TextField>
        {hasFilter && (
          <Button onClick={() => update({ origem: undefined, categoria: undefined })}>Limpar filtros</Button>
        )}
      </Stack>

      {hasFilter && (
        <Typography variant="body2" color="text.secondary" mb={1.5}>
          Filtro ativo: os valores abaixo contam só o que passa nele.
        </Typography>
      )}

      {loading && (
        <Box display="flex" justifyContent="center" mt={4}>
          <CircularProgress />
        </Box>
      )}

      {error && (
        <Alert
          severity="error"
          sx={{ mb: 2 }}
          action={
            <Button color="inherit" size="small" onClick={reload}>
              Tentar novamente
            </Button>
          }
        >
          {error}
        </Alert>
      )}

      {data && (
        <Card variant="outlined" sx={{ mb: 2 }}>
          <CardContent>
            <Typography variant="body2" color="text.secondary">
              Total do mês
            </Typography>
            <Typography variant="h4" component="p" data-testid="spending-total">
              {formatMoney(data.total)}
            </Typography>
            {data.by_category.length > 0 && (
              <Stack direction="row" flexWrap="wrap" gap={1} mt={1.5} aria-label="Totais por categoria">
                {data.by_category.map(row => (
                  <Chip key={row.category} variant="outlined" label={`${row.label}: ${formatMoney(row.total)}`} />
                ))}
              </Stack>
            )}
          </CardContent>
        </Card>
      )}

      {data && (
        <>
          <Box display="flex" justifyContent="space-between" alignItems="center" mb={1}>
            <Typography variant="h6" component="h2">
              Gastos do mês
            </Typography>
            <Button variant="contained" size="small" startIcon={<AddIcon />} onClick={() => openDialog(null)}>
              Adicionar despesa
            </Button>
          </Box>

          {actions.error && editing === undefined && (
            <Alert severity="error" sx={{ mb: 1 }} onClose={actions.clearError}>
              {actions.error}
            </Alert>
          )}

          {data.items.length === 0 ? (
            <Box textAlign="center" py={4}>
              <Typography color="text.secondary">
                {hasFilter ? 'Nenhum gasto com esse filtro neste mês.' : 'Você ainda não tem gastos neste mês.'}
              </Typography>
            </Box>
          ) : (
            <Stack component="ul" spacing={1} sx={{ listStyle: 'none', p: 0, m: 0 }} aria-label="Gastos do mês">
              {data.items.map(item => (
                <SpendingRow
                  key={item.key}
                  item={item}
                  categories={data.categories}
                  classifying={classifyingKey === item.key}
                  onEdit={openDialog}
                  onClassify={classify}
                />
              ))}
            </Stack>
          )}

          {loadMoreError && (
            <Alert severity="error" sx={{ mt: 2 }}>
              {loadMoreError}
            </Alert>
          )}

          {(hasMore || loadMoreError) && (
            <Box display="flex" justifyContent="center" mt={2}>
              <Button variant="outlined" onClick={loadMore} disabled={loadingMore}>
                {loadingMore ? 'Carregando…' : loadMoreError ? 'Tentar novamente' : 'Carregar mais'}
              </Button>
            </Box>
          )}
        </>
      )}
      <SpendingExpenseDialog
        open={editing !== undefined}
        item={editing ?? null}
        categories={knownCategories.current}
        busy={actions.submitting}
        error={actions.error}
        onClose={() => setEditing(undefined)}
        onSave={save}
        onDelete={remove}
      />
    </DespesasThemeScope>
  );
};

export default MySpending;
