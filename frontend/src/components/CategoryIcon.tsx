import React from 'react';
import { Box } from '@mui/material';
import { alpha, type Theme } from '@mui/material/styles';
import type { SpendingCategoryFilter } from '../types/spending';
import { categoryStyleOf } from '../utils/spendingCategories';

type CategoryIconProps = {
  /** `null` ou `none`: sem categoria (círculo tracejado com "?"). */
  category: SpendingCategoryFilter | null;
  /** Nome da categoria, lido por leitor de tela. */
  label: string;
  /** `true` quando o nome já está escrito ao lado ou no botão que envolve o ícone. */
  decorative?: boolean;
  size?: number;
};

const toneColor = (theme: Theme, tone: string, shade: 'main' | 'strength'): string => {
  if (tone === 'neutral') return theme.palette.text.secondary;
  const palette = theme.palette[tone as 'primary'];
  if (shade === 'main') return palette.main;
  return theme.palette.mode === 'dark' ? palette.light : palette.dark;
};

/**
 * O ícone de uma categoria dentro de um círculo colorido (ou tracejado, quando não há categoria). O nome vem
 * sempre por `aria-label` ou pelo texto vizinho (`decorative`): nenhuma informação depende só da cor.
 *
 * docs/feature/20261211-meus-gastos-extrato-e-por-categoria/plan.md §6
 */
const CategoryIcon: React.FC<CategoryIconProps> = ({ category, label, decorative = false, size = 30 }) => {
  const { Icon, tone } = categoryStyleOf(category);
  const none = tone === 'neutral';

  return (
    <Box
      component="span"
      role={decorative ? undefined : 'img'}
      aria-label={decorative ? undefined : label}
      aria-hidden={decorative ? true : undefined}
      data-category={category ?? 'none'}
      sx={theme => ({
        width: size,
        height: size,
        flex: 'none',
        borderRadius: '50%',
        display: 'inline-flex',
        alignItems: 'center',
        justifyContent: 'center',
        color: toneColor(theme, tone, 'strength'),
        bgcolor: none ? 'transparent' : alpha(toneColor(theme, tone, 'main'), 0.16),
        border: none ? `1px dashed ${theme.palette.divider}` : 'none'
      })}
    >
      <Icon sx={{ fontSize: Math.round(size * 0.6) }} aria-hidden />
    </Box>
  );
};

export default CategoryIcon;
