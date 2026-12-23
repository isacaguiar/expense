import { screen } from '@testing-library/react';
import type userEvent from '@testing-library/user-event';

/** Escolhe uma opção numa das listas suspensas da barra de filtros. */
export const chooseFilter = async (
  user: ReturnType<typeof userEvent.setup>,
  field: 'Tipo' | 'Status' | 'Responsabilidade',
  option: string
): Promise<void> => {
  await user.click(screen.getByRole('combobox', { name: field }));
  await user.click(screen.getByRole('option', { name: option }));
};
