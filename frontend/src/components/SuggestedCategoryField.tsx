import React from 'react';
import { ListItemIcon, ListItemText, MenuItem, TextField } from '@mui/material';
import type { SpendingCategoryKey } from '../types/spending';
import { SPENDING_CATEGORY_OPTIONS } from '../utils/spendingCategories';
import CategoryIcon from './CategoryIcon';

type SuggestedCategoryFieldProps = {
  /** `''` = sem sugestão. */
  value: SpendingCategoryKey | '';
  onChange: (value: SpendingCategoryKey | '') => void;
  disabled?: boolean;
};

/**
 * Seletor opcional da categoria sugerida da despesa do grupo, usado no cadastro e na edição. É só um ponto de
 * partida: cada participante pode trocar a sua em "Meus gastos". Vazio vale "Sem sugestão".
 *
 * docs/feature/20261211-categoria-sugerida-da-despesa/plan.md §5
 */
const SuggestedCategoryField: React.FC<SuggestedCategoryFieldProps> = ({ value, onChange, disabled = false }) => (
  <TextField
    label="Categoria (sugerida)"
    select
    fullWidth
    disabled={disabled}
    value={value}
    onChange={event => onChange(event.target.value as SpendingCategoryKey | '')}
    helperText="Sugestão para os participantes em Meus gastos. Cada um pode trocar a sua."
    SelectProps={{ displayEmpty: true }}
    InputLabelProps={{ shrink: true }}
  >
    <MenuItem value="">Sem sugestão</MenuItem>
    {SPENDING_CATEGORY_OPTIONS.map(option => (
      <MenuItem key={option.key} value={option.key}>
        <ListItemIcon>
          <CategoryIcon category={option.key} label={option.label} decorative size={26} />
        </ListItemIcon>
        <ListItemText primary={option.label} />
      </MenuItem>
    ))}
  </TextField>
);

export default SuggestedCategoryField;
