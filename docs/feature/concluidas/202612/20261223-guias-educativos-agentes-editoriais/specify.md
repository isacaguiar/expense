# Specify — Guias educativos com agentes editoriais

> Feature: criar a camada editorial (agentes, regras, conferência de exemplos e área de guias no site) que produz os artigos do item BL-062. Origem: issue #394 `[BL-062] Conteúdo educativo para aquisição orgânica`, promovida em 2026-12-23. Desenho aprovado em `docs/superpowers/specs/2026-12-23-agentes-editoriais-guias-design.md`.

Versão: 1.0 · Criado em: 20261223

---

## 1. Problema

O Expense precisa alcançar e conquistar novos clientes sem mídia paga. O caminho é conteúdo educativo (dividir despesas de viagem e de república, calcular quem deve a quem, acertar pelo Pix) que atraia quem já procura resolver esses problemas e sirva de material de divulgação. Escrever guias avulsos não escala e não garante que preço, limite grátis, fluxo do Pix e contas dos exemplos estejam certos. O Disfagia (`E:\Projetos\Disfagia\source\docs`) resolve isso com agentes editoriais e revisão independente; esta feature adapta esse modelo ao Expense.

## 2. Requisitos

### 2.1 Ciclo por artigo com portões humanos

Todo artigo passa por: plano → aprovação → texto → revisão independente → aprovação → pedido de aprovação do commit e do PR → merge feito pelo usuário → limpeza das branches local e remota. Só o usuário aprova. Nenhum agente faz merge, deploy ou tag, nem comenta, fecha ou edita a issue sem aprovação.

### 2.2 Três agentes e um comando

`editor-chefe` (decide `CRIAR`/`ATUALIZAR`/`CONSOLIDAR`/`REJEITAR` e escreve o plano), `redator` (escreve dentro do plano aprovado) e `revisor` (independente, só lê e confere), em `.claude/agents/`, conduzidos por `/novo-artigo`. O `revisor` não tem ferramenta de escrita.

### 2.3 Regras editoriais e checklist

`docs/editorial/` com o ciclo, a autoria ("Equipe Expense", sem menção a IA, sem revisão profissional atribuída), a política de exemplos numéricos e o checklist de 7 itens do revisor (fatos do produto, exemplos, coerência com o app, valor incremental, SEO e página, celular, promessas).

### 2.4 Conferência de exemplos numéricos

`site/tools/conferir-rateio.php` recalcula saldos e transferências de um exemplo em JSON. Reprova divisão que não fecha em centavos (o app arredonda por pessoa em `CycleSummaryService`), saldos que não somam zero e transferências que não quitam os saldos.

### 2.5 Área de guias no site

`guias.php` (índice), lista única em `site/src/guias.php`, CTA de cadastro por `app_signup_url`, estilos e cobertura do `check-landing.php`. URLs planas (`asset()` é relativo e o verificador só aceita nomes planos). Sem JSON-LD (o item J0 do verificador exige que só a home tenha). Índice com `noindex` e fora do menu e do sitemap enquanto não houver guia; o PR do guia piloto os liga.

## 3. Fora de escopo desta feature

- Os artigos em si (guia de viagem, república): cada um é um ciclo e um PR próprios, o de viagem é o piloto.
- Itens 061 (páginas por público), 063 (distribuição), 066 (métricas) e a ligação dos casos da home aos guias (item 153).
- JSON-LD `Article`, CMS, banco de artigos e mudança de stack.
- Quarto agente (SEO, distribuição): só quando o gatilho for concreto (`docs/sdd/agents-roadmap.md`).
