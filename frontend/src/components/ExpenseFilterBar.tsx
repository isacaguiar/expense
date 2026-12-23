import React from 'react';
import { Autocomplete, Box, MenuItem, TextField } from '@mui/material';
import SearchOutlinedIcon from '@mui/icons-material/SearchOutlined';
import type { ExpenseFilterControls } from '../hooks/useExpenseFilters';
import type { FilterOption } from '../utils/expenseFilters';
import type { ResponsibilityFilter } from '../utils/myShare';

// O projeto não configura o locale do MUI; sem estes textos o Autocomplete
// aparece em inglês ("No options", "Clear").
const AUTOCOMPLETE_TEXTS = {
  noOptionsText: 'Nenhuma opção',
  clearText: 'Limpar',
  openText: 'Abrir',
  closeText: 'Fechar'
};

type PersonFilterProps = {
  label: string;
  options: FilterOption[];
  selected: FilterOption[];
  onChange: (keys: string[]) => void;
};

// Select múltiplo de pessoas, igual para Credor e Devedores.
const PersonFilter: React.FC<PersonFilterProps> = ({ label, options, selected, onChange }) => (
  <Autocomplete
    multiple
    size="small"
    limitTags={1}
    disableCloseOnSelect
    {...AUTOCOMPLETE_TEXTS}
    options={options}
    value={selected}
    getOptionLabel={option => option.name}
    isOptionEqualToValue={(option, value) => option.key === value.key}
    onChange={(_, values) => onChange(values.map(value => value.key))}
    renderInput={params => <TextField {...params} label={label} />}
    sx={{ minWidth: 0 }}
  />
);

type Option<T extends string> = { value: T; label: string };

type ChoiceFilterProps<T extends string> = {
  label: string;
  value: T;
  options: ReadonlyArray<Option<T>>;
  onChange: (value: T) => void;
};

// Lista suspensa de escolha única (Tipo, Status, Responsabilidade).
const ChoiceFilter = <T extends string>({ label, value, options, onChange }: ChoiceFilterProps<T>) => (
  <TextField
    select
    size="small"
    label={label}
    value={value}
    onChange={e => onChange(e.target.value as T)}
    sx={{ minWidth: 0 }}
  >
    {options.map(option => (
      <MenuItem key={option.value} value={option.value}>
        {option.label}
      </MenuItem>
    ))}
  </TextField>
);

const TYPE_OPTIONS = [
  { value: 'all', label: 'Todos' },
  { value: 'fixed', label: 'Fixas' },
  { value: 'variable', label: 'Variáveis' }
] as const;

const STATUS_OPTIONS = [
  { value: 'all', label: 'Todos' },
  { value: 'paid', label: 'Pagas' },
  { value: 'pending', label: 'Pendentes' }
] as const;

const RESPONSIBILITY_OPTIONS = [
  { value: 'all', label: 'Todas' },
  { value: 'mine', label: 'Minhas' },
  { value: 'others', label: 'Quem você paga' }
] as const;

type ExpenseFilterBarProps = {
  filters: ExpenseFilterControls;
  /** Ausente = sem o campo "Responsabilidade" (Pagamentos, Visão do grupo). */
  responsibility?: { value: ResponsibilityFilter; onChange: (value: ResponsibilityFilter) => void };
};

/**
 * Busca e filtros da lista de despesas (credor, devedores, tipo, status), os mesmos
 * em Despesas e em Pagamentos. Só desenha e repassa os `onChange` ao estado de
 * `useExpenseFilters`; quem filtra é `utils/expenseFilters.ts` (e `utils/myShare.ts`
 * para a responsabilidade). docs/feature/concluidas/202612/20261223-despesas-resumo-e-minha-parte/plan.md §2
 */
const ExpenseFilterBar: React.FC<ExpenseFilterBarProps> = ({ filters, responsibility }) => (
  <Box
    display="grid"
    gap={2}
    mb={3}
    sx={{ gridTemplateColumns: { xs: 'repeat(2, minmax(0, 1fr))', sm: 'repeat(3, minmax(0, 1fr))' } }}
  >
    <TextField
      label="Buscar despesa"
      value={filters.search}
      onChange={e => filters.setSearch(e.target.value)}
      size="small"
      sx={{ gridColumn: { xs: '1 / -1', sm: 'auto' }, minWidth: 0 }}
      InputProps={{
        startAdornment: <SearchOutlinedIcon fontSize="small" sx={{ color: 'text.secondary', mr: 1 }} />
      }}
    />
    <PersonFilter
      label="Credor"
      options={filters.creditorOptions}
      selected={filters.selectedCreditors}
      onChange={filters.setCreditorKeys}
    />
    <PersonFilter
      label="Devedores"
      options={filters.debtorOptions}
      selected={filters.selectedDebtors}
      onChange={filters.setDebtorKeys}
    />
    {responsibility && (
      <ChoiceFilter
        label="Responsabilidade"
        value={responsibility.value}
        options={RESPONSIBILITY_OPTIONS}
        onChange={responsibility.onChange}
      />
    )}
    <ChoiceFilter label="Tipo" value={filters.typeFilter} options={TYPE_OPTIONS} onChange={filters.setTypeFilter} />
    <ChoiceFilter
      label="Status"
      value={filters.statusFilter}
      options={STATUS_OPTIONS}
      onChange={filters.setStatusFilter}
    />
  </Box>
);

export default ExpenseFilterBar;
