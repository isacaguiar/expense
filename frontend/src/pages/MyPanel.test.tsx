import { act, render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import axios from 'axios';
import { MemoryRouter, Route, Routes } from 'react-router-dom';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import MyPanel from './MyPanel';
import { groupListItemFixture } from '../types/group.fixtures';
import { myOverviewFixture, overviewGroupFixture } from '../types/overview.fixtures';
import type { GroupListItem } from '../types/group';
import type { MyOverview } from '../types/overview';

/**
 * Painel unificado (`/painel`), feature 20261214-painel-unificado-meus-grupos, plan §3.
 * Este arquivo cresce com as tasks da página: 826 (lista, busca, estados), 827 (overview com falha),
 * 828 (convites, "Meus gastos", "Novo grupo") e 829 (exclusão).
 */
vi.mock('axios');

// O tema de Despesas é aplicado pela página, não pelo shell: o marcador deixa o
// teste afirmar que os cartões estão dentro dele.
vi.mock('../theme/DespesasThemeScope', () => ({
  default: ({ children }: { children: React.ReactNode }) => <div data-testid="despesas-theme-scope">{children}</div>
}));

const group = (id: number, name: string, overrides: Partial<GroupListItem> = {}): GroupListItem =>
  groupListItemFixture({ id, name, ...overrides });

const overviewOf = (...entries: Array<[number, string, object?]>): MyOverview =>
  myOverviewFixture({
    groups: entries.map(([id, name, overrides]) => overviewGroupFixture({ group: { id, name }, ...overrides }))
  });

type Reply = () => Promise<unknown>;

/** Responde cada endpoint por URL, para o teste não depender da ordem em que a página dispara as chamadas. */
function mockApi(routes: { groups: Reply; overview: Reply; me?: Reply; invitations?: Reply }) {
  vi.mocked(axios.get).mockImplementation((url: string) => {
    if (url.endsWith('/api/groups')) return routes.groups() as Promise<never>;
    if (url.endsWith('/api/me/overview')) return routes.overview() as Promise<never>;
    if (url.endsWith('/api/me/invitations')) {
      return (routes.invitations ? routes.invitations() : Promise.resolve({ data: [] })) as Promise<never>;
    }
    if (url.endsWith('/api/me')) {
      return (routes.me ? routes.me() : Promise.resolve({ data: { id: 7, max_groups_per_user: 3 } })) as Promise<never>;
    }
    return Promise.reject(new Error(`URL inesperada: ${url}`));
  });
}

const ok = (data: unknown): Reply => () => Promise.resolve({ data });
const fails = (status: number): Reply => () => Promise.reject({ response: { status } });

function renderPanel() {
  render(
    <MemoryRouter initialEntries={['/painel']}>
      <Routes>
        <Route path="/painel" element={<MyPanel />} />
        <Route path="/" element={<div>Tela de login</div>} />
      </Routes>
    </MemoryRouter>
  );
  return { user: userEvent.setup() };
}

const cardNames = () => screen.getAllByRole('heading', { level: 3 }).map(heading => heading.textContent);
const settle = () => act(async () => new Promise(resolve => setTimeout(resolve, 0)));

describe('MyPanel', () => {
  beforeEach(() => {
    vi.mocked(axios.get).mockReset();
    vi.spyOn(console, 'error').mockImplementation(() => {});
    localStorage.setItem('accessToken', 'token-de-teste');
  });

  afterEach(() => {
    localStorage.removeItem('accessToken');
    vi.restoreAllMocks();
  });

  describe('carregamento', () => {
    it('shows a spinner and no card while the first load is running', () => {
      vi.mocked(axios.get).mockReturnValue(new Promise(() => {}));

      renderPanel();

      expect(screen.getByRole('progressbar')).toBeInTheDocument();
      expect(screen.queryByRole('heading', { level: 3 })).not.toBeInTheDocument();
      expect(screen.queryByText('Você ainda não participa de nenhum grupo.')).not.toBeInTheDocument();
    });

    it('keeps the spinner until the overview answers, even if the group list is already there', async () => {
      let resolveOverview: (value: unknown) => void = () => {};
      mockApi({
        groups: ok([group(1, 'Casa')]),
        overview: () => new Promise(resolve => (resolveOverview = resolve))
      });

      renderPanel();
      await waitFor(() => expect(axios.get).toHaveBeenCalledTimes(3));
      await settle();

      // Mostrar os cartões antes e deixar os números chegarem depois reordenaria a lista na frente do usuário.
      expect(screen.getByRole('progressbar')).toBeInTheDocument();
      expect(screen.queryByRole('heading', { level: 3 })).not.toBeInTheDocument();

      await act(async () => resolveOverview({ data: overviewOf([1, 'Casa']) }));

      expect(await screen.findByRole('heading', { level: 3, name: 'Casa' })).toBeInTheDocument();
      expect(screen.queryByRole('progressbar')).not.toBeInTheDocument();
    });

    it('keeps the spinner until the group list answers, even if the overview is already there', async () => {
      let resolveGroups: (value: unknown) => void = () => {};
      mockApi({
        groups: () => new Promise(resolve => (resolveGroups = resolve)),
        overview: ok(overviewOf([1, 'Casa']))
      });

      renderPanel();
      await waitFor(() => expect(axios.get).toHaveBeenCalledTimes(3));
      await settle();

      expect(screen.getByRole('progressbar')).toBeInTheDocument();
      expect(screen.queryByRole('heading', { level: 3 })).not.toBeInTheDocument();

      await act(async () => resolveGroups({ data: [group(1, 'Casa')] }));

      expect(await screen.findByRole('heading', { level: 3, name: 'Casa' })).toBeInTheDocument();
      expect(screen.queryByRole('progressbar')).not.toBeInTheDocument();
    });
  });

  describe('lista de cartões', () => {
    it('shows one GroupCard per group of /api/groups, inside the Despesas theme, under the "Meus grupos" section', async () => {
      mockApi({
        groups: ok([group(1, 'Casa'), group(2, 'Viagem')]),
        overview: ok(overviewOf([1, 'Casa'], [2, 'Viagem']))
      });

      renderPanel();

      const scope = await screen.findByTestId('despesas-theme-scope');
      await within(scope).findByRole('heading', { level: 3, name: 'Casa' });
      expect(within(scope).getByRole('heading', { level: 2, name: 'Meus grupos' })).toBeInTheDocument();
      expect(within(scope).getAllByRole('heading', { level: 3 })).toHaveLength(2);
      // O cartão de cada grupo é o `GroupCard`: o botão principal e o menu ⋮ vêm dele.
      expect(within(scope).getAllByRole('link', { name: 'Abrir despesas' })).toHaveLength(2);
      expect(screen.getByRole('button', { name: 'Ações do grupo Casa' })).toBeInTheDocument();
    });

    it('puts each group number from the overview in its own card', async () => {
      mockApi({
        groups: ok([group(1, 'Casa'), group(2, 'Viagem')]),
        overview: ok(
          overviewOf(
            [1, 'Casa', { owe: { total: 90, confirmed: 0, open: 90 }, receive: { total: 0, confirmed: 0, open: 0 } }],
            [2, 'Viagem', { owe: { total: 0, confirmed: 0, open: 0 }, receive: { total: 30, confirmed: 0, open: 30 } }]
          )
        )
      });

      renderPanel();
      await screen.findByRole('heading', { level: 3, name: 'Casa' });

      const [casa, viagem] = screen.getAllByRole('heading', { level: 3 }).map(heading => heading.closest('.MuiCard-root') as HTMLElement);
      expect(within(casa).getByTestId('total-owe')).toHaveTextContent('R$ 90,00');
      expect(within(viagem).getByTestId('total-receive')).toHaveTextContent('R$ 30,00');
    });

    it('lists every group of the user when the overview was cut at 50: the extra ones come last, with "—"', async () => {
      const name = (id: number) => `G${String(id).padStart(2, '0')}`;
      const sixty = Array.from({ length: 60 }, (_, index) => group(index + 1, name(index + 1)));
      const fifty = Array.from({ length: 50 }, (_, index): [number, string] => [index + 1, name(index + 1)]);
      mockApi({ groups: ok(sixty), overview: ok({ ...overviewOf(...fifty), truncated: true }) });

      renderPanel();
      await screen.findByRole('heading', { level: 3, name: 'G01' });

      expect(cardNames()).toHaveLength(60);
      const owes = screen.getAllByTestId('total-owe').map(element => element.textContent);
      expect(owes.slice(0, 50).every(text => text?.includes('R$'))).toBe(true);
      expect(owes.slice(50).every(text => text?.includes('—'))).toBe(true);
      // Sem aviso de "mais de 50": o Painel agora lista todos (R11).
      expect(screen.queryByText(/mais de 50/)).not.toBeInTheDocument();
    });

    it('orders the groups of the overview first, as the server sent, and the rest by name (R13)', async () => {
      mockApi({
        groups: ok([group(1, 'Casa'), group(2, 'Viagem'), group(3, 'Aluguel'), group(4, 'Churrasco'), group(5, 'Zeladoria')]),
        // O servidor põe o que está em aberto primeiro: 5 antes de 2. Casa, Aluguel e Churrasco ficam fora.
        overview: ok(overviewOf([5, 'Zeladoria'], [2, 'Viagem']))
      });

      renderPanel();
      await screen.findByRole('heading', { level: 3, name: 'Zeladoria' });

      expect(cardNames()).toEqual(['Zeladoria', 'Viagem', 'Aluguel', 'Casa', 'Churrasco']);
    });

    it('does not offer any payment action or detail on the page (R9)', async () => {
      mockApi({ groups: ok([group(1, 'Casa')]), overview: ok(overviewOf([1, 'Casa'])) });

      renderPanel();
      await screen.findByRole('heading', { level: 3, name: 'Casa' });

      expect(
        screen.queryByText(/Ver detalhes|Ver ciclos|Enviar comprovante|Marcar como paga|Desfazer|Você paga|Você recebe|Informar pagamento/)
      ).not.toBeInTheDocument();
    });

    it('stays on the Painel when the user has only one group: nothing sends them into the group by itself (R17)', async () => {
      mockApi({ groups: ok([group(1, 'Casa')]), overview: ok(overviewOf([1, 'Casa'])) });

      renderPanel();
      await screen.findByRole('heading', { level: 3, name: 'Casa' });
      await settle();

      // O teste só monta a rota do Painel e a do login: se a página navegasse sozinha para o grupo, o cartão
      // sumiria. Quem entra no grupo é o usuário, apertando "Abrir despesas".
      expect(screen.getByRole('heading', { level: 2, name: 'Meus grupos' })).toBeInTheDocument();
      expect(screen.getByRole('link', { name: 'Abrir despesas' })).toHaveAttribute('href', '/groups/1/expenses');
      expect(screen.queryByText('Tela de login')).not.toBeInTheDocument();
    });
  });

  describe('estados', () => {
    it('says the user is in no group, and keeps the search on screen', async () => {
      mockApi({ groups: ok([]), overview: ok(myOverviewFixture({ groups: [] })) });

      renderPanel();

      expect(await screen.findByText('Você ainda não participa de nenhum grupo.')).toBeInTheDocument();
      expect(screen.getByLabelText('Buscar grupo')).toBeInTheDocument();
      expect(screen.queryByText('Nenhum grupo encontrado.')).not.toBeInTheDocument();
    });

    it('shows the error of the list as text, and no card', async () => {
      mockApi({ groups: fails(500), overview: ok(overviewOf([1, 'Casa'])) });

      renderPanel();

      expect(await screen.findByText('Falha ao carregar grupos.')).toBeInTheDocument();
      expect(screen.queryByRole('heading', { level: 3 })).not.toBeInTheDocument();
      expect(screen.queryByRole('progressbar')).not.toBeInTheDocument();
    });

    it('shows the error of the list without waiting for the overview', async () => {
      mockApi({ groups: fails(500), overview: () => new Promise(() => {}) });

      renderPanel();

      expect(await screen.findByText('Falha ao carregar grupos.')).toBeInTheDocument();
    });

    it('sends the user back to the login when the session expired (401 on the list)', async () => {
      mockApi({ groups: fails(401), overview: ok(overviewOf([1, 'Casa'])) });

      renderPanel();

      expect(await screen.findByText('Tela de login')).toBeInTheDocument();
    });

    it('still shows every card, with "—", when the overview fails', async () => {
      mockApi({ groups: ok([group(1, 'Casa'), group(2, 'Viagem')]), overview: fails(500) });

      renderPanel();
      await screen.findByRole('heading', { level: 3, name: 'Casa' });

      expect(cardNames()).toEqual(['Casa', 'Viagem']);
      expect(screen.getAllByTestId('total-owe').every(element => element.textContent?.includes('—'))).toBe(true);
      expect(screen.queryByRole('progressbar')).not.toBeInTheDocument();
      expect(screen.queryByText('Falha ao carregar grupos.')).not.toBeInTheDocument();
    });
  });

  describe('topo: convites, "Meus gastos" e "Novo grupo" (R3, R4, R14)', () => {
    const INVITATION = {
      id: 5,
      group: { id: 7, name: 'Casa nova' },
      invited_by: { id: 2, name: 'Ana' },
      expires_at: '2026-11-10T12:00:00.000000Z'
    };
    const ownGroups = (count: number) =>
      Array.from({ length: count }, (_, index) => group(index + 1, `Grupo ${index + 1}`, { created_by: 7 }));
    const newGroupLink = () => screen.getByRole('link', { name: 'Novo grupo' });
    const spendingLink = () => screen.getByRole('link', { name: 'Meus gastos' });
    const isBefore = (first: HTMLElement, second: HTMLElement) =>
      Boolean(first.compareDocumentPosition(second) & Node.DOCUMENT_POSITION_FOLLOWING);

    describe('convites recebidos', () => {
      it('shows them above "Meus gastos" and the search, even for someone with no group yet', async () => {
        mockApi({ groups: ok([]), overview: ok(myOverviewFixture({ groups: [] })), invitations: ok([INVITATION]) });

        renderPanel();

        const section = await screen.findByText('Convites recebidos');
        expect(screen.getByText(/Ana convidou você para o grupo/)).toHaveTextContent('Ana convidou você para o grupo "Casa nova"');
        expect(screen.getByRole('button', { name: 'Aceitar convite do grupo Casa nova' })).toBeInTheDocument();
        expect(screen.getByText('Você ainda não participa de nenhum grupo.')).toBeInTheDocument();
        expect(isBefore(section, spendingLink())).toBe(true);
        expect(isBefore(section, screen.getByLabelText('Buscar grupo'))).toBe(true);
      });

      it('shows no invitations section when there is none', async () => {
        mockApi({ groups: ok([group(1, 'Casa')]), overview: ok(overviewOf([1, 'Casa'])) });

        renderPanel();
        await screen.findByRole('heading', { level: 3, name: 'Casa' });

        expect(screen.queryByText('Convites recebidos')).not.toBeInTheDocument();
      });

      it('does not break the page when the invitations fail to load', async () => {
        mockApi({ groups: ok([group(1, 'Casa')]), overview: ok(overviewOf([1, 'Casa'])), invitations: fails(500) });

        renderPanel();

        expect(await screen.findByRole('heading', { level: 3, name: 'Casa' })).toBeInTheDocument();
        expect(screen.queryByText('Convites recebidos')).not.toBeInTheDocument();
      });
    });

    describe('"Meus gastos"', () => {
      it('is a link to /meus-gastos with a supporting line, and no number', async () => {
        mockApi({ groups: ok([group(1, 'Casa')]), overview: ok(overviewOf([1, 'Casa'])) });

        renderPanel();
        await screen.findByRole('heading', { level: 3, name: 'Casa' });

        expect(spendingLink()).toHaveAttribute('href', '/meus-gastos');
        expect(spendingLink()).toHaveAccessibleDescription('Seus gastos pessoais do mês, entre os grupos');
        expect(spendingLink().textContent).not.toMatch(/\d/);
      });

      it('does not ask the server for anything new (A5)', async () => {
        mockApi({ groups: ok([group(1, 'Casa')]), overview: ok(overviewOf([1, 'Casa'])) });

        renderPanel();
        await screen.findByRole('heading', { level: 3, name: 'Casa' });

        const urls = vi.mocked(axios.get).mock.calls.map(([url]) => String(url));
        expect(urls.some(url => url.includes('spending'))).toBe(false);
      });

      it('shows up even for someone with no group, between the invitations and the search', async () => {
        mockApi({ groups: ok([]), overview: ok(myOverviewFixture({ groups: [] })) });

        renderPanel();
        await screen.findByText('Você ainda não participa de nenhum grupo.');

        expect(isBefore(spendingLink(), screen.getByLabelText('Buscar grupo'))).toBe(true);
        expect(isBefore(screen.getByLabelText('Buscar grupo'), screen.getByRole('heading', { level: 2, name: 'Meus grupos' }))).toBe(true);
      });
    });

    describe('"Novo grupo" e o limite de grupos criados', () => {
      it('goes to /groups/new and is enabled when the user created fewer groups than the limit', async () => {
        mockApi({ groups: ok(ownGroups(2)), overview: ok(myOverviewFixture({ groups: [] })) });

        renderPanel();
        await screen.findByRole('heading', { level: 3, name: 'Grupo 1' });

        expect(newGroupLink()).toHaveAttribute('href', '/groups/new');
        expect(newGroupLink()).not.toHaveAttribute('aria-disabled', 'true');
      });

      it('is disabled, with the tip, when the groups created by the user reach the limit of /api/me', async () => {
        mockApi({ groups: ok(ownGroups(3)), overview: ok(myOverviewFixture({ groups: [] })) });
        const { user } = renderPanel();
        await screen.findByRole('heading', { level: 3, name: 'Grupo 1' });

        expect(newGroupLink()).toHaveAttribute('aria-disabled', 'true');

        await user.hover(newGroupLink().parentElement as HTMLElement);
        expect(await screen.findByRole('tooltip')).toHaveTextContent('Você já atingiu o limite de 3 grupos criados.');
      });

      it('uses the limit returned by /api/me, not a fixed 3', async () => {
        mockApi({
          groups: ok(ownGroups(2)),
          overview: ok(myOverviewFixture({ groups: [] })),
          me: ok({ id: 7, max_groups_per_user: 2 })
        });
        const { user } = renderPanel();
        await screen.findByRole('heading', { level: 3, name: 'Grupo 1' });

        expect(newGroupLink()).toHaveAttribute('aria-disabled', 'true');

        await user.hover(newGroupLink().parentElement as HTMLElement);
        expect(await screen.findByRole('tooltip')).toHaveTextContent('Você já atingiu o limite de 2 grupos criados.');
      });

      it('counts only the groups the user created, not the ones he just takes part in', async () => {
        const groups = [...ownGroups(2), group(8, 'De outra pessoa A', { created_by: 9 }), group(9, 'De outra pessoa B', { created_by: 9 })];
        mockApi({ groups: ok(groups), overview: ok(myOverviewFixture({ groups: [] })) });

        renderPanel();
        await screen.findByRole('heading', { level: 3, name: 'Grupo 1' });

        expect(screen.getAllByRole('heading', { level: 3 })).toHaveLength(4);
        expect(newGroupLink()).not.toHaveAttribute('aria-disabled', 'true');
      });

      it('stays enabled while /api/me has not answered, without holding the page', async () => {
        mockApi({ groups: ok(ownGroups(3)), overview: ok(myOverviewFixture({ groups: [] })), me: () => new Promise(() => {}) });

        renderPanel();
        await screen.findByRole('heading', { level: 3, name: 'Grupo 1' });

        expect(newGroupLink()).not.toHaveAttribute('aria-disabled', 'true');
      });

      it('stays enabled for old groups with no creator while /api/me has not answered: no limit is assumed', async () => {
        // `created_by` nulo existe em grupo antigo; sem o `/api/me` o id do usuário também é nulo, e nulo == nulo
        // contaria os três como "dele". Quem impede isso é o limite desconhecido, não um valor assumido.
        const noCreator = [1, 2, 3].map(id => group(id, `Antigo ${id}`, { created_by: null, creator: null }));
        mockApi({ groups: ok(noCreator), overview: ok(myOverviewFixture({ groups: [] })), me: () => new Promise(() => {}) });

        renderPanel();
        await screen.findByRole('heading', { level: 3, name: 'Antigo 1' });

        expect(newGroupLink()).not.toHaveAttribute('aria-disabled', 'true');
      });

      it('does not count old groups with no creator against the limit once /api/me answered', async () => {
        const noCreator = [1, 2, 3].map(id => group(id, `Antigo ${id}`, { created_by: null, creator: null }));
        mockApi({ groups: ok(noCreator), overview: ok(myOverviewFixture({ groups: [] })) });

        renderPanel();
        await screen.findByRole('heading', { level: 3, name: 'Antigo 1' });

        expect(newGroupLink()).not.toHaveAttribute('aria-disabled', 'true');
      });

      it('stays enabled when /api/me fails: the server still enforces the limit', async () => {
        mockApi({ groups: ok(ownGroups(3)), overview: ok(myOverviewFixture({ groups: [] })), me: fails(500) });

        renderPanel();
        await screen.findByRole('heading', { level: 3, name: 'Grupo 1' });

        expect(newGroupLink()).not.toHaveAttribute('aria-disabled', 'true');
      });

      it('is on screen for someone with no group, next to the search', async () => {
        mockApi({ groups: ok([]), overview: ok(myOverviewFixture({ groups: [] })) });

        renderPanel();

        expect(await screen.findByText('Você ainda não participa de nenhum grupo.')).toBeInTheDocument();
        expect(newGroupLink()).toHaveAttribute('href', '/groups/new');
      });
    });
  });

  describe('overview com falha (R12)', () => {
    const WARNING = 'Não foi possível carregar os valores a pagar e a receber dos grupos.';
    const overviewCalls = () =>
      vi.mocked(axios.get).mock.calls.filter(([url]) => String(url).endsWith('/api/me/overview')).length;
    const callsTo = (suffix: string) =>
      vi.mocked(axios.get).mock.calls.filter(([url]) => String(url).endsWith(suffix)).length;
    /** Uma resposta por chamada, na ordem; a última se repete. */
    const sequence = (...replies: Reply[]): Reply => {
      let call = 0;
      return () => replies[Math.min(call++, replies.length - 1)]();
    };
    const retryButton = () => screen.getByRole('button', { name: 'Tentar novamente' });

    it.each([500, 429])('warns with a "Tentar novamente" button when the overview answers %i, and keeps the cards with "—"', async status => {
      mockApi({ groups: ok([group(1, 'Casa'), group(2, 'Viagem')]), overview: fails(status) });

      renderPanel();

      const alert = await screen.findByRole('alert');
      expect(alert).toHaveTextContent(WARNING);
      expect(alert).toHaveClass('MuiAlert-standardWarning');
      expect(within(alert).getByRole('button', { name: 'Tentar novamente' })).toBeInTheDocument();
      expect(cardNames()).toEqual(['Casa', 'Viagem']);
      expect(screen.getAllByTestId('total-owe').every(element => element.textContent?.includes('—'))).toBe(true);
    });

    it('puts the warning right above the list of cards', async () => {
      mockApi({ groups: ok([group(1, 'Casa')]), overview: fails(500) });

      renderPanel();

      const alert = await screen.findByRole('alert');
      const title = screen.getByRole('heading', { level: 2, name: 'Meus grupos' });
      const firstCard = screen.getByRole('heading', { level: 3, name: 'Casa' });
      expect(title.compareDocumentPosition(alert) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy();
      expect(alert.compareDocumentPosition(firstCard) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy();
    });

    it('shows no warning when the overview answered', async () => {
      mockApi({ groups: ok([group(1, 'Casa')]), overview: ok(overviewOf([1, 'Casa'])) });

      renderPanel();
      await screen.findByRole('heading', { level: 3, name: 'Casa' });

      expect(screen.queryByRole('alert')).not.toBeInTheDocument();
      expect(screen.queryByRole('button', { name: 'Tentar novamente' })).not.toBeInTheDocument();
    });

    it('does not show it when the list failed: that is the error of the page, not of the numbers', async () => {
      mockApi({ groups: fails(500), overview: fails(500) });

      renderPanel();

      expect(await screen.findByText('Falha ao carregar grupos.')).toBeInTheDocument();
      expect(screen.queryByText(WARNING)).not.toBeInTheDocument();
      expect(screen.queryByRole('button', { name: 'Tentar novamente' })).not.toBeInTheDocument();
    });

    it('does not show it when there is no group: there are no numbers to try again', async () => {
      mockApi({ groups: ok([]), overview: fails(500) });

      renderPanel();

      expect(await screen.findByText('Você ainda não participa de nenhum grupo.')).toBeInTheDocument();
      expect(screen.queryByText(WARNING)).not.toBeInTheDocument();
    });

    it('on "Tentar novamente" asks only the overview again, and the numbers and the order adjust', async () => {
      const groups = [group(1, 'Casa'), group(2, 'Viagem'), group(3, 'Aluguel')];
      mockApi({
        groups: ok(groups),
        // 1ª tentativa falha; na 2ª o servidor põe Viagem (algo em aberto) antes de Casa.
        overview: sequence(fails(500), ok(overviewOf([2, 'Viagem', { owe: { total: 70, confirmed: 0, open: 70 } }], [1, 'Casa'])))
      });
      const { user } = renderPanel();
      await screen.findByRole('alert');
      expect(cardNames()).toEqual(['Aluguel', 'Casa', 'Viagem']); // sem overview: por nome

      await user.click(retryButton());

      await waitFor(() => expect(cardNames()).toEqual(['Viagem', 'Casa', 'Aluguel']));
      expect(screen.getAllByTestId('total-owe')[0]).toHaveTextContent('R$ 70,00');
      expect(screen.queryByRole('alert')).not.toBeInTheDocument();
      expect(overviewCalls()).toBe(2);
      // Só o overview: a lista e o `/me` não são pedidos de novo.
      expect(callsTo('/api/groups')).toBe(1);
      expect(callsTo('/api/me')).toBe(1);
    });

    it('keeps the cards on screen, without a spinner, while it tries again', async () => {
      let resolveRetry: (value: unknown) => void = () => {};
      mockApi({
        groups: ok([group(1, 'Casa')]),
        overview: sequence(fails(500), () => new Promise(resolve => (resolveRetry = resolve)))
      });
      const { user } = renderPanel();
      await screen.findByRole('alert');

      await user.click(retryButton());
      await waitFor(() => expect(overviewCalls()).toBe(2));

      expect(screen.getByRole('heading', { level: 3, name: 'Casa' })).toBeInTheDocument();
      expect(screen.queryByRole('progressbar')).not.toBeInTheDocument();

      await act(async () => resolveRetry({ data: overviewOf([1, 'Casa']) }));
      expect(screen.queryByRole('alert')).not.toBeInTheDocument();
    });

    it('brings the warning back, with the button, when the second attempt fails too', async () => {
      mockApi({ groups: ok([group(1, 'Casa')]), overview: fails(500) });
      const { user } = renderPanel();
      await screen.findByRole('alert');

      await user.click(retryButton());

      await waitFor(() => expect(overviewCalls()).toBe(2));
      expect(await screen.findByRole('alert')).toHaveTextContent(WARNING);
      expect(retryButton()).toBeInTheDocument();
      expect(screen.getByRole('heading', { level: 3, name: 'Casa' })).toBeInTheDocument();
    });
  });

  describe('busca', () => {
    const setupSearch = async () => {
      mockApi({
        groups: ok([group(1, 'Viagem SP'), group(2, 'Casa'), group(3, 'Viagem RJ')]),
        overview: ok(overviewOf([1, 'Viagem SP'], [2, 'Casa'], [3, 'Viagem RJ']))
      });
      const view = renderPanel();
      await screen.findByRole('heading', { level: 3, name: 'Casa' });
      return view;
    };

    it('filters by name without telling upper from lower case, keeping the order', async () => {
      const { user } = await setupSearch();

      await user.type(screen.getByLabelText('Buscar grupo'), 'vIAGem');

      expect(cardNames()).toEqual(['Viagem SP', 'Viagem RJ']);
    });

    it('says no group was found when the search matches nothing, and brings the cards back when it is cleared', async () => {
      const { user } = await setupSearch();
      const field = screen.getByLabelText('Buscar grupo');

      await user.type(field, 'zzz');

      expect(screen.getByText('Nenhum grupo encontrado.')).toBeInTheDocument();
      expect(screen.queryByRole('heading', { level: 3 })).not.toBeInTheDocument();
      expect(screen.queryByText('Você ainda não participa de nenhum grupo.')).not.toBeInTheDocument();

      await user.clear(field);

      expect(cardNames()).toHaveLength(3);
      expect(screen.queryByText('Nenhum grupo encontrado.')).not.toBeInTheDocument();
    });
  });

  describe('exclusão do grupo (TASK-829)', () => {
    const FAILURE = 'Falha ao excluir grupo.';

    const setupDelete = async (groups: GroupListItem[] = [group(1, 'Viagem SP'), group(2, 'Casa')]) => {
      mockApi({
        groups: ok(groups),
        overview: ok(overviewOf(...groups.map(({ id, name }): [number, string] => [id, name])))
      });
      const view = renderPanel();
      await screen.findByRole('heading', { level: 3, name: groups[0].name });
      return view;
    };

    /** Abre o menu ⋮ do cartão do grupo e escolhe "Excluir". */
    const chooseDelete = async (user: ReturnType<typeof userEvent.setup>, name: string) => {
      await user.click(screen.getByRole('button', { name: `Ações do grupo ${name}` }));
      await user.click(await screen.findByRole('menuitem', { name: 'Excluir' }));
    };

    const dialog = () => screen.findByRole('dialog', { name: 'Excluir grupo' });
    const dialogGone = () => waitFor(() => expect(screen.queryByRole('dialog')).not.toBeInTheDocument());
    const pause = (ms: number) => act(async () => new Promise(resolve => setTimeout(resolve, ms)));
    // Com o diálogo aberto o MUI esconde o resto da página das consultas por papel.
    const cardHeading = (name: string) => screen.queryByRole('heading', { level: 3, name, hidden: true });

    beforeEach(() => {
      vi.mocked(axios.delete).mockReset();
      vi.spyOn(window, 'alert').mockImplementation(() => {});
    });

    it('opens the confirmation for the chosen group and does not call the API yet', async () => {
      const { user } = await setupDelete();

      await chooseDelete(user, 'Casa');

      const open = await dialog();
      expect(within(open).getByText('Tem certeza que deseja excluir o grupo "Casa"?')).toBeInTheDocument();
      expect(axios.delete).not.toHaveBeenCalled();
      expect(cardHeading('Casa')).toBeInTheDocument();
      expect(cardHeading('Viagem SP')).toBeInTheDocument();
    });

    it('deletes the group after confirming, with the token, and drops only that card', async () => {
      vi.mocked(axios.delete).mockResolvedValue({ data: { message: 'Grupo excluído permanentemente.' } });
      const { user } = await setupDelete();

      await chooseDelete(user, 'Casa');
      await user.click(within(await dialog()).getByRole('button', { name: 'Excluir' }));

      expect(axios.delete).toHaveBeenCalledTimes(1);
      expect(axios.delete).toHaveBeenCalledWith(expect.stringMatching(/\/api\/groups\/2$/), {
        headers: { Authorization: 'Bearer token-de-teste' }
      });
      await dialogGone();
      expect(cardNames()).toEqual(['Viagem SP']);
      expect(cardHeading('Casa')).not.toBeInTheDocument();
    });

    it('shows the message the backend sent, and the default one when it sends none', async () => {
      vi.mocked(axios.delete).mockResolvedValueOnce({ data: { message: 'Grupo excluído permanentemente.' } });
      vi.mocked(axios.delete).mockResolvedValueOnce({ data: {} });
      const { user } = await setupDelete([group(1, 'Viagem SP'), group(2, 'Casa'), group(3, 'Sítio')]);

      await chooseDelete(user, 'Viagem SP');
      await user.click(within(await dialog()).getByRole('button', { name: 'Excluir' }));
      expect(await screen.findByText('Grupo excluído permanentemente.')).toBeInTheDocument();
      await dialogGone();

      await chooseDelete(user, 'Casa');
      await user.click(within(await dialog()).getByRole('button', { name: 'Excluir' }));
      expect(await screen.findByText('Grupo excluído com sucesso.')).toBeInTheDocument();
      expect(screen.queryByText('Grupo excluído permanentemente.')).not.toBeInTheDocument();
    });

    it('cancels without calling the API and keeps every card', async () => {
      const { user } = await setupDelete();

      await chooseDelete(user, 'Casa');
      await user.click(within(await dialog()).getByRole('button', { name: 'Cancelar' }));

      await dialogGone();
      expect(axios.delete).not.toHaveBeenCalled();
      expect(cardNames()).toEqual(['Viagem SP', 'Casa']);
      expect(screen.queryByText('Grupo excluído com sucesso.')).not.toBeInTheDocument();
    });

    it('asks again about the right group after a cancel (the previous choice does not stick)', async () => {
      vi.mocked(axios.delete).mockResolvedValue({ data: {} });
      const { user } = await setupDelete();

      await chooseDelete(user, 'Casa');
      await user.click(within(await dialog()).getByRole('button', { name: 'Cancelar' }));
      await dialogGone();

      await chooseDelete(user, 'Viagem SP');
      expect(within(await dialog()).getByText('Tem certeza que deseja excluir o grupo "Viagem SP"?')).toBeInTheDocument();
      await user.click(within(await dialog()).getByRole('button', { name: 'Excluir' }));

      expect(axios.delete).toHaveBeenCalledTimes(1);
      expect(axios.delete).toHaveBeenCalledWith(expect.stringMatching(/\/api\/groups\/1$/), expect.anything());
    });

    it('on failure alerts, keeps the card and the dialog open, and shows no success message', async () => {
      vi.mocked(axios.delete).mockRejectedValue({ response: { status: 500 } });
      const { user } = await setupDelete();

      await chooseDelete(user, 'Casa');
      await user.click(within(await dialog()).getByRole('button', { name: 'Excluir' }));

      await waitFor(() => expect(window.alert).toHaveBeenCalledWith(FAILURE));
      expect(window.alert).toHaveBeenCalledTimes(1);
      // O diálogo leva um instante para sair da tela quando fecha: sem esperar além da animação de saída
      // do MUI, "ainda está lá" também seria verdade para um diálogo que já mandou fechar.
      await pause(500);
      expect(screen.getByRole('dialog', { name: 'Excluir grupo' })).toBeInTheDocument();
      expect(cardHeading('Casa')).toBeInTheDocument();
      expect(screen.queryByText('Grupo excluído com sucesso.')).not.toBeInTheDocument();
    });

    it('after a failure the same dialog can try again, and then the group goes away', async () => {
      vi.mocked(axios.delete).mockRejectedValueOnce({ response: { status: 500 } });
      vi.mocked(axios.delete).mockResolvedValueOnce({ data: {} });
      const { user } = await setupDelete();

      await chooseDelete(user, 'Casa');
      await user.click(within(await dialog()).getByRole('button', { name: 'Excluir' }));
      await waitFor(() => expect(window.alert).toHaveBeenCalledTimes(1));
      await pause(500);

      await user.click(within(screen.getByRole('dialog', { name: 'Excluir grupo' })).getByRole('button', { name: 'Excluir' }));

      expect(await screen.findByText('Grupo excluído com sucesso.')).toBeInTheDocument();
      await dialogGone();
      expect(axios.delete).toHaveBeenCalledTimes(2);
      expect(cardNames()).toEqual(['Viagem SP']);
      expect(window.alert).toHaveBeenCalledTimes(1);
    });

    it('does not alert when the delete works', async () => {
      vi.mocked(axios.delete).mockResolvedValue({ data: {} });
      const { user } = await setupDelete();

      await chooseDelete(user, 'Casa');
      await user.click(within(await dialog()).getByRole('button', { name: 'Excluir' }));

      expect(await screen.findByText('Grupo excluído com sucesso.')).toBeInTheDocument();
      expect(window.alert).not.toHaveBeenCalled();
    });

    it('warns that the deletion is irreversible when the group has no closing yet', async () => {
      const { user } = await setupDelete([group(1, 'Viagem SP', { cycle_snapshots_exists: false })]);

      await chooseDelete(user, 'Viagem SP');

      expect(
        within(await dialog()).getByText(
          /Esta ação é irreversível: o grupo e todas as despesas, participações e fechamentos associados serão apagados permanentemente\./
        )
      ).toBeInTheDocument();
    });

    it('warns that the history is kept when the group already has a closing', async () => {
      const { user } = await setupDelete([group(1, 'Viagem SP', { cycle_snapshots_exists: true })]);

      await chooseDelete(user, 'Viagem SP');

      const open = await dialog();
      expect(
        within(open).getByText(/O histórico deste grupo \(despesas, participantes e fechamentos\) será preservado\./)
      ).toBeInTheDocument();
      expect(within(open).queryByText(/Esta ação é irreversível/)).not.toBeInTheDocument();
    });

    it('shows the empty message, with the success message, after deleting the last group', async () => {
      vi.mocked(axios.delete).mockResolvedValue({ data: { message: 'Grupo excluído permanentemente.' } });
      const { user } = await setupDelete([group(1, 'Viagem SP')]);

      await chooseDelete(user, 'Viagem SP');
      await user.click(within(await dialog()).getByRole('button', { name: 'Excluir' }));

      expect(await screen.findByText('Você ainda não participa de nenhum grupo.')).toBeInTheDocument();
      expect(screen.getByText('Grupo excluído permanentemente.')).toBeInTheDocument();
      expect(screen.queryByRole('heading', { level: 3 })).not.toBeInTheDocument();
    });

    it('deletes the right group while a search is filtering the list', async () => {
      vi.mocked(axios.delete).mockResolvedValue({ data: {} });
      const { user } = await setupDelete([group(1, 'Viagem SP'), group(2, 'Casa'), group(3, 'Viagem RJ')]);

      await user.type(screen.getByLabelText('Buscar grupo'), 'viagem');
      await chooseDelete(user, 'Viagem RJ');
      await user.click(within(await dialog()).getByRole('button', { name: 'Excluir' }));

      await dialogGone();
      expect(axios.delete).toHaveBeenCalledWith(expect.stringMatching(/\/api\/groups\/3$/), expect.anything());
      expect(cardNames()).toEqual(['Viagem SP']);
    });
  });
});
