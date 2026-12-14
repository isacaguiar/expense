import { fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import axios from 'axios';
import { MemoryRouter, Route, Routes } from 'react-router-dom';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import MySpending from './MySpending';
import RouteTracker from '../analytics/RouteTracker';
import { initAnalytics } from '../analytics/consent';
import { trackEvent } from '../analytics/trackEvent';
import { mySpendingFixture, personalItemFixture, sharedItemFixture } from '../types/spending.fixtures';

vi.mock('axios');

// Em desenvolvimento o `GA_MEASUREMENT_ID` é vazio e nada é medido: o ID fictício liga a medição só aqui.
vi.mock('../config', () => ({ GA_MEASUREMENT_ID: 'G-TESTE123', API_BASE_URL: 'http://localhost:8000' }));

// O `trackEvent` real continua valendo para quem o chamar; aqui ele só é observado.
vi.mock('../analytics/trackEvent', () => ({ trackEvent: vi.fn() }));

/** Tudo que o app mandou ao GA, como texto, para procurar o que nunca pode sair. */
const dataLayerText = (): string =>
  JSON.stringify((window.dataLayer ?? []).map(entry => Array.from(entry as IArguments)));

const measuredEvents = (): { name: string; params: Record<string, unknown> }[] =>
  (window.dataLayer ?? [])
    .map(entry => Array.from(entry as IArguments))
    .filter(args => args[0] === 'event')
    .map(args => ({ name: args[1] as string, params: (args[2] ?? {}) as Record<string, unknown> }));

/**
 * Valores que identificam o dado financeiro do usuário nesta tela: se algum aparecer no que vai ao Google,
 * é vazamento. Descrições, valores, ids, categorias, mês e filtros da URL.
 */
const FORBIDDEN = [
  'Padaria',
  'Mercado',
  'Churrasco',
  '12,50',
  '12.5',
  '777',
  'personal-expenses',
  'classifications',
  'housing',
  'food',
  '2026-11',
  'mes=',
  'origem',
  'categoria',
  'group:1',
  'visao',
  'Categoria não informada',
  'none'
];

describe('MySpending analytics (TASK-726)', () => {
  beforeEach(() => {
    vi.useFakeTimers({ toFake: ['Date'] });
    vi.setSystemTime(new Date(2026, 11, 15, 12));
    window.dataLayer = [];
    window.SCD_GA_LOADED = false;
    document.cookie = 'scd_consent=granted; Path=/';
    initAnalytics();
    vi.mocked(trackEvent).mockReset();
    vi.mocked(axios.get).mockReset();
    vi.mocked(axios.post).mockReset();
    vi.mocked(axios.put).mockReset();
    vi.mocked(axios.delete).mockReset();
    vi.mocked(axios.get).mockResolvedValue({
      data: mySpendingFixture({
        items: [
          personalItemFixture({ description: 'Churrasco', amount: 777 }),
          sharedItemFixture({ description: 'Mercado' })
        ]
      })
    });
    vi.spyOn(console, 'error').mockImplementation(() => {});
    localStorage.setItem('accessToken', 'token-de-teste');
  });

  afterEach(() => {
    vi.useRealTimers();
    localStorage.removeItem('accessToken');
    document.cookie = 'scd_consent=; Max-Age=0; Path=/';
    vi.restoreAllMocks();
  });

  it('measures only the screen, with the path alone, and nothing from the data or the URL filters', async () => {
    const user = userEvent.setup();
    vi.mocked(axios.post).mockResolvedValue({ data: personalItemFixture({ description: 'Padaria', amount: 12.5 }) });
    vi.mocked(axios.put).mockResolvedValue({ data: { expense_id: 10, category: 'housing', category_label: 'Moradia' } });
    vi.mocked(axios.delete).mockResolvedValue({ data: { message: 'ok' } });

    render(
      <MemoryRouter initialEntries={['/meus-gastos?mes=2026-11&origem=group:1&categoria=food']}>
        <RouteTracker />
        <Routes>
          <Route path="/meus-gastos" element={<MySpending />} />
        </Routes>
      </MemoryRouter>
    );
    await screen.findByTestId('spending-total');

    // Criar.
    await user.click(screen.getByRole('button', { name: 'Adicionar despesa' }));
    let dialog = await screen.findByRole('dialog');
    fireEvent.change(screen.getByLabelText(/^Descrição/), { target: { value: 'Padaria' } });
    fireEvent.change(screen.getByLabelText(/^Valor/), { target: { value: '12,50' } });
    await user.click(within(dialog).getByRole('button', { name: 'Salvar' }));
    await waitFor(() => expect(axios.post).toHaveBeenCalledTimes(1));
    await waitFor(() => expect(screen.queryByRole('dialog')).not.toBeInTheDocument());

    // Classificar.
    await user.click(await screen.findByRole('button', { name: 'Definir categoria de Mercado' }));
    await user.click(await screen.findByRole('menuitem', { name: 'Moradia' }));
    await waitFor(() => expect(axios.put).toHaveBeenCalledTimes(1));

    // Editar.
    await user.click(await screen.findByRole('button', { name: 'Editar Churrasco' }));
    dialog = await screen.findByRole('dialog');
    await user.click(within(dialog).getByRole('button', { name: 'Salvar' }));
    await waitFor(() => expect(axios.put).toHaveBeenCalledTimes(2));
    await waitFor(() => expect(screen.queryByRole('dialog')).not.toBeInTheDocument());

    // Excluir.
    await user.click(await screen.findByRole('button', { name: 'Editar Churrasco' }));
    dialog = await screen.findByRole('dialog');
    await user.click(within(dialog).getByRole('button', { name: 'Excluir' }));
    await user.click(within(dialog).getByRole('button', { name: 'Confirmar exclusão' }));
    await waitFor(() => expect(axios.delete).toHaveBeenCalledTimes(1));
    await waitFor(() => expect(screen.queryByRole('dialog')).not.toBeInTheDocument());

    // Uma medição só: a tela, pelo caminho. Mudar mês, filtro ou dado não gera outra.
    const events = measuredEvents();
    expect(events.map(event => event.name)).toEqual(['page_view']);
    expect(events[0].params.page_path).toBe('/app/meus-gastos');
    expect(String(events[0].params.page_location)).toMatch(/\/app\/meus-gastos$/);

    // Nenhuma ação da tela dispara evento de ação, e nada do dado financeiro chega ao dataLayer.
    expect(trackEvent).not.toHaveBeenCalled();
    const sent = dataLayerText();
    for (const value of FORBIDDEN) {
      expect(sent, `"${value}" não pode ir para o GA`).not.toContain(value);
    }
    expect(sent).not.toContain('?');
  });

  it('keeps the same single page_view when the view changes, sections open and the triage notice is used', async () => {
    const user = userEvent.setup();
    render(
      <MemoryRouter initialEntries={['/meus-gastos?visao=categoria']}>
        <RouteTracker />
        <Routes>
          <Route path="/meus-gastos" element={<MySpending />} />
        </Routes>
      </MemoryRouter>
    );
    await screen.findByText('R$ 100,00 sem categoria');

    // Abrir outra seção, voltar a "Por dia", alternar de novo e usar o atalho da triagem.
    await user.click(screen.getByRole('button', { name: /^Alimentação/ }));
    await waitFor(() => expect(vi.mocked(axios.get).mock.calls.length).toBeGreaterThanOrEqual(3));
    await user.click(screen.getByRole('button', { name: 'Por dia' }));
    await user.click(screen.getByRole('button', { name: 'Por categoria' }));
    await user.click(await screen.findByRole('button', { name: 'Classificar' }));
    // O filtro `none` entrou na consulta: o aviso de triagem some.
    await waitFor(() => expect(screen.queryByRole('button', { name: 'Classificar' })).not.toBeInTheDocument());

    const events = measuredEvents();
    expect(events.map(event => event.name)).toEqual(['page_view']);
    expect(events[0].params.page_path).toBe('/app/meus-gastos');
    expect(String(events[0].params.page_location)).toMatch(/\/app\/meus-gastos$/);
    expect(trackEvent).not.toHaveBeenCalled();
    const sent = dataLayerText();
    for (const value of FORBIDDEN) {
      expect(sent, `"${value}" não pode ir para o GA`).not.toContain(value);
    }
    expect(sent).not.toContain('?');
  });

  it('keeps the same single page_view when the month and the filters change', async () => {
    const user = userEvent.setup();
    render(
      <MemoryRouter initialEntries={['/meus-gastos']}>
        <RouteTracker />
        <Routes>
          <Route path="/meus-gastos" element={<MySpending />} />
        </Routes>
      </MemoryRouter>
    );
    await screen.findByTestId('spending-total');

    await user.click(screen.getByRole('button', { name: 'Mês anterior' }));
    await user.click(screen.getByRole('button', { name: 'Categoria' }));
    await user.click(await screen.findByRole('menuitem', { name: 'Categoria não informada' }));
    await waitFor(() => expect(axios.get).toHaveBeenCalledTimes(3));

    expect(measuredEvents().map(event => event.params.page_path)).toEqual(['/app/meus-gastos']);
    expect(dataLayerText()).not.toContain('2026-11');
    expect(dataLayerText()).not.toContain('none');
  });

  it('measures nothing at all without consent', async () => {
    document.cookie = 'scd_consent=; Max-Age=0; Path=/';
    window.dataLayer = [];
    initAnalytics();

    render(
      <MemoryRouter initialEntries={['/meus-gastos']}>
        <RouteTracker />
        <Routes>
          <Route path="/meus-gastos" element={<MySpending />} />
        </Routes>
      </MemoryRouter>
    );
    await screen.findByTestId('spending-total');

    expect(measuredEvents()).toEqual([]);
  });
});
