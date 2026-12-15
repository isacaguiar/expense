#!/usr/bin/env node
// Espelha os itens ABERTOS de docs/backlog/*.md em issues do GitHub e no projeto "Expense".
// A fonte da verdade são os arquivos .md; este script nunca grava neles (ADR-012).
//
// Uso (precisa de `gh` logado com os escopos repo e project):
//   node scripts/sync-backlog-board.mjs                  # simulação: só lista o que faria
//   node scripts/sync-backlog-board.mjs --apply          # cria/atualiza issues e itens do projeto
//   node scripts/sync-backlog-board.mjs --only=184,185   # restringe a esses IDs
//   node scripts/sync-backlog-board.mjs --skip=192       # ignora esses IDs
//
// Idempotente: a chave é o ID do backlog no título da issue ("[BL-184] ..."). Rodar de novo não duplica.
// Issue cujo item saiu de docs/backlog/ (foi para concluidos/) é fechada; com --only/--skip nada é fechado.

import { readdirSync, readFileSync } from 'node:fs';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { execFileSync } from 'node:child_process';

const REPO = 'isacaguiar/expense';
const OWNER = 'isacaguiar';
const PROJECT = '2';
const BRANCH_LINK = 'dev';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const dir = join(root, 'docs', 'backlog');
const apply = process.argv.includes('--apply');
const list = (name) => {
  const arg = process.argv.find((a) => a.startsWith(`--${name}=`));
  return arg ? new Set(arg.slice(name.length + 3).split(',')) : null;
};
const only = list('only');
const skip = list('skip');

const sleep = (ms) => Atomics.wait(new Int32Array(new SharedArrayBuffer(4)), 0, 0, ms);

// A API do GitHub falha de vez em quando (EOF, 5xx); repete com espera crescente.
function gh(...args) {
  for (let n = 1; ; n++) {
    try {
      return execFileSync('gh', args, { encoding: 'utf8', stdio: ['ignore', 'pipe', 'pipe'] }).trim();
    } catch (e) {
      const msg = String(e.stderr || e.message);
      const transient = /EOF|unknown owner type|timeout|50[234]|rate limit|connection/i.test(msg);
      if (!transient || n >= 6) throw e;
      sleep(2000 * n);
    }
  }
}

// Prioridade do arquivo -> campo Priority do projeto. Status: Promovido -> In progress.
const PRIORITY = { ALTA: 'P0', MEDIA: 'P1', BAIXA: 'P2' };
const statusOf = (s) => (/^promovido/i.test(s) ? 'In progress' : 'Backlog');
const TIPOS = ['frontend', 'backend', 'infra', 'doc', 'bugfix'];

