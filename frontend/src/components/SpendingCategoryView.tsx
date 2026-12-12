import React, { useState } from 'react';
import { Alert, Box, Button } from '@mui/material';
import type {
  ClassificationChoice,
  MySpending,
  SpendingCategoryFilter,
  SpendingCategoryKey,
  SpendingCategoryTotal,
  SpendingItem
} from '../types/spending';
import { formatMoney } from '../utils/money';
import SpendingCategorySection from './SpendingCategorySection';
import type { SpendingFilterChanges } from './SpendingFilters';

type SpendingCategoryViewProps = {
  /** A primeira página da consulta da tela: o total do mês, `by_category` e as categorias oferecidas. */
  data: MySpending;
  month: string;
  origin: string | undefined;
  /** Filtro de categoria da tela; com ele só existe a seção correspondente. */
  category: SpendingCategoryFilter | undefined;
  classifyingKey: string | null;
  onEdit: (item: SpendingItem) => void;
  onClassify: (item: SpendingItem, category: ClassificationChoice) => void;
  /** Muda os filtros da tela (a triagem aplica `categoria: 'none'`). */
  onChange: (changes: SpendingFilterChanges) => void;
  reloadSignal: number;
};

/** Do maior para o menor valor, com "Categoria não informada" sempre por último (a triagem fica ao final). */
const orderSections = (rows: SpendingCategoryTotal[]): SpendingCategoryTotal[] => [
  ...rows.filter(row => row.category !== 'none').sort((a, b) => b.total - a.total),
  ...rows.filter(row => row.category === 'none')
];

/** A seção de maior valor, que é a que abre sozinha (mesmo quando é "Categoria não informada"). */
const largestKey = (rows: SpendingCategoryTotal[]): SpendingCategoryFilter | null =>
  rows.reduce<SpendingCategoryTotal | null>((best, row) => (best === null || row.total > best.total ? row : best), null)
    ?.category ?? null;

/**
 * A visão "Por categoria": uma seção por categoria do mês (a proporção de cada uma é `total ÷ total do mês`),
 * a de maior valor já aberta, e, quando há gasto sem categoria, um aviso com o valor e o atalho "Classificar".
 * Quais seções estão abertas é estado local e volta ao início quando o mês ou um filtro muda.
 *
 * docs/feature/20261211-meus-gastos-extrato-e-por-categoria/plan.md §4
 */
const SpendingCategoryView: React.FC<SpendingCategoryViewProps> = ({
  data,
  month,
  origin,
  category,
  classifyingKey,
  onEdit,
  onClassify,
  onChange,
  reloadSignal
}) => {
  const rows = orderSections(data.by_category.filter(row => category === undefined || row.category === category));
  const initial = largestKey(rows);

  const queryKey = JSON.stringify([month, origin ?? null, category ?? null]);
  const [opened, setOpened] = useState<{ queryKey: string; keys: Set<SpendingCategoryFilter> | null }>({
    queryKey,
    keys: null
  });
  // Mudou a consulta: o que o usuário abriu ou fechou não vale mais, e a de maior valor abre de novo.
  const openKeys: Set<SpendingCategoryFilter> =
    opened.queryKey === queryKey && opened.keys !== null ? opened.keys : new Set(initial ? [initial] : []);

  const toggle = (key: SpendingCategoryFilter) => {
    const next = new Set(openKeys);
    if (next.has(key)) next.delete(key);
    else next.add(key);
    setOpened({ queryKey, keys: next });
  };

  const uncategorized = data.by_category.find(row => row.category === 'none');
  const showTriage = uncategorized !== undefined && uncategorized.total > 0 && category !== 'none';

  return (
    <Box>
      {showTriage && (
        <Alert
          severity="info"
          sx={{ mb: 1.5 }}
          action={
            <Button color="inherit" size="small" onClick={() => onChange({ categoria: 'none' })}>
              Classificar
            </Button>
          }
        >
          {`${formatMoney(uncategorized.total)} sem categoria`}
        </Alert>
      )}
      {rows.map(row => (
        <SpendingCategorySection
          key={row.category}
          row={row}
          month={month}
          origin={origin}
          share={data.total > 0 ? row.total / data.total : 0}
          open={openKeys.has(row.category)}
          onToggle={() => toggle(row.category)}
          categories={data.categories}
          classifyingKey={classifyingKey}
          onEdit={onEdit}
          onClassify={onClassify}
          reloadSignal={reloadSignal}
        />
      ))}
    </Box>
  );
};

export default SpendingCategoryView;
