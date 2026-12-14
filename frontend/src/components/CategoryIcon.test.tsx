import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import type { SpendingCategoryFilter } from '../types/spending';
import { CATEGORY_STYLE, categoryStyleOf } from '../utils/spendingCategories';
import CategoryIcon from './CategoryIcon';

const KEYS: SpendingCategoryFilter[] = ['food', 'housing', 'transport', 'health', 'leisure', 'other', 'none'];

describe('CATEGORY_STYLE', () => {
  it('has an icon and a tone for the six categories and for "none", and nothing else', () => {
    expect(Object.keys(CATEGORY_STYLE).sort()).toEqual([...KEYS].sort());
    for (const key of KEYS) {
      expect(CATEGORY_STYLE[key].Icon).toBeTruthy();
      expect(CATEGORY_STYLE[key].tone).toBeTruthy();
    }
  });

  it('gives every real category a distinct icon and tone, and the neutral look only to "none"', () => {
    const real = KEYS.filter(key => key !== 'none');
    expect(new Set(real.map(key => CATEGORY_STYLE[key].Icon)).size).toBe(real.length);
    expect(new Set(real.map(key => CATEGORY_STYLE[key].tone)).size).toBe(real.length);
    expect(real.some(key => CATEGORY_STYLE[key].tone === 'neutral')).toBe(false);
    expect(CATEGORY_STYLE.none.tone).toBe('neutral');
  });

  it('treats a missing category as "none"', () => {
    expect(categoryStyleOf(null)).toBe(CATEGORY_STYLE.none);
    expect(categoryStyleOf('food')).toBe(CATEGORY_STYLE.food);
  });
});

describe('CategoryIcon', () => {
  it('names the category for a screen reader, so the color is never the only cue', () => {
    render(<CategoryIcon category="food" label="Alimentação" />);

    const icon = screen.getByLabelText('Alimentação');
    expect(icon).toHaveAttribute('role', 'img');
    expect(icon).toHaveAttribute('data-category', 'food');
    expect(icon.querySelector('svg')).not.toBeNull();
  });

  it('shows the dashed "?" circle with its name when there is no category', () => {
    const { rerender } = render(<CategoryIcon category={null} label="Categoria não informada" />);
    const icon = screen.getByLabelText('Categoria não informada');
    expect(icon).toHaveAttribute('data-category', 'none');
    expect(icon).toHaveStyle({ borderStyle: 'dashed' });

    rerender(<CategoryIcon category="none" label="Categoria não informada" />);
    expect(screen.getByLabelText('Categoria não informada')).toHaveAttribute('data-category', 'none');
  });

  it('fills a real category with color and no dashed border', () => {
    render(<CategoryIcon category="housing" label="Moradia" />);

    expect(screen.getByLabelText('Moradia')).not.toHaveStyle({ borderStyle: 'dashed' });
  });

  it('hides itself from assistive technology when the name is already written next to it', () => {
    render(<CategoryIcon category="health" label="Saúde" decorative />);

    expect(screen.queryByLabelText('Saúde')).not.toBeInTheDocument();
    expect(screen.queryByRole('img')).not.toBeInTheDocument();
  });
});
