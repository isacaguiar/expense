import React from 'react';
import { Typography } from '@mui/material';
import DespesasThemeScope from '../theme/DespesasThemeScope';

/**
 * "Meus gastos" (`/meus-gastos`): o mês do usuário entre grupos e lançamentos privados. Nesta tarefa só a
 * casca (rota, menus e título do cabeçalho); o seletor de mês, os filtros, o total e a lista entram nas
 * tarefas seguintes da feature.
 *
 * docs/feature/20261206-controle-de-gastos-pessoais/plan.md §1.2
 */
const MySpending: React.FC = () => (
  <DespesasThemeScope>
    <Typography>Seus gastos do mês aparecem aqui.</Typography>
  </DespesasThemeScope>
);

export default MySpending;