function parse(file) {
  const text = readFileSync(join(dir, file), 'utf8');
  const get = (re) => (text.match(re) || [])[1]?.trim() ?? '';
  const id = get(/^ID:\s*(\d+)/m);
  if (!id) return null;
  const prioRaw = get(/^Prioridade:\s*(.+)$/m)
    .toUpperCase()
    .normalize('NFD')
    .replace(/[̀-ͯ]/g, '');
  const tipoRaw = get(/^Tipo sugerido:\s*(.+)$/im).toLowerCase();
  return {
    id,
    file,
    title: get(/^#\s+(.+)$/m),
    priority: PRIORITY[(prioRaw.match(/^(ALTA|MEDIA|BAIXA)/) || [])[1]] ?? 'P2',
    status: get(/^Status:\s*(.+)$/m),
    tipos: TIPOS.filter((k) => tipoRaw.includes(k)),
  };
}

const all = readdirSync(dir)
  .filter((f) => f.endsWith('.md') && f !== 'README.md')
  .map(parse)
  .filter(Boolean);

const seen = new Map();
for (const it of all) {
  if (seen.has(it.id)) {
    console.error(`ID ${it.id} repetido em ${seen.get(it.id)} e ${it.file}. Corrija o backlog antes de sincronizar.`);
    process.exit(1);
  }
  seen.set(it.id, it.file);
}

const items = all
  .filter((i) => !only || only.has(i.id))
  .filter((i) => !skip || !skip.has(i.id))
  .sort((a, b) => Number(a.id) - Number(b.id));

const issues = JSON.parse(
  gh('issue', 'list', '--repo', REPO, '--label', 'backlog', '--state', 'all', '--limit', '1000', '--json', 'number,title,state,url'),
);
const byId = new Map(issues.map((i) => [(i.title.match(/^\[BL-(\d+)\]/) || [])[1], i]));

const plan = items.map((it) => ({ ...it, issue: byId.get(it.id) ?? null }));
for (const p of plan) {
  const where = p.issue ? `existe #${p.issue.number}` : 'CRIAR';
  console.log(`${where.padEnd(12)} BL-${p.id}  ${p.priority}  ${statusOf(p.status).padEnd(11)} [${p.tipos.join(',') || '-'}]  ${p.title}`);
}

const openIds = new Set(all.map((i) => i.id));
const toClose = only || skip ? [] : [...byId.entries()].filter(([id, i]) => !openIds.has(id) && i.state === 'OPEN');
console.log(`\nabertos nos arquivos: ${items.length} | a criar: ${plan.filter((p) => !p.issue).length} | a fechar: ${toClose.length}`);
if (!apply) {
  console.log('Simulação: nada foi alterado. Use --apply para gravar.');
  process.exit(0);
}

const project = JSON.parse(gh('project', 'view', PROJECT, '--owner', OWNER, '--format', 'json'));
const fields = JSON.parse(gh('project', 'field-list', PROJECT, '--owner', OWNER, '--format', 'json')).fields;
const fStatus = fields.find((f) => f.name === 'Status');
const fPriority = fields.find((f) => f.name === 'Priority');
const option = (field, name) => field.options.find((o) => o.name === name).id;

const wanted = new Set(['backlog', ...items.flatMap((i) => i.tipos.map((t) => `tipo:${t}`))]);
const have = new Set(JSON.parse(gh('label', 'list', '--repo', REPO, '--limit', '200', '--json', 'name')).map((l) => l.name));
for (const label of wanted) if (!have.has(label)) gh('label', 'create', label, '--repo', REPO, '--color', 'ededed');

for (const p of plan) {
  let issueUrl = p.issue?.url;
  let created = false;
  if (!p.issue) {
    const link = `https://github.com/${REPO}/blob/${BRANCH_LINK}/docs/backlog/${p.file}`;
    const body =
      `Item **${p.id}** do backlog. A fonte da verdade é o arquivo: ${link}\n\n` +
      `- Prioridade: ${p.priority}\n- Status no arquivo: ${p.status}\n\n` +
      '_Espelho gerado por scripts/sync-backlog-board.mjs; não edite aqui o conteúdo do item._';
    const args = ['issue', 'create', '--repo', REPO, '--title', `[BL-${p.id}] ${p.title}`, '--body', body, '--label', 'backlog'];
    for (const t of p.tipos) args.push('--label', `tipo:${t}`);
    issueUrl = gh(...args);
    created = true;
  }

  // O projeto pode já ter adicionado a issue sozinho; nesse caso busca o item existente.
  let item;
  try {
    item = JSON.parse(gh('project', 'item-add', PROJECT, '--owner', OWNER, '--url', issueUrl, '--format', 'json'));
  } catch {
    const current = JSON.parse(gh('project', 'item-list', PROJECT, '--owner', OWNER, '--limit', '1000', '--format', 'json')).items;
    item = current.find((i) => i.content?.url === issueUrl);
    if (!item) throw new Error(`item não encontrado no projeto: ${issueUrl}`);
  }
  gh('project', 'item-edit', '--id', item.id, '--project-id', project.id, '--field-id', fStatus.id, '--single-select-option-id', option(fStatus, statusOf(p.status)));
  gh('project', 'item-edit', '--id', item.id, '--project-id', project.id, '--field-id', fPriority.id, '--single-select-option-id', option(fPriority, p.priority));
  console.log(`ok BL-${p.id} ${issueUrl}`);
  if (created) sleep(1500); // evita o limite de criação de conteúdo do GitHub
}

for (const [, i] of toClose) {
  gh('issue', 'close', String(i.number), '--repo', REPO, '--comment', 'Item movido para docs/backlog/concluidos/.');
  console.log(`fechada #${i.number}`);
}
