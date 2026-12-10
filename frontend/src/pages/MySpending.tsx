import React from 'react';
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
import { useMySpending } from '../hooks/useMySpending';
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
import type { SpendingOrigin } from '../types/spending';

const formatMoney = (value: number): string =>
  `R$ ${value.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;

const originValue = (origin: SpendingOrigin): string =>
  origin.type === 'personal' ? 'personal' : `group:${origin.group_id}`;

/**
 * "Meus gastos" (`/meus-gastos`): o mês do usuário entre as cotas dos grupos e os lançamentos privados dele.
 * O mês e os filtros de origem e categoria moram na URL (`?mes=AAAA-MM&origem=…&categoria=…`), então
 * recarregar a página ou compartilhar o link mantém a seleção; valor inválido na URL vale como "mês atual" ou
 * "todas". O total do mês e os subtotais por categoria vêm prontos de `GET /api/me/spending` e cobrem o mês
 * inteiro, não só a página carregada. A lista dos itens e o diálogo de lançamento entram nas tarefas
 * seguintes da feature.
 *
 * docs/feature/20261206-controle-de-gastos-pessoais/plan.md §1.2
 */
const MySpending: React.FC = () => {
  const [searchParams, setSearchParams] = useSearchParams();

  const month = monthOrCurrent(searchParams.get('mes'));
  const origin = originOrUndefined(searchParams.get('origem'));
  const category = categoryOrUndefined(searchParams.get('categoria'));

  const { data, loading, error, reload } = useMySpending({ month, origin, category });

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
          <MenuItem value="none">Sem categoria</MenuItem>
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
    </DespesasThemeScope>
  );
};

export default MySpending;
