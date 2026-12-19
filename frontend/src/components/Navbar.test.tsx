import { render, screen } from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';
import { describe, expect, it } from 'vitest';
import Navbar from './Navbar';

const renderNavbar = () =>
  render(
    <MemoryRouter>
      <Navbar />
    </MemoryRouter>
  );

describe('Navbar', () => {
  it('leva "Despesas" para /expenses, que agora reúne os totais e a lista', () => {
    renderNavbar();

    expect(screen.getByRole('link', { name: 'Despesas' })).toHaveAttribute('href', '/expenses');
  });

  it('não oferece mais o link "Resumo" para /summary (a Home foi absorvida pela Despesas)', () => {
    renderNavbar();

    expect(screen.queryByRole('link', { name: 'Resumo' })).not.toBeInTheDocument();
    expect(document.querySelector('a[href="/summary"]')).toBeNull();
  });
});
