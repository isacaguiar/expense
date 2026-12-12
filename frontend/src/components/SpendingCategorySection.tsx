import React, { useState } from 'react';
import { Alert, Box, Button, CircularProgress, Collapse, Typography } from '@mui/material';
import ExpandMoreIcon from '@mui/icons-material/ExpandMore';
import { useMySpending } from '../hooks/useMySpending';
import type {
  ClassificationChoice,
  SpendingCategoryKey,
  SpendingCategoryOption,
  SpendingCategoryTotal,
  SpendingItem
} from '../types/spending';
import { formatMoney } from '../utils/money';
import { categoryStyleOf } from '../utils/spendingCategories';
import CategoryIcon from './CategoryIcon';
import SpendingRow from './SpendingRow';

type SpendingCategorySectionProps = {
  /** O subtotal desta categoria no mês (de `by_category`). */
  row: SpendingCategoryTotal;
  month: string;
  /** Filtro de origem da tela; vale para os itens da seção. */
  origin: string | undefined;
  /** Largura da barra de proporção, de 0 a 1 (`total ÷ total do mês`). */
  share: number;
  open: boolean;
  onToggle: () => void;
  categories: SpendingCategoryOption[];
  classifyingKey: string | null;
  onEdit: (item: SpendingItem) => void;
  onClassify: (item: SpendingItem, category: ClassificationChoice) => void;
  /** Contador do dono da tela: muda a cada classificação, salvamento ou exclusão. */
  reloadSignal: number;
};

type SectionItemsProps = Pick<
  SpendingCategorySectionProps,
  'row' | 'month' | 'origin' | 'categories' | 'classifyingKey' | 'onEdit' | 'onClassify' | 'reloadSignal'
>;

/** Os itens da seção: só existe (e só consulta a API) depois da primeira abertura. */
const SectionItems: React.FC<SectionItemsProps> = ({
  row,
  month,
  origin,
  categories,
  classifyingKey,
  onEdit,
  onClassify,
  reloadSignal
}) => {
  const { data, loading, loadingMore, error, loadMoreError, hasMore, reload, loadMore } = useMySpending(
    { month, origin, category: row.category },
    reloadSignal
  );

  if (loading) {
    return (
      <Box display="flex" justifyContent="center" py={2}>
        <CircularProgress size={24} aria-label={`Carregando ${row.label}`} />
      </Box>
    );
  }

  if (error) {
    return (
      <Alert
        severity="error"
        sx={{ my: 1 }}
        action={
          <Button color="inherit" size="small" onClick={reload}>
            Tentar novamente
          </Button>
        }
      >
        {error}
      </Alert>
    );
  }

  return (
    <>
      <Box component="ul" sx={{ listStyle: 'none', p: 0, m: 0 }}>
        {(data?.items ?? []).map(item => (
          <SpendingRow
            key={item.key}
            item={item}
            categories={categories}
            classifying={classifyingKey === item.key}
            onEdit={onEdit}
            onClassify={onClassify}
            showDate
          />
        ))}
      </Box>
      {loadMoreError && (
        <Alert severity="error" sx={{ my: 1 }}>
          {loadMoreError}
        </Alert>
      )}
      {hasMore && (
        <Box display="flex" justifyContent="center" py={1}>
          <Button onClick={loadMore} disabled={loadingMore}>
            {loadingMore ? 'Carregando…' : loadMoreError ? 'Tentar novamente' : 'Carregar mais'}
          </Button>
        </Box>
      )}
    </>
  );
};

/**
 * Uma categoria da visão "Por categoria": cabeçalho (ícone, nome, subtotal e barra de proporção) que abre e
 * fecha, e os itens dela. Os itens só são pedidos à API na primeira abertura e ficam montados depois disso,
 * então fechar e reabrir não refaz a consulta; mudar `reloadSignal` refaz a de quem já abriu.
 *
 * docs/feature/20261211-meus-gastos-extrato-e-por-categoria/plan.md §4
 */
const SpendingCategorySection: React.FC<SpendingCategorySectionProps> = props => {
  const { row, share, open, onToggle } = props;
  const [everOpened, setEverOpened] = useState(open);
  if (open && !everOpened) setEverOpened(true);

  const { tone } = categoryStyleOf(row.category);
  const regionId = `spending-section-${row.category}`;

  return (
    <Box component="section" sx={{ borderTop: 1, borderColor: 'divider' }}>
      <Box
        component="button"
        type="button"
        onClick={onToggle}
        aria-expanded={open}
        aria-controls={regionId}
        sx={{
          all: 'unset',
          boxSizing: 'border-box',
          width: '100%',
          cursor: 'pointer',
          py: 1.25,
          display: 'grid',
          gridTemplateColumns: 'auto 1fr auto auto',
          alignItems: 'center',
          columnGap: 1.5,
          '&:focus-visible': { outline: 2, outlineStyle: 'solid', outlineColor: 'primary.main' }
        }}
      >
        <CategoryIcon category={row.category} label={row.label} decorative />
        <Box minWidth={0}>
          <Typography variant="body1" noWrap>
            {row.label}
          </Typography>
          <Box sx={{ height: 4, borderRadius: 2, bgcolor: 'action.hover', mt: 0.5, overflow: 'hidden' }}>
            <Box
              data-testid={`section-bar-${row.category}`}
              sx={theme => ({
                height: '100%',
                width: `${Math.max(0, Math.min(1, share)) * 100}%`,
                bgcolor: tone === 'neutral' ? theme.palette.grey[400] : theme.palette[tone].main
              })}
            />
          </Box>
        </Box>
        <Typography variant="body1" fontWeight={500} sx={{ whiteSpace: 'nowrap' }}>
          {formatMoney(row.total)}
        </Typography>
        <ExpandMoreIcon
          aria-hidden
          sx={{ transition: 'transform 150ms', transform: open ? 'rotate(180deg)' : 'none', color: 'text.secondary' }}
        />
      </Box>
      <Collapse in={open}>
        <div id={regionId}>{everOpened && <SectionItems {...props} />}</div>
      </Collapse>
    </Box>
  );
};

export default SpendingCategorySection;
