import { useState } from 'react';
import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it, vi } from 'vitest';
import type { SpendingCategoryKey } from '../types/spending';
import { CATEGORY_STYLE, SPENDING_CATEGORY_OPTIONS } from '../utils/spendingCategories';
import SuggestedCategoryField from './SuggestedCategoryField';

/** `SpendingCategory::all()` do backend (`backend/app/Support/SpendingCategory.php`), copiada de propósito. */
const BACKEND_CATEGORIES = [
  { key: 'food', label: 'Alimentação' },
  { key: 'housing', label: 'Moradia' },
  { key: 'transport', label: 'Transporte' },
  { key: 'health', label: 'Saúde' },
  { key: 'leisure', label: 'Lazer' },
  { key: 'other', label: 'Outros' }
];

describe('SPENDING_CATEGORY_OPTIONS', () => {
  it('has exactly the keys and labels of the backend list, in the same order', () => {
    expect(SPENDING_CATEGORY_OPTIONS).toEqual(BACKEND_CATEGORIES);
  });

  it('has a style for every option, so the icon never falls back to "none"', () => {
    for (const option of SPENDING_CATEGORY_OPTIONS) {
      expect(CATEGORY_STYLE[option.key]).toBeDefined();
      expect(CATEGORY_STYLE[option.key].tone).not.toBe('neutral');
    }
  });
});

function Harness({ onChange, initial = '' }: { onChange?: (value: SpendingCategoryKey | '') => void; initial?: SpendingCategoryKey | '' }) {
  const [value, setValue] = useState<SpendingCategoryKey | ''>(initial);
  return (
    <SuggestedCategoryField
      value={value}
      onChange={next => {
        setValue(next);
        onChange?.(next);
      }}
    />
  );
}

describe('SuggestedCategoryField', () => {
  it('is an optional field named "Categoria (sugerida)" that starts on "Sem sugestão" and explains itself', () => {
    render(<Harness />);

    const field = screen.getByRole('combobox', { name: /categoria \(sugerida\)/i });
    expect(field).toHaveTextContent('Sem sugestão');
    expect(field).not.toHaveAttribute('aria-required', 'true');
    expect(screen.getByText('Sugestão para os participantes em Meus gastos. Cada um pode trocar a sua.')).toBeInTheDocument();
  });

  it('lists "Sem sugestão" and the six categories by name', async () => {
    const user = userEvent.setup();
    render(<Harness />);

    await user.click(screen.getByRole('combobox', { name: /categoria \(sugerida\)/i }));

    const options = within(screen.getByRole('listbox')).getAllByRole('option');
    expect(options.map(option => option.textContent)).toEqual(['Sem sugestão', ...BACKEND_CATEGORIES.map(category => category.label)]);
  });

  it('reports the chosen key and shows it, and goes back to empty with "Sem sugestão"', async () => {
    const user = userEvent.setup();
    const onChange = vi.fn();
    render(<Harness onChange={onChange} />);

    await user.click(screen.getByRole('combobox', { name: /categoria \(sugerida\)/i }));
    await user.click(screen.getByRole('option', { name: 'Lazer' }));
    expect(onChange).toHaveBeenLastCalledWith('leisure');
    expect(screen.getByRole('combobox', { name: /categoria \(sugerida\)/i })).toHaveTextContent('Lazer');

    await user.click(screen.getByRole('combobox', { name: /categoria \(sugerida\)/i }));
    await user.click(screen.getByRole('option', { name: 'Sem sugestão' }));
    expect(onChange).toHaveBeenLastCalledWith('');
  });

  it('shows the current value when it opens already filled', () => {
    render(<Harness initial="housing" />);

    expect(screen.getByRole('combobox', { name: /categoria \(sugerida\)/i })).toHaveTextContent('Moradia');
  });
});
