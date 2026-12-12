import React, { useState } from 'react';
import { Box, Button, Chip, Menu, MenuItem, Typography } from '@mui/material';
import ArrowDropDownIcon from '@mui/icons-material/ArrowDropDown';
import type { SpendingCategoryFilter, SpendingCategoryOption, SpendingOrigin } from '../types/spending';

/** As mudanças de filtro que a tela aplica à URL; `undefined` tira o parâmetro. */
export type SpendingFilterChanges = { origem?: string | undefined; categoria?: string | undefined };

type SpendingFiltersProps = {
  /** As origens que o mês tem; a selecionada que não estiver aqui é acrescentada. */
  origins: SpendingOrigin[];
  categories: SpendingCategoryOption[];
  /** Origem selecionada (`personal` ou `group:N`), se houver. */
  origin: string | undefined;
  category: SpendingCategoryFilter | undefined;
  onChange: (changes: SpendingFilterChanges) => void;
};

type OpenMenu = { kind: 'origem' | 'categoria'; anchor: HTMLElement } | null;

const originValue = (origin: SpendingOrigin): string =>
  origin.type === 'personal' ? 'personal' : `group:${origin.group_id}`;

/**
 * Os filtros de "Meus gastos" em uma linha: dois chips ("Origem" e "Categoria") que abrem um menu. Com filtro
 * ativo o chip passa a mostrar a escolha e ganha um `x` que limpa só aquele filtro; "Limpar filtros" e a frase
 * de aviso só existem com filtro. A tela segue dona da URL: este componente só emite `onChange`.
 *
 * docs/feature/20261211-meus-gastos-extrato-e-por-categoria/plan.md §2
 */
const SpendingFilters: React.FC<SpendingFiltersProps> = ({ origins, categories, origin, category, onChange }) => {
  const [menu, setMenu] = useState<OpenMenu>(null);

  // As origens do mês, mais a selecionada: o filtro nunca perde a opção escolhida, mesmo que o mês navegado
  // não tenha item nela.
  const originOptions = origins.map(item => ({ value: originValue(item), label: item.name }));
  if (origin && !originOptions.some(option => option.value === origin)) {
    originOptions.push({ value: origin, label: origin === 'personal' ? 'Pessoal' : 'Grupo sem gastos no mês' });
  }
  const categoryOptions = [...categories.map(option => ({ value: option.key as string, label: option.label })), { value: 'none', label: 'Categoria não informada' }];

  const originLabel = originOptions.find(option => option.value === origin)?.label;
  const categoryLabel = categoryOptions.find(option => option.value === category)?.label;
  const hasFilter = origin !== undefined || category !== undefined;

  const open = (kind: 'origem' | 'categoria') => (event: React.MouseEvent<HTMLElement>) =>
    setMenu({ kind, anchor: event.currentTarget });
  const choose = (kind: 'origem' | 'categoria', value: string | undefined) => {
    setMenu(null);
    onChange(kind === 'origem' ? { origem: value } : { categoria: value });
  };

  const options = menu?.kind === 'origem' ? originOptions : categoryOptions;
  const selected = menu?.kind === 'origem' ? origin : category;

  return (
    <Box sx={{ mb: 2 }}>
      <Box sx={{ display: 'flex', flexWrap: 'wrap', alignItems: 'center', gap: 1 }}>
        <Chip
          clickable
          variant={origin ? 'filled' : 'outlined'}
          color={origin ? 'primary' : 'default'}
          label={originLabel ? `Origem: ${originLabel}` : 'Origem'}
          aria-haspopup="menu"
          onClick={open('origem')}
          onDelete={origin ? () => choose('origem', undefined) : undefined}
          icon={origin ? undefined : <ArrowDropDownIcon />}
        />
        <Chip
          clickable
          variant={category ? 'filled' : 'outlined'}
          color={category ? 'primary' : 'default'}
          label={categoryLabel ? `Categoria: ${categoryLabel}` : 'Categoria'}
          aria-haspopup="menu"
          onClick={open('categoria')}
          onDelete={category ? () => choose('categoria', undefined) : undefined}
          icon={category ? undefined : <ArrowDropDownIcon />}
        />
        {hasFilter && <Button size="small" onClick={() => onChange({ origem: undefined, categoria: undefined })}>Limpar filtros</Button>}
      </Box>

      <Menu anchorEl={menu?.anchor ?? null} open={menu !== null} onClose={() => setMenu(null)}>
        <MenuItem selected={selected === undefined} onClick={() => menu && choose(menu.kind, undefined)}>
          Todas
        </MenuItem>
        {options.map(option => (
          <MenuItem key={option.value} selected={selected === option.value} onClick={() => menu && choose(menu.kind, option.value)}>
            {option.label}
          </MenuItem>
        ))}
      </Menu>

      {hasFilter && (
        <Typography variant="body2" color="text.secondary" sx={{ mt: 1 }}>
          Filtro ativo: os valores abaixo contam só o que passa nele.
        </Typography>
      )}
    </Box>
  );
};

export default SpendingFilters;
