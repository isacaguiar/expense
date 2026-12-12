# `MySpending.analytics.test`: o primeiro teste usa `findByRole` com o prazo padrão de 1 s e falhou numa suíte cheia sob carga

ID: 180
Origem: TASK-764 da feature `docs/feature/concluidas/202612/20261211-chave-pix-tipada-e-crc/` (suíte cheia do frontend na árvore integrada com `origin/dev`, 2026-12-11); o teste é da feature `docs/feature/concluidas/202612/20261211-meus-gastos-extrato-e-por-categoria/` (item 172).
Criado em: 2026-12-11
Prioridade: BAIXA
Status: Aberto

## Descrição
Numa execução da suíte cheia do Vitest (`npx vitest run --maxWorkers=1`, 134 arquivos, 1767 testes, 1545 s), uma máquina com cerca de 0,6 GB de memória livre, `src/pages/MySpending.analytics.test.tsx` falhou no primeiro teste (`measures only the screen, with the path alone, and nothing from the data or the URL filters`) com `Unable to find role="menuitem" and name "Moradia"`, na linha 114: `await user.click(await screen.findByRole('menuitem', { name: 'Moradia' }))`. Os outros 1766 testes passaram.

- **Isolado, o arquivo passa:** 4 de 4 em 8,9 s.
- **O teste e o `MySpending.tsx` são idênticos aos de `origin/dev`**; a falha não vem da feature em que foi visto.
- **Hipótese, não confirmada** (uma ocorrência só, não reproduzida): o `findByRole` usa o prazo padrão do Testing Library (`asyncUtilTimeout`, 1000 ms; o `testTimeout` de 15 s do `vite.config.js` não vale para ele), e a abertura fria do menu do ícone da categoria, no primeiro teste do arquivo, passa de 1 s quando a máquina está sem memória.

## Por que importa
A suíte cheia pode ficar vermelha por tempo, sem defeito. Já existe uma falha intermitente conhecida no backend (item 145); mais uma, no CI do GitHub, faz alguém reexecutar sem saber se é real.

## Decisões em aberto
A fechar, se o item for promovido. Primeiro tentar **reproduzir**: rodar a suíte cheia com 2 workers e pouca memória e ver se o mesmo teste falha de novo.

| # | Decisão | Opções | Recomendação | Por quê |
|---|---|---|---|---|
| D1 | Onde dar mais prazo | A) só nesse `findByRole`: `{ timeout: 5000 }`<br>B) global: `configure({ asyncUtilTimeout: 5000 })` no setup dos testes<br>C) não mexer | **A** | A é pontual e não esconde lentidão real nos outros testes; B só se a falha aparecer em outros arquivos. |

## Riscos a vigiar
- Se a hipótese estiver errada (por exemplo, o menu realmente não abre quando outro teste deixa estado para trás), aumentar o prazo só atrasa a falha; confirmar a causa antes de promover.
- Outros `findBy*` do mesmo arquivo e de `MySpending.*.test.tsx` têm o mesmo prazo e podem falhar do mesmo jeito.

## Fora deste item
- Mudar o comportamento da tela de Meus gastos.

Tipo sugerido: frontend
