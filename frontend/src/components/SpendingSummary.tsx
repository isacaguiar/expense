import React from 'react';
import { Box, Typography } from '@mui/material';
import type { Theme } from '@mui/material/styles';
import type { SpendingCategoryTotal } from '../types/spending';
import { formatMoney } from '../utils/money';
import { categoryStyleOf } from '../utils/spendingCategories';

type SpendingSummaryProps = {
  /** O total do mês que a API devolve (já com os filtros), nunca recalculado a partir da lista. */
  total: number;
  /** Subtotais por categoria, na ordem da API; cobrem o mês inteiro, não só a página carregada. */
  byCategory: SpendingCategoryTotal[];
};

const segmentColor = (theme: Theme, category: SpendingCategoryTotal['category']): string => {
  const { tone } = categoryStyleOf(category);
  return tone === 'neutral' ? theme.palette.grey[400] : theme.palette[tone].main;
};

/**
 * O topo de "Meus gastos": o total do mês e uma barra empilhada com um segmento por categoria, na largura
 * proporcional ao valor, mais uma legenda escrita (nenhuma categoria depende só da cor). A barra leva o resumo
 * em `aria-label` para leitor de tela; a legenda visível é a mesma informação e fica fora da árvore de
 * acessibilidade para não ser lida duas vezes. Segmento de valor zero ou negativo não é desenhado.
 *
 * docs/feature/20261211-meus-gastos-extrato-e-por-categoria/plan.md §2
 */
const SpendingSummary: React.FC<SpendingSummaryProps> = ({ total, byCategory }) => {
  const drawn = byCategory.filter(row => row.total > 0);

  return (
    <Box sx={{ mb: 2 }}>
      <Typography variant="body2" color="text.secondary">
        Total do mês
      </Typography>
      <Typography variant="h4" component="p" data-testid="spending-total">
        {formatMoney(total)}
      </Typography>

      {byCategory.length > 0 && (
        <>
          {drawn.length > 0 && (
            <Box
              role="img"
              aria-label={`Totais por categoria: ${byCategory.map(row => `${row.label} ${formatMoney(row.total)}`).join(', ')}`}
              sx={{ display: 'flex', gap: '2px', height: 8, borderRadius: 4, overflow: 'hidden', mt: 1.5 }}
            >
              {drawn.map(row => (
                <Box
                  key={row.category}
                  data-testid={`summary-segment-${row.category}`}
                  sx={theme => ({
                    flexGrow: row.total,
                    flexShrink: 1,
                    flexBasis: 0,
                    minWidth: 4,
                    bgcolor: segmentColor(theme, row.category)
                  })}
                />
              ))}
            </Box>
          )}
          <Box aria-hidden sx={{ display: 'flex', flexWrap: 'wrap', columnGap: 2, rowGap: 0.5, mt: 1 }}>
            {byCategory.map(row => (
              <Box key={row.category} component="span" sx={{ display: 'inline-flex', alignItems: 'center', gap: 0.75 }}>
                <Box
                  component="span"
                  sx={theme => ({ width: 8, height: 8, borderRadius: '50%', bgcolor: segmentColor(theme, row.category) })}
                />
                <Typography variant="caption" color="text.secondary">
                  {`${row.label}: ${formatMoney(row.total)}`}
                </Typography>
              </Box>
            ))}
          </Box>
        </>
      )}
    </Box>
  );
};

export default SpendingSummary;
