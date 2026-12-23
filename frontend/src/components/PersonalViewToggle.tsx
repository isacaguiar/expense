import React from 'react';
import { Box, ToggleButton, ToggleButtonGroup, Typography } from '@mui/material';
import type { PersonalView } from '../hooks/usePersonalView';

type PersonalViewToggleProps = {
  view: PersonalView;
  onChange: (view: PersonalView) => void;
  // Falso enquanto o vínculo "quem paga por quem" não carregou: o seletor fica desabilitado.
  isAvailable: boolean;
  // Para caber no cabeçalho do resumo: sem ocupar a largura toda e sem a legenda.
  compact?: boolean;
};

/**
 * Seletor "Minha visão" / "Visão do grupo". O estado sai também em texto (não só em cor) e cada botão
 * traz `aria-pressed`. Usado por Despesas e Pagamentos
 * (docs/feature/concluidas/202612/20261222-visao-financeira-personalizada/plan.md §3).
 */
const PersonalViewToggle: React.FC<PersonalViewToggleProps> = ({ view, onChange, isAvailable, compact = false }) => (
  <Box mb={compact ? 0 : 2}>
    <ToggleButtonGroup
      exclusive
      fullWidth={!compact}
      size="small"
      color="primary"
      value={view}
      disabled={!isAvailable}
      aria-label="Escolher a visão"
      onChange={(_, next: PersonalView | null) => {
        if (next) onChange(next);
      }}
    >
      <ToggleButton value="mine">Minha visão</ToggleButton>
      <ToggleButton value="group">Visão do grupo</ToggleButton>
    </ToggleButtonGroup>
    {!compact && (
      <Typography variant="caption" color="text.secondary" component="p" sx={{ mt: 0.5 }}>
        {view === 'mine' ? 'Seus valores e os de quem você paga' : 'Valores de todos os membros'}
      </Typography>
    )}
  </Box>
);

export default PersonalViewToggle;
