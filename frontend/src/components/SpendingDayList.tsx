import React, { useMemo } from 'react';
import { Box, Typography } from '@mui/material';
import { visuallyHidden } from '@mui/utils';
import type { ClassificationChoice, SpendingCategoryKey, SpendingCategoryOption, SpendingItem } from '../types/spending';
import { formatShortDate } from '../utils/dates';
import { formatMoney } from '../utils/money';
import { groupByDay } from '../utils/spendingGroups';
import SpendingRow from './SpendingRow';

type SpendingDayListProps = {
  items: SpendingItem[];
  /** Há mais páginas: o último dia pode vir partido e fica sem subtotal até completar. */
  hasMore: boolean;
  categories: SpendingCategoryOption[];
  /** A chave do item cuja categoria está sendo gravada, se houver. */
  classifyingKey: string | null;
  onEdit: (item: SpendingItem) => void;
  onClassify: (item: SpendingItem, category: ClassificationChoice) => void;
};

/**
 * A lista de "Meus gastos" agrupada por dia, do mais novo ao mais velho: cada dia tem um título (a data curta),
 * o subtotal e as linhas compactas dele. O subtotal só aparece quando o dia está completo (`groupByDay`); um dia
 * ainda cortado pela paginação mostra um traço, nunca um número parcial.
 *
 * docs/feature/20261211-meus-gastos-extrato-e-por-categoria/plan.md §3
 */
const SpendingDayList: React.FC<SpendingDayListProps> = ({ items, hasMore, categories, classifyingKey, onEdit, onClassify }) => {
  const days = useMemo(() => groupByDay(items, hasMore), [items, hasMore]);

  return (
    <Box role="group" aria-label="Gastos do mês">
      {days.map(day => {
        const headingId = `spending-day-${day.date}`;
        return (
          <Box component="section" key={day.date} aria-labelledby={headingId} sx={{ mb: 1.5 }}>
            <Box display="flex" justifyContent="space-between" alignItems="baseline" sx={{ px: 0.5, pb: 0.5 }}>
              <Typography id={headingId} variant="overline" component="h3" color="text.secondary" sx={{ lineHeight: 1.6 }}>
                {formatShortDate(day.date)}
              </Typography>
              <Typography variant="caption" color="text.secondary" data-testid={`day-subtotal-${day.date}`}>
                {day.subtotal === null ? (
                  <>
                    <span aria-hidden>—</span>
                    <span style={visuallyHidden}>Subtotal do dia ainda não disponível</span>
                  </>
                ) : (
                  <>
                    <span style={visuallyHidden}>Subtotal do dia: </span>
                    {formatMoney(day.subtotal)}
                  </>
                )}
              </Typography>
            </Box>
            <Box component="ul" sx={{ listStyle: 'none', p: 0, m: 0 }}>
              {day.items.map(item => (
                <SpendingRow
                  key={item.key}
                  item={item}
                  categories={categories}
                  classifying={classifyingKey === item.key}
                  onEdit={onEdit}
                  onClassify={onClassify}
                />
              ))}
            </Box>
          </Box>
        );
      })}
    </Box>
  );
};

export default SpendingDayList;
