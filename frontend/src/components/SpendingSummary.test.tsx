import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import type { SpendingCategoryTotal } from '../types/spending';
import SpendingSummary from './SpendingSummary';

const rows: SpendingCategoryTotal[] = [
  { category: 'housing', label: 'Moradia', total: 240 },
  { category: 'food', label: 'Alimentação', total: 160 },
  { category: 'none', label: 'Categoria não informada', total: 143.4 }
];

describe('SpendingSummary', () => {
  it('shows the total of the month from the API in the usual test id', () => {
    render(<SpendingSummary total={643.4} byCategory={rows} />);

    expect(screen.getByText('Total do mês')).toBeInTheDocument();
    expect(screen.getByTestId('spending-total')).toHaveTextContent('R$ 643,40');
  });

  it('uses the total of the API even when the categories add up to a few cents less', () => {
    render(<SpendingSummary total={543.41} byCategory={rows} />);

    expect(screen.getByTestId('spending-total')).toHaveTextContent('R$ 543,41');
  });

  it('draws one segment per category, proportional to its value, in the order received', () => {
    render(<SpendingSummary total={543.4} byCategory={rows} />);

    const bar = screen.getByRole('img');
    const segments = Array.from(bar.children) as HTMLElement[];
    expect(segments.map(segment => segment.dataset.testid)).toEqual([
      'summary-segment-housing',
      'summary-segment-food',
      'summary-segment-none'
    ]);
    expect(segments[0]).toHaveStyle({ flexGrow: '240' });
    expect(segments[1]).toHaveStyle({ flexGrow: '160' });
    expect(segments[2]).toHaveStyle({ flexGrow: '143.4' });
  });

  it('describes the bar for a screen reader with every category and its value', () => {
    render(<SpendingSummary total={543.4} byCategory={rows} />);

    expect(screen.getByRole('img')).toHaveAttribute(
      'aria-label',
      'Totais por categoria: Moradia R$ 240,00, Alimentação R$ 160,00, Categoria não informada R$ 143,40'
    );
  });

  it('also writes each category and value in a visible legend, never only colors', () => {
    render(<SpendingSummary total={543.4} byCategory={rows} />);

    expect(screen.getByText('Moradia: R$ 240,00')).toBeInTheDocument();
    expect(screen.getByText('Alimentação: R$ 160,00')).toBeInTheDocument();
    expect(screen.getByText('Categoria não informada: R$ 143,40')).toBeInTheDocument();
  });

  it('keeps the visible legend out of the accessibility tree, since the bar already carries the same summary', () => {
    render(<SpendingSummary total={543.4} byCategory={rows} />);

    expect(screen.getByText('Moradia: R$ 240,00').closest('[aria-hidden="true"]')).not.toBeNull();
    expect(screen.getByRole('img')).not.toHaveAttribute('aria-hidden');
  });

  it('does not draw a segment for a category with a zero or negative total, but still lists it', () => {
    render(
      <SpendingSummary
        total={100}
        byCategory={[
          { category: 'food', label: 'Alimentação', total: 100 },
          { category: 'health', label: 'Saúde', total: 0 }
        ]}
      />
    );

    expect(screen.queryByTestId('summary-segment-health')).not.toBeInTheDocument();
    expect(screen.getByTestId('summary-segment-food')).toBeInTheDocument();
    expect(screen.getByText('Saúde: R$ 0,00')).toBeInTheDocument();
  });

  it('shows only the total, with no bar and no legend, when there is no category subtotal', () => {
    render(<SpendingSummary total={0} byCategory={[]} />);

    expect(screen.getByTestId('spending-total')).toHaveTextContent('R$ 0,00');
    expect(screen.queryByRole('img')).not.toBeInTheDocument();
    expect(screen.queryByText(/: R\$/)).not.toBeInTheDocument();
  });

  it('draws no bar when every subtotal is zero', () => {
    render(<SpendingSummary total={0} byCategory={[{ category: 'none', label: 'Categoria não informada', total: 0 }]} />);

    expect(screen.queryByRole('img')).not.toBeInTheDocument();
  });
});
