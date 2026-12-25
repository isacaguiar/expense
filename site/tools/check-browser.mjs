// Matriz de navegador do site público: abre home, Recursos, Preços, Ajuda, o índice de guias e o guia de viagem no Chrome, em 320, 360, 390, 768 e
// 1440 px, e confere o que o HTML sozinho não mostra (o complemento de site/tools/check-landing.php).
//
// Uso, na raiz do repositório, com o site no ar em outro terminal (php -S 127.0.0.1:8090 -t site/public):
//   node site/tools/check-browser.mjs
//     [--base http://127.0.0.1:PORTA] [--root PASTA_PUBLIC_SERVIDA] [--chrome CAMINHO | variável CHROME_PATH]
//     [--only L,H,J,K,C,R,F,N,W,B,X] [--pages home,recursos,precos,ajuda,guias,guia,guia-republica,guia-calculo,guia-pix] [--sizes 320,390] [--out resultado.json]
// Precisa de Node 22 ou mais novo (WebSocket nativo) e do Google Chrome.
// Saída: 0 se tudo passa, 1 se algum item reprova, 2 se não foi possível rodar.
//
// Grupos:
//  L layout, valores, imagens, console   H cabeçalho, menu e CTAs (JS ligado)   J sem JavaScript
//  K teclado (aviso fechado e aberto)    C contraste (texto, pseudo-elementos, estados)
//  R movimento reduzido                  F perguntas frequentes (home)
//  N navegação por clique, com e sem JS  W peso, carregamento e estabilidade
//  B aviso de cookies                    X links e âncoras buscados pelo navegador
import { spawn, execSync } from 'node:child_process';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const arg = (n, d) => { const i = process.argv.indexOf('--' + n); return i > -1 ? process.argv[i + 1] : d; };
const sair = (msg) => { console.error(msg); process.exit(2); };
const AQUI = path.dirname(fileURLToPath(import.meta.url));
const ROOT = path.resolve(arg('root', path.join(AQUI, '..', 'public'))); // a pasta servida: compara imagens e lê o config
const BASE = arg('base', 'http://127.0.0.1:8090').replace(/\/$/, '');
const OUT = arg('out', null);
const CHROME = arg('chrome', process.env.CHROME_PATH || { win32: 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe', darwin: '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome' }[process.platform] || 'google-chrome');
const ONLY = arg('only') ? new Set(arg('only').split(',')) : null;
// O navegador só alcança 127.0.0.1 (veja --host-resolver-rules): assim nada vai para produção nem para terceiros.
if (!/^http:\/\/127\.0\.0\.1:\d+$/.test(BASE)) sair(`--base tem de ser http://127.0.0.1:PORTA (veio "${BASE}")`);
if (typeof WebSocket === 'undefined') sair('este Node não tem WebSocket nativo: use Node 22 ou mais novo');
let LIMIT = arg('limit') ? Number(arg('limit')) : NaN; // limite de grupos grátis; por padrão o do config.php
if (!LIMIT) {
  try { LIMIT = Number(fs.readFileSync(path.join(ROOT, '..', 'src', 'config.php'), 'utf8').match(/'free_groups_limit'\s*=>\s*(\d+)/)[1]); }
  catch { sair(`não achei free_groups_limit em ${path.join(ROOT, '..', 'src', 'config.php')}: confira --root`); }
}
const PAGES_ALL = [['home', ''], ['recursos', 'recursos.php'], ['precos', 'precos.php'], ['ajuda', 'manual.php'], ['guias', 'guias.php'], ['guia', 'guia-como-dividir-despesas-de-viagem-em-grupo.php'], ['guia-republica', 'guia-como-dividir-aluguel-e-contas-da-casa-em-republica.php'], ['guia-calculo', 'guia-como-calcular-quem-deve-a-quem-quando-varias-pessoas-pagam.php'], ['guia-pix', 'guia-como-acertar-despesas-em-grupo-pelo-pix.php']];
const SIZES_ALL = [[320, 568], [360, 640], [390, 844], [768, 1024], [1440, 900]];
const PG = arg('pages') ? new Set(arg('pages').split(',')) : null;
const SZ = arg('sizes') ? new Set(arg('sizes').split(',').map(Number)) : null;
const PAGES = PAGES_ALL.filter(([n]) => !PG || PG.has(n));
const SIZES = SIZES_ALL.filter(([w]) => !SZ || SZ.has(w));
const want = (g) => !ONLY || ONLY.has(g);
if (!PAGES.length || !SIZES.length) sair('--pages ou --sizes não selecionou nada');
const combos = () => { const l = []; for (const p of PAGES) for (const s of SIZES) l.push([p, s]); return l; };

// ---------------------------------------------------------------------------------------------
// Chrome e CDP
// ---------------------------------------------------------------------------------------------
const perfis = []; let chrome = null;
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
function matar() {
  if (!chrome) return;
  try { if (process.platform === 'win32') execSync(`taskkill /PID ${chrome.pid} /T /F`, { stdio: 'ignore' }); else chrome.kill('SIGKILL'); } catch {}
  chrome = null;
}
// Vale para qualquer saída: o Chrome daqui é fechado e os perfis temporários criados aqui são apagados. No Windows
// os arquivos continuam presos por um instante depois do taskkill (EPERM), por isso a espera e a nova tentativa.
const esperar = (ms) => Atomics.wait(new Int32Array(new SharedArrayBuffer(4)), 0, 0, ms);
process.on('exit', () => {
  matar();
  for (const p of perfis) {
    let apagou = false;
    for (let i = 0; i < 40 && !apagou; i++) { try { fs.rmSync(p, { recursive: true, force: true }); apagou = true; } catch { esperar(250); } }
    if (!apagou) console.error(`não consegui apagar o perfil temporário ${p}`);
  }
});
process.on('SIGINT', () => process.exit(130));
function abrir(perfil) {
  const c = spawn(CHROME, [
    '--headless=new', '--disable-gpu', '--remote-debugging-port=0', `--user-data-dir=${perfil}`,
    '--hide-scrollbars', '--no-first-run', '--no-default-browser-check', '--force-device-scale-factor=1',
    '--no-proxy-server', '--disable-background-networking', '--disable-component-update',
    '--host-resolver-rules=MAP * ~NOTFOUND, EXCLUDE 127.0.0.1', 'about:blank',
  ], { stdio: 'ignore' });
  c.on('error', (e) => sair(`não consegui abrir o Chrome em "${CHROME}" (${e.message}): use --chrome ou CHROME_PATH`));
  return c;
}
async function getWs() {
  for (let tentativa = 1; tentativa <= 4; tentativa++) {
    if (chrome) { matar(); await sleep(800); }
    const perfil = fs.mkdtempSync(path.join(os.tmpdir(), 'check-browser-'));
    perfis.push(perfil);
    chrome = abrir(perfil);
    for (let i = 0; i < 240; i++) {
      try {
        const porta = fs.readFileSync(path.join(perfil, 'DevToolsActivePort'), 'utf8').split('\n')[0].trim();
        const l = await (await fetch(`http://127.0.0.1:${porta}/json`)).json();
        const p = l.find((t) => t.type === 'page');
        if (p) return p.webSocketDebuggerUrl;
      } catch {}
      await sleep(250);
    }
  }
  return sair('o Chrome não subiu em 4 tentativas');
}
try { const r = await fetch(BASE + '/'); if (!r.ok) throw new Error('HTTP ' + r.status); }
catch (e) { sair(`sem resposta em ${BASE}/ (${e.cause?.code || e.message}). Suba o site antes: php -S 127.0.0.1:8090 -t site/public`); }
const ws = new WebSocket(await getWs());
await new Promise((r) => (ws.onopen = r));
let nextId = 0; const pending = new Map(); const loadWaiters = [];
let exceptions = []; let consoleErrors = []; const reqs = new Map();
ws.onmessage = (m) => {
  const d = JSON.parse(m.data);
  if (d.id && pending.has(d.id)) { pending.get(d.id)(d); pending.delete(d.id); return; }
  const p = d.params || {};
  if (d.method === 'Page.loadEventFired') { while (loadWaiters.length) loadWaiters.shift()(); }
  else if (d.method === 'Runtime.exceptionThrown') exceptions.push((p.exceptionDetails.exception?.description || p.exceptionDetails.text).slice(0, 200));
  else if (d.method === 'Runtime.consoleAPICalled' && p.type === 'error') consoleErrors.push(p.args.map((a) => a.value ?? a.description).join(' ').slice(0, 200));
  else if (d.method === 'Network.requestWillBeSent') reqs.set(p.requestId, { url: p.request.url, type: p.type, bytes: 0, status: null, failed: null });
  else if (d.method === 'Network.responseReceived') { const r = reqs.get(p.requestId); if (r) { r.status = p.response.status; r.mime = p.response.mimeType; r.type = p.type; } }
  else if (d.method === 'Network.loadingFinished') { const r = reqs.get(p.requestId); if (r) r.bytes = p.encodedDataLength; }
  else if (d.method === 'Network.loadingFailed') { const r = reqs.get(p.requestId); if (r) r.failed = p.errorText; }
};
const send = (method, params = {}) => new Promise((res, rej) => {
  const i = ++nextId;
  pending.set(i, (d) => (d.error ? rej(new Error(method + ': ' + JSON.stringify(d.error))) : res(d.result)));
  ws.send(JSON.stringify({ id: i, method, params }));
});
const ev = async (expr) => {
  const r = await send('Runtime.evaluate', { expression: expr, returnByValue: true, awaitPromise: true });
  if (r.exceptionDetails) throw new Error('eval: ' + (r.exceptionDetails.exception?.description || r.exceptionDetails.text));
  return r.result.value;
};
await send('Page.enable'); await send('Runtime.enable'); await send('Network.enable'); await send('DOM.enable'); await send('CSS.enable');
await send('Network.setCacheDisabled', { cacheDisabled: true });
await send('Emulation.setFocusEmulationEnabled', { enabled: true });
// observadores desde o início do documento: estabilidade de layout e maior pintura
await send('Page.addScriptToEvaluateOnNewDocument', { source: `
  window.__cls = 0; window.__shifts = [];
  try { new PerformanceObserver((l) => { for (const e of l.getEntries()) if (!e.hadRecentInput) { window.__cls += e.value;
    window.__shifts.push({ v: +e.value.toFixed(4), t: Math.round(e.startTime), s: (e.sources || []).map((s) => s.node ? (s.node.nodeName + '.' + String(s.node.className || '').slice(0, 30)) : '?') }); } })
    .observe({ type: 'layout-shift', buffered: true }); } catch (e) {}
  window.__lcp = null;
  try { new PerformanceObserver((l) => { const e = l.getEntries().pop(); window.__lcp = { t: Math.round(e.startTime), el: e.element ? e.element.tagName + '.' + String(e.element.className || '').slice(0, 24) : '?', size: e.size }; })
    .observe({ type: 'largest-contentful-paint', buffered: true }); } catch (e) {}
` });

// ---------------------------------------------------------------------------------------------
// Resultados
// ---------------------------------------------------------------------------------------------
const results = []; const data = {};
const item = (id, desc, ok, detail = '') => { results.push({ id, desc, ok: !!ok, detail: String(detail).slice(0, 4000) }); };
const info = (key, v) => { data[key] = v; };
const pname = (p) => p[0];
const key = (p, s) => `${pname(p)}@${s[0]}`;

// ---------------------------------------------------------------------------------------------
// Funções que rodam na página (toString) e biblioteca de contraste
// ---------------------------------------------------------------------------------------------
function vis(e) { try { if (!e.checkVisibility({ checkOpacity: true, checkVisibilityCSS: true, contentVisibilityAuto: true })) return false; } catch (_) { return false; } const r = e.getBoundingClientRect(); return r.width > 0 && r.height > 0; }
function lab(e) { const c = typeof e.className === 'string' ? e.className.trim().split(/\s+/).filter(Boolean).slice(0, 2).join('.') : ''; return (e.tagName.toLowerCase() + (e.id ? '#' + e.id : '') + (c ? '.' + c : '')).slice(0, 60); }
function txt(e, n) { return (e.textContent || '').trim().replace(/\s+/g, ' ').slice(0, n || 36); }
function nlines(el) { const g = document.createRange(); g.selectNodeContents(el); return new Set([...g.getClientRects()].filter((x) => x.width > 0).map((x) => Math.round(x.top))).size; }
function parseColor(s) {
  if (!s) return null;
  let m = s.match(/^rgba?\(([^)]+)\)$/);
  if (m) { const p = m[1].split(/[\s,\/]+/).filter(Boolean).map(parseFloat); return { r: p[0], g: p[1], b: p[2], a: p.length > 3 ? p[3] : 1 }; }
  m = s.match(/^color\(srgb ([^)]+)\)$/);
  if (m) { const p = m[1].split(/[\s\/]+/).filter(Boolean).map(parseFloat); return { r: p[0] * 255, g: p[1] * 255, b: p[2] * 255, a: p.length > 3 ? p[3] : 1 }; }
  return null;
}
function over(fg, bg) { const a = fg.a; return { r: fg.r * a + bg.r * (1 - a), g: fg.g * a + bg.g * (1 - a), b: fg.b * a + bg.b * (1 - a), a: 1 }; }
function lum(c) { const f = (v) => { v /= 255; return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4); }; return 0.2126 * f(c.r) + 0.7152 * f(c.g) + 0.0722 * f(c.b); }
function ratio(a, b) { const l1 = lum(a), l2 = lum(b); return (Math.max(l1, l2) + 0.05) / (Math.min(l1, l2) + 0.05); }
// fundos possíveis atrás do elemento (vários, se houver gradiente: vale o pior caso)
function bgs(el) {
  let list = [{ r: 255, g: 255, b: 255, a: 1 }]; let indet = false;
  const chain = []; for (let e = el; e; e = e.parentElement) chain.push(e);
  for (const e of chain.reverse()) {
    const cs = getComputedStyle(e);
    const c = parseColor(cs.backgroundColor);
    if (c && c.a > 0) list = list.map((b) => over(c, b));
    if (cs.backgroundImage && cs.backgroundImage !== 'none') {
      const cols = (cs.backgroundImage.match(/rgba?\([^)]*\)/g) || []).map(parseColor).filter(Boolean);
      if (cols.length) { const nl = []; for (const b of list) for (const c2 of cols) nl.push(over(c2, b)); list = nl.slice(0, 16); } else indet = true;
    }
  }
  return { list, indet };
}
function opacityOf(el) { let o = 1; for (let e = el; e; e = e.parentElement) o *= parseFloat(getComputedStyle(e).opacity); return o; }
const LIB = [vis, lab, txt, nlines, parseColor, over, lum, ratio, bgs, opacityOf].map((f) => f.toString()).join('\n');
const run = (fn, ...args) => ev(`(() => { ${LIB}\n return (${fn.toString()})(${args.map((a) => JSON.stringify(a)).join(',')}); })()`);

// ---------------------------------------------------------------------------------------------
// Navegação e entrada
// ---------------------------------------------------------------------------------------------
async function setViewport(w, h) { await send('Emulation.setDeviceMetricsOverride', { width: w, height: h, deviceScaleFactor: 1, mobile: false }); }
async function goto(url) {
  await send('Page.navigate', { url: 'about:blank' }); await sleep(60);
  reqs.clear(); exceptions = []; consoleErrors = [];
  const loaded = new Promise((r) => loadWaiters.push(r));
  await send('Page.navigate', { url });
  await Promise.race([loaded, sleep(15000)]);
  const alvo = url.split('#')[0];
  for (let i = 0; i < 150; i++) {
    const ok = await ev(`document.readyState === 'complete' && location.href.split('#')[0] === ${JSON.stringify(alvo)}`).catch(() => false);
    if (ok) break;
    await sleep(100);
  }
  await sleep(150);
}
async function freshVisit(page, w, h, cookie, noJs = false) {
  await send('Emulation.setScriptExecutionDisabled', { value: false });
  await setViewport(w, h);
  await send('Network.clearBrowserCookies');
  if (cookie) await send('Network.setCookie', { name: 'scd_consent', value: cookie, url: BASE + '/' });
  if (noJs) await send('Emulation.setScriptExecutionDisabled', { value: true });
  await goto(BASE + '/' + page[1]);
  await sleep(200);
  // sem cookie e com JavaScript o aviso tem de abrir: espera que ele apareça (a abertura roda depois da carga)
  if (cookie === null && !noJs) await ev(`(async () => { for (let i = 0; i < 40; i++) { const b = document.getElementById('consent-banner'); if (b && !b.hidden && getComputedStyle(b).display !== 'none') return true; await new Promise((r) => setTimeout(r, 75)); } return false; })()`);
}
const raf2 = () => ev('new Promise((r) => requestAnimationFrame(() => requestAnimationFrame(r)))');
async function press(k, shift = false) {
  const spec = { Tab: [9, 'Tab', null], Enter: [13, 'Enter', '\r'], Space: [32, ' ', ' '], Escape: [27, 'Escape', null] }[k];
  const base = { key: spec[1], code: k === 'Space' ? 'Space' : spec[1], windowsVirtualKeyCode: spec[0], nativeVirtualKeyCode: spec[0], modifiers: shift ? 8 : 0 };
  await send('Input.dispatchKeyEvent', { type: spec[2] ? 'keyDown' : 'rawKeyDown', ...base, ...(spec[2] ? { text: spec[2] } : {}) });
  await send('Input.dispatchKeyEvent', { type: 'keyUp', ...base });
}
async function clickAt(x, y) {
  await send('Input.dispatchMouseEvent', { type: 'mouseMoved', x, y });
  await send('Input.dispatchMouseEvent', { type: 'mousePressed', x, y, button: 'left', clickCount: 1 });
  await send('Input.dispatchMouseEvent', { type: 'mouseReleased', x, y, button: 'left', clickCount: 1 });
}
async function clickSel(sel, idx = 0) {
  const c = await ev(`(() => { const e = document.querySelectorAll(${JSON.stringify(sel)})[${idx}]; if (!e) return null; e.scrollIntoView({ block: 'center' }); const b = e.getBoundingClientRect(); return { x: b.left + b.width / 2, y: b.top + b.height / 2, w: b.width, h: b.height }; })()`);
  if (!c || !c.w) return false;
  await sleep(60); await clickAt(c.x, c.y); return true;
}
async function clickNav(sel, idx = 0) {
  const p = new Promise((r) => loadWaiters.push(r));
  const ok = await clickSel(sel, idx);
  if (!ok) return { clicked: false };
  await Promise.race([p, sleep(6000)]); await sleep(250);
  return { clicked: true };
}
async function scrollSweep() {
  const [h, ih] = await ev('[document.documentElement.scrollHeight, innerHeight]');
  const st = Math.max(200, Math.round(ih * 0.6));
  for (let y = 0; y <= h; y += st) { await ev(`window.scrollTo(0, ${y})`); await sleep(140); }
  await ev('window.scrollTo(0, 1e7)'); await sleep(900); await ev('window.scrollTo(0, 0)'); await sleep(250);
}
const px = (s) => parseFloat(s);
// espera as animações de entrada: medir no meio de uma lê posições e cores que não ficam na tela
const semAnimacao = () => ev(`(async () => { for (let i = 0; i < 40; i++) { if (document.getAnimations().every((a) => a.playState !== 'running')) return true; await new Promise((r) => setTimeout(r, 100)); } return false; })()`);

// ---------------------------------------------------------------------------------------------
// L: layout, valores, imagens, console
// ---------------------------------------------------------------------------------------------
const VALORES = {
  home: {
    textos: [['h1', 'Divida as despesas. Controle seus gastos.'], ['#exemplo', 'R$ 300'], ['#exemplo', 'R$ 100'], ['#exemplo', 'R$ 200'],
      ['#viagem-todos', 'R$ 900'], ['#viagem-todos', 'R$ 300'], ['#viagem-parcial', 'R$ 240'], ['#viagem-parcial', 'R$ 80'], ['#viagem-parcial', 'R$ 160'],
      ['.hero', `até ${LIMIT} grupos`]],
    contagens: [['#duvidas details', 10], ['figure.screen', 3], ['.journey', 2], ['#pilares .pillar', 2]],
  },
  recursos: { textos: [['h1', '']], ids: ['grupos', 'divisao', 'saldos-e-acerto', 'meus-gastos', 'contato-e-avisos'], contagens: [['.resource-block', 5]] },
  precos: { textos: [['.free-terms', `até ${LIMIT}`]], contagens: [['.plan-grid .plan-cta', 2], ['.free-term', 2]] },
  ajuda: { textos: [['h1', '']], ids: ['rateio-parcial', 'parcelas', 'saldos', 'adiantar-parcela'], contagens: [] },
  guias: { textos: [['h1', 'Guias para dividir despesas']], ids: [], contagens: [['.guide-list .guide-card', 4]] },
  guia: { textos: [['h1', 'Como dividir despesas de viagem em grupo'], ['.guide-article', 'R$ 1.760,00'], ['.guide-article', 'R$ 330,00']], ids: [], contagens: [['.guide-article table', 4], ['.guide-cta a[data-track="signup_click"]', 1]] },
  'guia-republica': { textos: [['h1', 'Como dividir aluguel e contas da casa em uma república'], ['.guide-article', 'R$ 3.280,00'], ['.guide-article', 'R$ 1.580,00']], ids: [], contagens: [['.guide-article table', 4], ['.guide-cta a[data-track="signup_click"]', 1]] },
  'guia-pix': { textos: [['h1', 'Como acertar despesas em grupo pelo Pix'], ['.guide-article', 'R$ 2.040,00'], ['.guide-article', 'R$ 540,00']], ids: [], contagens: [['.guide-article table', 3], ['.guide-cta a[data-track="signup_click"]', 1]] },
  'guia-calculo': { textos: [['h1', 'Como calcular quem deve a quem quando várias pessoas pagam'], ['.guide-article', 'R$ 860,00'], ['.guide-article', 'R$ 245,00']], ids: [], contagens: [['.guide-article table', 3], ['.guide-cta a[data-track="signup_click"]', 1]] },
};
function inLayout(vals, limit) {
  const de = document.documentElement; const out = {};
  out.innerW = innerWidth; out.scrollW = de.scrollWidth; out.bodyScrollW = document.body.scrollWidth;
  const ban = document.getElementById('consent-banner');
  out.offenders = [...document.querySelectorAll('body *')].filter((e) => { if (ban && ban.contains(e)) return false; const b = e.getBoundingClientRect(); return b.width > 1 && b.height > 1 && vis(e) && (b.right > innerWidth + 1 || b.left < -1); }).slice(0, 6).map((e) => lab(e) + ' [' + Math.round(e.getBoundingClientRect().left) + '..' + Math.round(e.getBoundingClientRect().right) + ']');
  out.clipped = [...document.querySelectorAll('body *')].filter((e) => { if (ban && ban.contains(e)) return false; if (e.scrollWidth <= e.clientWidth + 1 || e.clientWidth === 0) return false; const cs = getComputedStyle(e); if (cs.display === 'inline') return false; if (/auto|scroll/.test(cs.overflowX)) return false; return vis(e); }).slice(0, 6).map((e) => lab(e) + ' sw=' + e.scrollWidth + ' cw=' + e.clientWidth);
  const h1 = [...document.querySelectorAll('h1')]; out.h1 = { n: h1.length, vis: h1.length === 1 && vis(h1[0]), text: h1[0] ? txt(h1[0], 60) : '', lines: h1[0] ? nlines(h1[0]) : 0, right: h1[0] ? Math.round(h1[0].getBoundingClientRect().right) : 0 };
  // valores: visíveis, e cada "R$ n" numa linha só
  out.faltam = []; const visibleText = (sel) => [...document.querySelectorAll(sel)].filter(vis).map((e) => (e.innerText || '').replace(/[\u00a0\s]+/g, ' ')).join(' | ');
  for (const [sel, t] of vals.textos || []) { const v = visibleText(sel); if (t === '' ? v.trim() === '' : !v.toLowerCase().includes(t.toLowerCase())) out.faltam.push(sel + ' ⊅ ' + t); }
  for (const idv of vals.ids || []) { const e = document.getElementById(idv); if (!e || !(vis(e) || [...e.querySelectorAll('*')].some(vis))) out.faltam.push('#' + idv); }
  for (const [sel, n] of vals.contagens || []) { const c = document.querySelectorAll(sel).length; if (c !== n) out.faltam.push(sel + ' = ' + c + ' (esperado ' + n + ')'); }
  out.rsQuebrado = []; out.rsTotal = 0;
  const w = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
  while (w.nextNode()) {
    const t = w.currentNode; const p = t.parentElement; if (!p || !vis(p) || /^(SCRIPT|STYLE|NOSCRIPT)$/.test(p.tagName)) continue;
    const re = /R\$[\s\u00a0]*\d[\d.,]*/g; let m;
    while ((m = re.exec(t.nodeValue))) {
      out.rsTotal++;
      const r = document.createRange(); r.setStart(t, m.index); r.setEnd(t, m.index + m[0].length);
      const tops = new Set([...r.getClientRects()].filter((x) => x.width > 0).map((x) => Math.round(x.top)));
      if (tops.size > 1) out.rsQuebrado.push(m[0] + ' em ' + lab(p));
    }
  }
  // imagens
  out.imgs = [...document.images].map((im) => { const cs = getComputedStyle(im); const r = im.getBoundingClientRect(); const dw = +im.getAttribute('width'), dh = +im.getAttribute('height');
    return { src: (im.getAttribute('src') || '').split('/').pop(), alt: (im.getAttribute('alt') || '').length, deco: im.getAttribute('aria-hidden') === 'true' && im.getAttribute('alt') === '', fit: cs.objectFit, complete: im.complete, nw: im.naturalWidth, nh: im.naturalHeight, dw, dh, rw: Math.round(r.width), rh: Math.round(r.height), cw: im.clientWidth, ch: im.clientHeight, vis: vis(im), loading: im.getAttribute('loading'),
      ratioRendered: r.height ? +(r.width / r.height).toFixed(3) : 0, ratioDecl: dh ? +(dw / dh).toFixed(3) : 0, lazyFar: r.top + scrollY > innerHeight * 2 }; });
  // alvos de toque: botões, resumos, alternador do menu; alvo < 24 px passa se o círculo de 24 px não toca outro alvo
  const todos = [...document.querySelectorAll('a[href], button, summary, input, select, textarea')].filter((e) => vis(e) && !(ban && ban.contains(e)));
  const rc = (e) => { const r = e.getBoundingClientRect(); return { l: r.left, t: r.top, r: r.right, b: r.bottom, w: r.width, h: r.height, cx: (r.left + r.right) / 2, cy: (r.top + r.bottom) / 2 }; };
  out.alvos = [...document.querySelectorAll('.btn, summary, .nav-toggle, button')].filter((e) => vis(e) && !(ban && ban.contains(e))).map((e) => {
    const a = rc(e); let excecao = false;
    if (a.h < 24 || a.w < 24) {
      const L = Math.min(a.l, a.cx - 12), R = Math.max(a.r, a.cx + 12), T = Math.min(a.t, a.cy - 12), B = Math.max(a.b, a.cy + 12);
      excecao = !todos.some((o) => o !== e && !e.contains(o) && !o.contains(e) && (() => { const q = rc(o); return q.l < R && q.r > L && q.t < B && q.b > T; })());
    }
    return { l: lab(e), h: Math.round(a.h), w: Math.round(a.w), excecao };
  });
  out.canon = (document.querySelector('link[rel=canonical]') || {}).href || '';
  out.og = (document.querySelector('meta[property="og:url"]') || {}).content || '';
  return out;
}
async function groupL() {
  for (const [p, s] of combos()) {
    const k = key(p, s);
    try {
      await freshVisit(p, s[0], s[1], 'denied');
      const L = await run(inLayout, VALORES[p[0]], LIMIT);
      const errs = [...exceptions, ...consoleErrors];
      item(`L1 ${k}`, 'sem rolagem horizontal e nada fora da janela', L.scrollW <= L.innerW && L.bodyScrollW <= L.innerW && L.offenders.length === 0, `sw=${L.scrollW}/${L.innerW} fora=${L.offenders.join('; ')}`);
      item(`L2 ${k}`, 'nenhum bloco com conteúdo vazando (scrollWidth > clientWidth)', L.clipped.length === 0, L.clipped.join('; '));
      item(`L3 ${k}`, 'um H1 visível, dentro da janela', L.h1.vis && L.h1.right <= L.innerW && L.h1.text.length > 5, JSON.stringify(L.h1));
      item(`L4 ${k}`, 'valores e blocos do contrato visíveis', L.faltam.length === 0, L.faltam.join('; '));
      item(`L5 ${k}`, `todo "R$ n" numa linha só (${L.rsTotal} valores)`, L.rsQuebrado.length === 0, L.rsQuebrado.slice(0, 4).join('; '));
      const badImg = L.imgs.filter((i) => !i.complete || i.nw === 0 ? i.vis && !i.loading : false);
      const imgProb = L.imgs.filter((i) => (i.complete && i.nw > 0) && (i.dw > 0 ? (i.nw !== i.dw || i.nh !== i.dh || i.rw > i.nw + 0.5 || (i.vis && Math.abs(i.cw * i.dh / i.dw - i.ch) > 1) || (i.alt < 10 && !i.deco)) : (i.rw > i.nw + 0.5 || (i.vis && i.fit === 'fill' && Math.abs(i.cw * i.nh / i.nw - i.ch) > 1) || (i.alt === 0 && !i.deco))));
      item(`L6 ${k}`, `imagens (${L.imgs.length}): tamanho declarado = real (quando há), sem ampliar, proporção mantida, alt`, imgProb.length === 0 && badImg.length === 0, JSON.stringify([...imgProb, ...badImg]).slice(0, 300));
      const peq = L.alvos.filter((a) => (a.h < 24 || a.w < 24) && !a.excecao); const menos44 = L.alvos.filter((a) => a.h < 44);
      item(`L7 ${k}`, 'botões, resumos e alternador com alvo ≥ 24 px, ou sem outro alvo dentro de 24 px (WCAG 2.2, 2.5.8)', peq.length === 0, JSON.stringify(peq.slice(0, 4)));
      info(`L6 ${k}`, { semTamanhoDeclarado: L.imgs.filter((i) => !i.dw).map((i) => i.src + ' ' + i.rw + 'x' + i.rh) });
      info(`L7 ${k}`, { controles: L.alvos.length, abaixo44: menos44.length, menorAltura: Math.min(...L.alvos.map((a) => a.h)), abaixo24PorExcecao: L.alvos.filter((a) => (a.h < 24 || a.w < 24) && a.excecao).map((a) => a.l + ' ' + a.h + 'x' + a.w) });
      item(`L8 ${k}`, 'console sem erro nem exceção', errs.length === 0, errs.join(' | '));
      const ext = [...reqs.values()].filter((r) => !r.url.startsWith(BASE) && !r.url.startsWith('data:'));
      const ruim = [...reqs.values()].filter((r) => r.url.startsWith(BASE) && ((r.status || 0) >= 400 || r.failed));
      item(`L9 ${k}`, 'nenhum pedido externo antes da escolha; nenhuma requisição local com erro', ext.length === 0 && ruim.length === 0, JSON.stringify([...ext, ...ruim].map((r) => r.url + ' ' + (r.status || r.failed))).slice(0, 300));
      const okCanon = /^https:\/\/[^/]+\//.test(L.canon) && !/127\.0\.0\.1|localhost/.test(L.canon) && L.canon === L.og;
      item(`L10 ${k}`, 'canonical e og:url absolutos, em https, iguais e sem host local', okCanon, `${L.canon} | ${L.og}`);
      if (k === 'home@390') info('canonical home', L.canon);
    } catch (e) { item(`L ${k}`, 'groupL', false, e.message); }
  }
}

// ---------------------------------------------------------------------------------------------
// H: cabeçalho, menu e CTAs (JS ligado)
// ---------------------------------------------------------------------------------------------
function inHeader() {
  const q = (s) => document.querySelector(s);
  const toggle = q('.nav-toggle'); const list = q('#main-nav-list'); const de = document.documentElement;
  const cta = q('.header-actions .btn'); const entrar = q('.header-actions .link-action');
  const rect = (e) => { if (!e) return null; const r = e.getBoundingClientRect(); return { l: Math.round(r.left), r: Math.round(r.right), t: Math.round(r.top), b: Math.round(r.bottom), h: Math.round(r.height), w: Math.round(r.width) }; };
  return { toggleVis: toggle ? vis(toggle) : false, expanded: toggle && toggle.getAttribute('aria-expanded'), controls: toggle && toggle.getAttribute('aria-controls'), label: toggle && toggle.getAttribute('aria-label'),
    dataNav: de.getAttribute('data-nav'), listVis: list ? vis(list) : false, links: [...document.querySelectorAll('#main-nav-list a')].map((a) => ({ t: txt(a, 24), href: a.getAttribute('href'), vis: vis(a), r: rect(a), cur: a.getAttribute('aria-current') })),
    cta: cta && { t: txt(cta, 30), href: cta.getAttribute('href'), vis: vis(cta), r: rect(cta), track: cta.getAttribute('data-track') },
    entrar: entrar && { t: txt(entrar, 20), href: entrar.getAttribute('href'), vis: vis(entrar), r: rect(entrar) },
    headerH: Math.round(q('.site-header').getBoundingClientRect().height), innerW: innerWidth, active: document.activeElement && lab(document.activeElement) };
}
async function groupH() {
  for (const [p, s] of combos()) {
    const k = key(p, s);
    try {
      await freshVisit(p, s[0], s[1], 'denied');
      const H = await run(inHeader);
      const mobile = s[0] <= 640;
      const semBotao = p[0] === 'home' && s[0] <= 640; // regra de style.css: a home já tem o botão do hero na primeira dobra
      const botaoOk = !!H.cta && H.cta.t === 'Criar conta grátis' && H.cta.href === '/app/cadastro' && H.cta.track === 'signup_click';
      item(`H1 ${k}`, semBotao ? 'home no celular: botão do cabeçalho oculto de propósito, mas presente com destino e data-track certos' : 'CTA "Criar conta grátis" visível, na janela, para /app/cadastro, com data-track',
        semBotao ? (botaoOk && !H.cta.vis) : (botaoOk && H.cta.vis && H.cta.r.r <= H.innerW && H.cta.r.l >= 0), JSON.stringify(H.cta));
      if (semBotao) {
        const hero = await ev(`(() => { const e = document.querySelector('a[data-track-value="hero"]'); if (!e) return null; const r = e.getBoundingClientRect(); return { t: (e.textContent || '').trim().replace(/\\s+/g, ' '), href: e.getAttribute('href'), top: Math.round(r.top), bottom: Math.round(r.bottom), ih: innerHeight, vis: r.width > 0 }; })()`);
        item(`H1b ${k}`, 'home no celular: o botão do hero, que substitui o do cabeçalho, está na primeira tela (sem aviso)', !!hero && hero.vis && hero.href === '/app/cadastro' && hero.bottom <= hero.ih && hero.top >= 0, JSON.stringify(hero));
      }
      item(`H2 ${k}`, '"Entrar" visível, na janela, para /app/', !!H.entrar && H.entrar.vis && H.entrar.r.r <= H.innerW && H.entrar.t === 'Entrar' && H.entrar.href === '/app/', JSON.stringify(H.entrar));
      if (mobile) {
        item(`H3 ${k}`, 'celular: alternador visível, menu recolhido, aria-expanded=false, aria-controls resolve', H.toggleVis && H.dataNav === 'collapsed' && !H.listVis && H.expanded === 'false' && H.controls === 'main-nav-list', JSON.stringify({ tv: H.toggleVis, dn: H.dataNav, lv: H.listVis, ex: H.expanded }));
        await clickSel('.nav-toggle'); await sleep(250);
        const O = await run(inHeader);
        const fora = O.links.filter((l) => !l.vis || l.r.r > O.innerW || l.r.l < 0);
        item(`H4 ${k}`, `celular: abre ao clicar (aria-expanded=true, data-nav=open), ${O.links.length} links visíveis dentro da janela`, O.expanded === 'true' && O.dataNav === 'open' && O.listVis && O.links.length >= 4 && fora.length === 0 && /Fechar/.test(O.label), JSON.stringify({ ex: O.expanded, dn: O.dataNav, fora, label: O.label }));
        const sc = await ev('document.documentElement.scrollWidth <= innerWidth');
        item(`H5 ${k}`, 'celular: menu aberto sem rolagem horizontal', sc, '');
        await ev(`document.querySelector('#main-nav-list a').focus()`); await sleep(60);
        await press('Escape'); await sleep(250);
        const C = await run(inHeader);
        item(`H6 ${k}`, 'celular: com o foco num link do menu, Escape fecha o menu e devolve o foco ao alternador', C.dataNav === 'collapsed' && C.expanded === 'false' && /nav-toggle/.test(C.active), JSON.stringify({ dn: C.dataNav, ex: C.expanded, active: C.active }));
      } else {
        const todos = H.links.every((l) => l.vis && l.r.r <= H.innerW);
        item(`H3 ${k}`, 'largo: sem alternador, links do menu todos visíveis em linha', !H.toggleVis && H.listVis && todos && H.links.length >= 4, JSON.stringify({ tv: H.toggleVis, lv: H.listVis, n: H.links.length }));
      }
      const atual = H.links.filter((l) => l.cur === 'page').length;
      item(`H7 ${k}`, 'menu marca no máximo uma página corrente (aria-current)', atual <= 1, `n=${atual}`);
      info(`H ${k}`, { headerH: H.headerH });
    } catch (e) { item(`H ${k}`, 'groupH', false, e.message); }
  }
}

// ---------------------------------------------------------------------------------------------
// J: sem JavaScript
// ---------------------------------------------------------------------------------------------
function inNoJs() {
  const q = (s) => document.querySelector(s); const de = document.documentElement;
  const toggle = q('.nav-toggle'); const ban = document.getElementById('consent-banner');
  const cta = q('.header-actions .btn'); const entrar = q('.header-actions .link-action');
  const links = [...document.querySelectorAll('#main-nav-list a')];
  const hero = [...document.querySelectorAll('main .btn-primary')].filter(vis);
  const dets = [...document.querySelectorAll('details')];
  return { scrollW: de.scrollWidth, innerW: innerWidth, dataNav: de.getAttribute('data-nav'), toggleVis: toggle ? vis(toggle) : false, linksVis: links.filter(vis).length, linksN: links.length,
    linksFora: links.filter((a) => { const r = a.getBoundingClientRect(); return r.right > innerWidth + 1; }).length,
    ctaVis: !!cta && vis(cta), ctaHref: cta && cta.getAttribute('href'), entrarVis: !!entrar && vis(entrar), entrarHref: entrar && entrar.getAttribute('href'),
    h1: document.querySelectorAll('h1').length, h1Vis: !!q('h1') && vis(q('h1')), heroCtas: hero.map((e) => e.getAttribute('href')),
    banner: ban ? { hidden: ban.hidden, vis: vis(ban) } : null, prop: de.style.getPropertyValue('--consent-space'), padBottom: getComputedStyle(document.body).paddingBottom,
    detN: dets.length, detOpen: dets.filter((d) => d.open).length, images: [...document.images].map((i) => ({ s: (i.getAttribute('src') || '').split('/').pop(), ok: i.complete && i.naturalWidth > 0 })) };
}
async function groupJ() {
  for (const [p, s] of combos()) {
    const k = key(p, s);
    try {
      await freshVisit(p, s[0], s[1], null, true);
      await scrollSweep();
      const J = await run(inNoJs);
      item(`J1 ${k}`, 'sem JS: sem rolagem horizontal, H1 visível', J.scrollW <= J.innerW && J.h1 === 1 && J.h1Vis, `sw=${J.scrollW}/${J.innerW}`);
      item(`J2 ${k}`, 'sem JS: menu empilhado/visível (todos os links), sem data-nav, nada fora da janela', J.dataNav === null && J.linksN >= 4 && J.linksVis === J.linksN && J.linksFora === 0, JSON.stringify({ dn: J.dataNav, vis: J.linksVis, n: J.linksN, fora: J.linksFora }));
      info(`J2 ${k}`, { alternadorVisivelSemJs: J.toggleVis });
      const semBotaoJ = p[0] === 'home' && s[0] <= 640;
      item(`J3 ${k}`, semBotaoJ ? 'sem JS: "Entrar" visível; botão do cabeçalho oculto de propósito na home do celular (destino certo)' : 'sem JS: "Entrar" e "Criar conta grátis" visíveis com os destinos certos',
        (semBotaoJ ? !J.ctaVis : J.ctaVis) && J.ctaHref === '/app/cadastro' && J.entrarVis && J.entrarHref === '/app/', JSON.stringify({ c: J.ctaHref, cv: J.ctaVis, e: J.entrarHref, ev: J.entrarVis }));
      item(`J4 ${k}`, 'sem JS: aviso de cookies oculto, sem espaço reservado', J.banner && J.banner.hidden && !J.banner.vis && J.prop === '' && px(J.padBottom) === 0, JSON.stringify({ b: J.banner, prop: J.prop, pad: J.padBottom }));
      item(`J5 ${k}`, p[0] === 'ajuda' ? 'sem JS: o Ajuda não tem botão de cadastro no conteúdo (só o do cabeçalho)' : 'sem JS: botões principais do conteúdo visíveis e todos para /app/cadastro', p[0] === 'ajuda' ? J.heroCtas.length === 0 : (J.heroCtas.length >= 1 && J.heroCtas.every((h) => h === '/app/cadastro')), JSON.stringify(J.heroCtas));
      item(`J6 ${k}`, 'sem JS: todas as imagens carregam', J.images.every((i) => i.ok), JSON.stringify(J.images.filter((i) => !i.ok)));
      if (p[0] === 'home') {
        const n = await ev('document.querySelectorAll("#duvidas details").length');
        let ok = true; let det = '';
        for (const i of [0, 4, 9]) {
          await clickSel('#duvidas details summary', i); await sleep(150);
          const a = await ev(`document.querySelectorAll("#duvidas details")[${i}].open`);
          await clickSel('#duvidas details summary', i); await sleep(150);
          const b = await ev(`document.querySelectorAll("#duvidas details")[${i}].open`);
          if (!(a === true && b === false)) { ok = false; det += ` #${i}:${a}/${b}`; }
        }
        item(`J7 ${k}`, `sem JS: perguntas (${n}) abrem e fecham ao clicar (nativo)`, n === 10 && ok, det);
      }
    } catch (e) { item(`J ${k}`, 'groupJ', false, e.message); }
  }
  await send('Emulation.setScriptExecutionDisabled', { value: false });
}

// ---------------------------------------------------------------------------------------------
// K: teclado
// ---------------------------------------------------------------------------------------------
function expectedFocusables() {
  const sel = 'a[href], button:not([disabled]), summary, input:not([type=hidden]):not([disabled]), select, textarea, [tabindex]';
  const all = [...document.querySelectorAll('*')];
  return { exp: [...document.querySelectorAll(sel)].filter((e) => { const t = e.getAttribute('tabindex'); if (t !== null && +t < 0) return false; if (e.tagName === 'SUMMARY' && e.parentElement.tagName === 'DETAILS' && e.parentElement.querySelector(':scope > summary') !== e) return false; if (e.tagName === 'SUMMARY' && e.parentElement.tagName !== 'DETAILS') return false; return vis(e); }).map((e) => all.indexOf(e)),
    posTab: [...document.querySelectorAll('[tabindex]')].filter((e) => +e.getAttribute('tabindex') > 0).length, total: all.length };
}
function describeFocus() {
  const a = document.activeElement;
  if (!a || a === document.body || a === document.documentElement) return { none: true };
  const r = a.getBoundingClientRect(); const cs = getComputedStyle(a);
  const ban = document.getElementById('consent-banner'); const bv = !!ban && !ban.hidden && getComputedStyle(ban).display !== 'none'; const br = bv ? ban.getBoundingClientRect() : null;
  const oc = parseColor(cs.outlineColor); const bg = bgs(a.parentElement || a);
  const outlineRatio = oc ? Math.min(...bg.list.map((b) => ratio(over(oc, b), b))) : 0;
  const order = [...document.querySelectorAll('*')].indexOf(a);
  return { order, label: lab(a) + ' ' + txt(a, 22), vis: vis(a), left: r.left, right: r.right, innerW: innerWidth, top: r.top, bottom: r.bottom, h: r.height, w: r.width, innerH: innerHeight,
    outlineStyle: cs.outlineStyle, outlineW: parseFloat(cs.outlineWidth), outlineRatio: +outlineRatio.toFixed(2), boxShadow: cs.boxShadow !== 'none', focusVisible: a.matches(':focus-visible'),
    inBanner: !!ban && ban.contains(a), bannerTop: br ? br.top : null, indet: bg.indet };
}
async function tabWalk(shift, max) {
  const seq = []; let left = false;
  for (let i = 0; i < max; i++) {
    await press('Tab', shift); await sleep(22);
    const f = await run(describeFocus);
    if (f.none) { left = true; if (seq.length > 2) break; else continue; }
    seq.push(f);
  }
  return { seq, left };
}
async function groupK() {
  const modos = [['fechado', 'denied', false], ['aberto', null, false]];
  for (const [p, s] of combos()) {
    for (const [nome, cookie] of modos) {
      const k = `${key(p, s)} ${nome}`;
      try {
        await freshVisit(p, s[0], s[1], cookie);
        await ev('document.activeElement && document.activeElement.blur(); window.scrollTo(0, 0)'); await raf2();
        const E = await run(expectedFocusables);
        const fwd = await tabWalk(false, E.exp.length + 12);
        const orders = fwd.seq.map((f) => f.order);
        const faltam = E.exp.filter((o) => !orders.includes(o)); const sobram = orders.filter((o) => !E.exp.includes(o));
        item(`K1 ${k}`, `Tab percorre todos os ${E.exp.length} controles visíveis, sem sobrar nem faltar`, faltam.length === 0 && sobram.length === 0 && orders.length >= 8, `visitados=${orders.length} faltam=${faltam.length} sobram=${sobram.length}`);
        const invis = fwd.seq.filter((f) => !f.vis || f.h === 0 || f.bottom <= 0 || f.top >= f.innerH || f.right <= 0 || f.left >= f.innerW);
        item(`K2 ${k}`, 'todo controle focado fica visível na janela', invis.length === 0, invis.slice(0, 3).map((f) => f.label + ' [' + Math.round(f.top) + '..' + Math.round(f.bottom) + ' x ' + Math.round(f.left) + '..' + Math.round(f.right) + ']').join(' | '));
        const semAnel = fwd.seq.filter((f) => !f.focusVisible || !((f.outlineStyle !== 'none' && f.outlineW >= 2) || f.boxShadow));
        item(`K3 ${k}`, 'todo controle focado mostra indicador (:focus-visible, contorno ≥ 2 px)', semAnel.length === 0, semAnel.slice(0, 3).map((f) => f.label + ' ' + f.outlineStyle + ' ' + f.outlineW).join(' | '));
        const fraco = fwd.seq.filter((f) => f.outlineStyle !== 'none' && f.outlineRatio < 3);
        item(`K4 ${k}`, 'contorno do foco com contraste ≥ 3:1 contra o fundo (WCAG 1.4.11)', fraco.length === 0, fraco.slice(0, 3).map((f) => f.label + ' ' + f.outlineRatio).join(' | '));
        info(`K4 ${k}`, { menorContrasteDoFoco: Math.min(...fwd.seq.map((f) => f.outlineRatio)), paradas: orders.length });
        let ordemOk = E.posTab === 0; for (let i = 1; i < orders.length; i++) if (orders[i] <= orders[i - 1]) ordemOk = false;
        item(`K5 ${k}`, 'ordem do foco = ordem do documento, sem tabindex positivo', ordemOk, `posTab=${E.posTab}`);
        item(`K6 ${k}`, 'Tab sai da página no fim (sem armadilha de foco)', fwd.left, `n=${orders.length}`);
        // de trás para a frente, a partir do último
        await ev(`(() => { const a = [...document.querySelectorAll('*')][${orders[orders.length - 1]}]; a.focus(); })()`); await sleep(80);
        const back = await tabWalk(true, orders.length + 6);
        const esperado = orders.slice(0, -1).reverse(); const obtido = back.seq.map((f) => f.order);
        const iguais = esperado.length === obtido.length && esperado.every((o, i) => o === obtido[i]);
        item(`K7 ${k}`, 'Shift+Tab percorre os mesmos controles em ordem inversa', iguais, `esp=${esperado.length} obt=${obtido.length}`);
        if (nome === 'aberto') {
          const sob = fwd.seq.filter((f) => !f.inBanner && f.bannerTop !== null && f.h > 0 && f.bottom > f.bannerTop + 0.5);
          item(`K8 ${k}`, 'aviso aberto: nenhum controle da página fica sob o aviso ao receber foco', sob.length === 0 && fwd.seq.some((f) => f.inBanner), sob.slice(0, 3).map((f) => f.label + ' [' + Math.round(f.top) + '..' + Math.round(f.bottom) + ' sob ' + Math.round(f.bannerTop) + ']').join(' | ') + ` banner=${fwd.seq.filter((f) => f.inBanner).length} paradas=${orders.length} saiu=${fwd.left}`);
          const sobBack = back.seq.filter((f) => !f.inBanner && f.bannerTop !== null && f.h > 0 && f.bottom > f.bannerTop + 0.5);
          item(`K9 ${k}`, 'aviso aberto, Shift+Tab: nenhum controle da página fica sob o aviso', sobBack.length === 0, sobBack.slice(0, 3).map((f) => f.label).join(' | '));
        }
      } catch (e) { item(`K ${k}`, 'groupK', false, e.message); }
    }
  }
  // sem JavaScript: 4 páginas × 390 e 1440
  for (const p of PAGES) for (const w of [390, 1440]) {
    if (SZ && !SZ.has(w)) continue;
    const s = SIZES_ALL.find((x) => x[0] === w); const k = `${p[0]}@${w} semJS`;
    try {
      await freshVisit(p, s[0], s[1], null, true);
      await ev('document.activeElement && document.activeElement.blur(); window.scrollTo(0, 0)'); await sleep(150);
      const E = await run(expectedFocusables);
      const fwd = await tabWalk(false, E.exp.length + 12); const orders = fwd.seq.map((f) => f.order);
      const faltam = E.exp.filter((o) => !orders.includes(o)); const sobram = orders.filter((o) => !E.exp.includes(o));
      // Primeira volta: os controles esperados, na ordem do documento. Depois do último, Tab sai da página ou
      // volta ao primeiro controle (o Chrome sem janela em primeiro plano às vezes volta em vez de sair): o que
      // não pode é parar em outro lugar, como numa armadilha de foco.
      const volta1 = fwd.seq.slice(0, E.exp.length); const prox = fwd.seq[E.exp.length];
      const semArmadilha = fwd.left || (!!prox && prox.order === orders[0]);
      const subs = { primeiraVolta: volta1.length === E.exp.length && volta1.every((f, i) => f.order === E.exp[i]), semArmadilha, vis: volta1.every((f) => f.vis), fv: volta1.every((f) => f.focusVisible), outline: volta1.every((f) => f.outlineStyle !== 'none') };
      const quem = volta1.filter((f) => !f.vis || !f.focusVisible || f.outlineStyle === 'none').map((f) => f.label + ' ' + f.outlineStyle + ' fv=' + f.focusVisible).slice(0, 3);
      item(`K10 ${k}`, `sem JS: Tab percorre os ${E.exp.length} controles, na ordem, todos visíveis e com indicador, e depois sai ou volta ao primeiro`, faltam.length === 0 && sobram.length === 0 && Object.values(subs).every(Boolean), `n=${orders.length} saiu=${fwd.left} ${JSON.stringify(subs)} ${quem.join(' | ')}`);
    } catch (e) { item(`K10 ${k}`, 'groupK semJS', false, e.message); }
  }
  await send('Emulation.setScriptExecutionDisabled', { value: false });
}

// ---------------------------------------------------------------------------------------------
// C: contraste
// ---------------------------------------------------------------------------------------------
function contrastSweep() {
  const res = { n: 0, nPseudo: 0, fails: [], indet: [], min: null, minUi: null, logo: [] };
  const seen = new Set(); const els = [];
  const w = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
  while (w.nextNode()) { const t = w.currentNode; if (!t.nodeValue.trim()) continue; const p = t.parentElement; if (!p || seen.has(p)) continue; if (/^(SCRIPT|STYLE|NOSCRIPT)$/.test(p.tagName)) continue; seen.add(p); els.push(p); }
  const consider = (target, fg, size, weight, el, pseudo, ui) => {
    const large = size >= 24 || (size >= 18.66 && weight >= 700); const thr = ui ? 3 : (large ? 3 : 4.5);
    const { list, indet } = bgs(el); const op = opacityOf(el);
    if (indet) { res.indet.push({ el: lab(el) + pseudo, text: txt(el, 20) }); return; }
    const fa = { ...fg, a: fg.a * op }; const r = Math.min(...list.map((b) => ratio(over(fa, b), b)));
    const o = { el: lab(el) + pseudo, text: target, ratio: +r.toFixed(2), thr, size: Math.round(size), w: weight };
    if (el.closest('.logo')) { res.logo.push(o); return; } // logotipo e nome da marca: sem exigência de contraste (WCAG 1.4.3)
    if (r < thr && list.length > 1 && !pseudo) { window.__csn = (window.__csn || 0) + 1; el.setAttribute('data-cs', window.__csn); o.cs = window.__csn; o.fg = fa; }
    if (pseudo) res.nPseudo++; else res.n++;
    if (!ui && (!res.min || r < res.min.ratio)) res.min = o;
    if (ui && (!res.minUi || r < res.minUi.ratio)) res.minUi = o;
    if (r < thr) res.fails.push(o);
  };
  for (const p of els) {
    if (!vis(p)) continue; const cs = getComputedStyle(p); const fg = parseColor(cs.color); if (!fg) continue;
    consider(txt(p, 28), fg, parseFloat(cs.fontSize), parseInt(cs.fontWeight, 10) || 400, p, '', false);
  }
  for (const e of document.querySelectorAll('body *')) for (const ps of ['::before', '::after']) {
    const pc = getComputedStyle(e, ps); const c = pc.content;
    if (!c || c === 'none' || c === 'normal' || c === '""' || c === "''") continue;
    if (!vis(e)) continue;
    const fg = parseColor(pc.color); if (!fg) continue;
    const alfa = /[A-Za-zÀ-ú0-9]|counter\(/.test(c);
    let el = e; let bgOwn = parseColor(pc.backgroundColor);
    if (bgOwn && bgOwn.a > 0) {
      // fundo do próprio pseudo-elemento: composição sobre o fundo do elemento
      const { list, indet } = bgs(e); if (indet) continue; const fa = { ...fg, a: fg.a };
      const r = Math.min(...list.map((b) => { const bb = over(bgOwn, b); return ratio(over(fa, bb), bb); }));
      res.nPseudo++; const o = { el: lab(e) + ps, text: c.slice(0, 16), ratio: +r.toFixed(2), thr: alfa ? 4.5 : 3, size: Math.round(parseFloat(pc.fontSize)), w: parseInt(pc.fontWeight, 10) || 400 };
      const large = o.size >= 24 || (o.size >= 18.66 && o.w >= 700); if (alfa && large) o.thr = 3;
      if (!res.min || r < res.min.ratio) res.min = o; if (r < o.thr) res.fails.push(o);
    } else consider(c.slice(0, 16), fg, parseFloat(pc.fontSize), parseInt(pc.fontWeight, 10) || 400, el, ps, !alfa);
  }
  return res;
}
async function pixelRatio(b64, fg) {
  const bin = atob(b64); const u = new Uint8Array(bin.length); for (let i = 0; i < bin.length; i++) u[i] = bin.charCodeAt(i);
  const bmp = await createImageBitmap(new Blob([u], { type: 'image/png' }));
  const c = document.createElement('canvas'); c.width = bmp.width; c.height = bmp.height;
  const x = c.getContext('2d', { willReadFrequently: true }); x.drawImage(bmp, 0, 0);
  const d = x.getImageData(0, 0, c.width, c.height).data; let worst = Infinity;
  for (let i = 0; i < d.length; i += 4) { const bg = { r: d[i], g: d[i + 1], b: d[i + 2], a: 1 }; const r = ratio(over(fg, bg), bg); if (r < worst) worst = r; }
  return +worst.toFixed(2);
}
function colorPair(sel) {
  const e = document.querySelector(sel); if (!e) return null;
  const cs = getComputedStyle(e); const fg = parseColor(cs.color); const { list, indet } = bgs(e);
  if (!fg || indet) return { indet: true };
  const r = Math.min(...list.map((b) => ratio(over(fg, b), b)));
  const bo = parseColor(cs.borderTopColor); const bw = parseFloat(cs.borderTopWidth);
  const rb = bo && bw > 0 && cs.borderTopStyle !== 'none' ? Math.min(...bgs(e.parentElement || e).list.map((b) => ratio(over(bo, b), b))) : null;
  return { r: +r.toFixed(2), rBorda: rb ? +rb.toFixed(2) : null, size: parseFloat(cs.fontSize), w: parseInt(cs.fontWeight, 10), vis: vis(e) };
}
const ESTADOS = [
  ['.header-actions .btn-primary', 'CTA do cabeçalho'], ['.header-actions .link-action', '"Entrar"'], ['.main-nav a', 'link do menu'],
  ['.hero-ctas .btn-primary', 'CTA principal da home'], ['.hero-ctas .btn-outline', 'CTA secundário da home'], ['.pillar-links a', 'link de pilar'],
  ['.faq-entry summary', 'pergunta'], ['.plan-cta', 'CTA de plano'], ['.screen figcaption a', 'link da figura'], ['.legal-footer a', 'link do rodapé'],
];
async function groupC() {
  for (const [p, s] of combos()) {
    const k = key(p, s);
    try {
      await freshVisit(p, s[0], s[1], 'denied');
      await semAnimacao(); await sleep(150);
      const C = await run(contrastSweep);
      // texto sobre degradê: o pior caso do degradê pode ser pessimista; mede nos pixels reais atrás do texto
      const salvos = [];
      for (const f of C.fails.filter((x) => x.cs)) {
        const rc = await ev(`(() => { const e = document.querySelector('[data-cs="${f.cs}"]'); e.scrollIntoView({ block: 'center' }); const r = e.getBoundingClientRect(); return { x: r.left + scrollX, y: r.top + scrollY, w: r.width, h: r.height }; })()`);
        await sleep(80);
        await ev(`(() => { const st = document.createElement('style'); st.id = '__hide'; st.textContent = '*, *::before, *::after { color: transparent !important; text-shadow: none !important; -webkit-text-fill-color: transparent !important; }'; document.head.appendChild(st); })()`);
        await sleep(80);
        const shot = await send('Page.captureScreenshot', { format: 'png', captureBeyondViewport: true, clip: { x: rc.x, y: rc.y, width: Math.max(1, rc.w), height: Math.max(1, rc.h), scale: 1 } });
        await ev(`document.getElementById('__hide').remove()`);
        f.rPixel = await run(pixelRatio, shot.data, f.fg);
        if (f.rPixel >= f.thr) salvos.push({ el: f.el, text: f.text, pior: f.ratio, pixel: f.rPixel });
      }
      const reais = C.fails.filter((f) => (f.rPixel ?? f.ratio) < f.thr).map((f) => ({ el: f.el, text: f.text, ratio: f.rPixel ?? f.ratio, thr: f.thr, size: f.size, w: f.w }));
      item(`C1 ${k}`, `contraste de texto (${C.n} textos + ${C.nPseudo} pseudo-elementos; logotipo isento): ≥ 4,5:1, ou ≥ 3:1 se grande`, reais.length === 0, JSON.stringify(reais.slice(0, 5)));
      info(`C1 ${k}`, { n: C.n, pseudo: C.nPseudo, menor: C.min, menorGrafico: C.minUi, indeterminados: C.indet.length, indetEx: C.indet.slice(0, 3), logotipoIsento: C.logo.length, reprovadosNoPiorCasoQuePassamNosPixels: salvos, reais });
    } catch (e) { item(`C ${k}`, 'groupC', false, e.message); }
  }
  // estados: hover, foco, ativo, em 1440 e 390
  for (const p of PAGES) for (const w of [390, 1440]) {
    if (SZ && !SZ.has(w)) continue;
    const s = SIZES_ALL.find((x) => x[0] === w); const k = `${p[0]}@${w}`;
    try {
      await freshVisit(p, s[0], s[1], 'denied');
      await ev('(() => { const t = document.querySelector(".nav-toggle"); if (t && getComputedStyle(t).display !== "none") t.click(); })()'); await sleep(200);
      const falhas = []; let medidos = 0;
      for (const [sel, nome] of ESTADOS) {
        const existe = await ev(`!!document.querySelector(${JSON.stringify(sel)})`); if (!existe) continue;
        for (const st of [[], ['hover'], ['focus', 'focus-visible'], ['active'], ['hover', 'focus']]) {
          const { root } = await send('DOM.getDocument', { depth: 0 });
          const { nodeId } = await send('DOM.querySelector', { nodeId: root.nodeId, selector: sel });
          if (!nodeId) continue;
          await send('CSS.forcePseudoState', { nodeId, forcedPseudoClasses: st });
          const r = await run(colorPair, sel);
          await send('CSS.forcePseudoState', { nodeId, forcedPseudoClasses: [] });
          if (!r || r.indet || !r.vis) continue; medidos++;
          const large = r.size >= 24 || (r.size >= 18.66 && r.w >= 700);
          if (r.r < (large ? 3 : 4.5)) falhas.push(`${nome} [${st.join('+') || 'repouso'}] ${r.r}`);
        }
      }
      item(`C2 ${k}`, `contraste dos controles em repouso, hover, foco e ativo (${medidos} medidas)`, falhas.length === 0 && medidos > 8, falhas.slice(0, 4).join(' | ') + ` n=${medidos}`);
    } catch (e) { item(`C2 ${k}`, 'groupC estados', false, e.message); }
  }
}

// ---------------------------------------------------------------------------------------------
// R: movimento reduzido
// ---------------------------------------------------------------------------------------------
function motionSweep() {
  const found = []; const dur = (s) => s.split(',').map((x) => { x = x.trim(); return x.endsWith('ms') ? parseFloat(x) / 1000 : parseFloat(x); });
  const all = [document.documentElement, ...document.querySelectorAll('body, body *')];
  for (const e of all) for (const ps of [null, '::before', '::after']) {
    const cs = ps ? getComputedStyle(e, ps) : getComputedStyle(e);
    const td = dur(cs.transitionDuration); const tp = cs.transitionProperty;
    if (tp !== 'none' && td.some((d) => d > 0) && (!ps || cs.content !== 'none')) found.push(lab(e) + (ps || '') + ' transição ' + cs.transitionProperty.slice(0, 30) + ' ' + cs.transitionDuration);
    if (cs.animationName !== 'none' && dur(cs.animationDuration).some((d) => d > 0) && (!ps || cs.content !== 'none')) found.push(lab(e) + (ps || '') + ' animação ' + cs.animationName);
  }
  const de = getComputedStyle(document.documentElement);
  return { found: [...new Set(found)], scrollBehavior: de.scrollBehavior, mq: matchMedia('(prefers-reduced-motion: reduce)').matches };
}
async function groupR() {
  for (const p of PAGES) for (const w of [390, 1440]) {
    if (SZ && !SZ.has(w)) continue;
    const s = SIZES_ALL.find((x) => x[0] === w); const k = `${p[0]}@${w}`;
    try {
      await send('Emulation.setEmulatedMedia', { features: [{ name: 'prefers-reduced-motion', value: 'no-preference' }] });
      await freshVisit(p, s[0], s[1], 'denied'); await sleep(900);
      const N = await run(motionSweep);
      await send('Emulation.setEmulatedMedia', { features: [{ name: 'prefers-reduced-motion', value: 'reduce' }] });
      await freshVisit(p, s[0], s[1], 'denied'); await sleep(900);
      const R = await run(motionSweep);
      item(`R1 ${k}`, 'movimento reduzido: nenhuma transição nem animação com duração > 0', R.mq && R.found.length === 0, R.found.slice(0, 5).join(' | '));
      item(`R2 ${k}`, 'movimento reduzido: rolagem sem suavização (scroll-behavior: auto)', R.scrollBehavior === 'auto', R.scrollBehavior);
      info(`R ${k}`, { semPreferencia: N.found.length, reduzido: R.found.length, exemplosSemPreferencia: N.found.slice(0, 4) });
    } catch (e) { item(`R ${k}`, 'groupR', false, e.message); }
  }
  await send('Emulation.setEmulatedMedia', { features: [] });
}

// ---------------------------------------------------------------------------------------------
// F: perguntas frequentes (home)
// ---------------------------------------------------------------------------------------------
function faqState() {
  const ds = [...document.querySelectorAll('#duvidas details')];
  return { n: ds.length, open: ds.filter((d) => d.open).length, scrollW: document.documentElement.scrollWidth, innerW: innerWidth,
    clip: ds.filter((d) => d.open).map((d) => [...d.querySelectorAll('*')].filter((e) => e.clientWidth > 0 && e.scrollWidth > e.clientWidth + 1).length).reduce((a, b) => a + b, 0),
    visAns: ds.filter((d) => d.open).every((d) => [...d.children].filter((c) => c.tagName !== 'SUMMARY').every(vis)),
    sumH: ds.map((d) => Math.round(d.querySelector('summary').getBoundingClientRect().height)), ids: ds.map((d) => d.id) };
}
async function groupF() {
  const home = PAGES_ALL[0];
  for (const s of SIZES) {
    const k = `home@${s[0]}`;
    try {
      await freshVisit(home, s[0], s[1], 'denied');
      const f0 = await run(faqState);
      for (let i = 0; i < f0.n; i++) { await clickSel('#duvidas details summary', i); await sleep(80); }
      const f1 = await run(faqState);
      item(`F1 ${k}`, 'clique: abre as 10 perguntas, respostas visíveis, sem vazar nem rolagem horizontal', f0.n === 10 && f0.open === 0 && f1.open === 10 && f1.visAns && f1.clip === 0 && f1.scrollW <= f1.innerW, JSON.stringify({ n: f0.n, abertas: f1.open, vis: f1.visAns, clip: f1.clip, sw: f1.scrollW }));
      item(`F2 ${k}`, 'resumo de cada pergunta com altura ≥ 44 px', f0.sumH.every((h) => h >= 44), `min=${Math.min(...f0.sumH)}`);
      // teclado: Enter e Espaço
      await freshVisit(home, s[0], s[1], 'denied');
      await ev('document.querySelectorAll("#duvidas details summary")[2].focus()'); await sleep(60);
      await press('Enter'); await sleep(120); const a = await ev('document.querySelectorAll("#duvidas details")[2].open');
      await press('Enter'); await sleep(120); const b = await ev('document.querySelectorAll("#duvidas details")[2].open');
      await press('Space'); await sleep(120); const c = await ev('document.querySelectorAll("#duvidas details")[2].open');
      await press('Space'); await sleep(120); const d = await ev('document.querySelectorAll("#duvidas details")[2].open');
      item(`F3 ${k}`, 'teclado: Enter e Espaço abrem e fecham a pergunta focada', a === true && b === false && c === true && d === false, `enter ${a}/${b} espaço ${c}/${d}`);
      // chegar por fragmento abre/mostra a pergunta
      await send('Page.navigate', { url: BASE + '/#faq-gratuidade' }); await sleep(900);
      const t = await ev(`(() => { const e = document.getElementById('faq-gratuidade'); const r = e.getBoundingClientRect(); return { top: Math.round(r.top), bottom: Math.round(r.bottom), open: e.open, ih: innerHeight }; })()`);
      item(`F4 ${k}`, 'chegar por /#faq-gratuidade: a pergunta aparece na janela', t.top >= 0 && t.top < t.ih, JSON.stringify(t));
    } catch (e) { item(`F ${k}`, 'groupF', false, e.message); }
  }
}

// ---------------------------------------------------------------------------------------------
// N: navegação por clique, com e sem JS
// ---------------------------------------------------------------------------------------------
async function groupN() {
  for (const noJs of [false, true]) for (const w of [390, 1440]) {
    if (SZ && !SZ.has(w)) continue;
    const s = SIZES_ALL.find((x) => x[0] === w); const k = `${w} ${noJs ? 'semJS' : 'comJS'}`;
    try {
      const home = PAGES_ALL[0];
      await freshVisit(home, s[0], s[1], 'denied', noJs);
      const nav = await run(inHeader);
      const itens = nav.links.map((l) => ({ t: l.t, href: l.href }));
      item(`N0 ${k}`, 'menu da home lista Recursos, Preços e Ajuda', ['Recursos', 'Preços', 'Ajuda'].every((t) => itens.some((i) => i.t === t)), JSON.stringify(itens));
      const abrir = async () => { if (!noJs && w <= 640) { await clickSel('.nav-toggle'); await sleep(200); } };
      for (const it of itens.filter((i) => ['Recursos', 'Preços', 'Ajuda'].includes(i.t))) {
        await freshVisit(home, s[0], s[1], 'denied', noJs);
        await abrir();
        const idx = itens.findIndex((i) => i.t === it.t);
        const r = await clickNav('#main-nav-list a', idx);
        const url = await ev('location.pathname'); const h1 = await ev('document.querySelectorAll("h1").length');
        const doc = [...reqs.values()].filter((q) => q.type === 'Document').pop();
        item(`N1 ${k} ${it.t}`, `clique em "${it.t}" abre ${it.href} com H1 e status 200`, r.clicked && url === it.href.replace(/^(\/[^#?]*).*$/, '$1') && h1 === 1 && doc && doc.status === 200 && exceptions.length === 0, `${url} h1=${h1} status=${doc && doc.status}`);
      }
      // logo volta para a home
      await freshVisit(PAGES_ALL[3], s[0], s[1], 'denied', noJs);
      const lg = await clickNav('.logo'); const pth = await ev('location.pathname');
      item(`N2 ${k}`, 'clique no logo volta para a home', lg.clicked && pth === '/', pth);
      // CTAs: apenas o pedido de navegação, sem preencher nada
      for (const [sel, esperado, nome, abre] of [['.header-actions .btn', '/app/cadastro', 'CTA do cabeçalho', true], ['.header-actions .link-action', '/app/', '"Entrar"', true], ['a[data-track-value="hero"]', '/app/cadastro', 'CTA principal da home', false], ['a[data-track-value="final"]', '/app/cadastro', 'CTA final', false]]) {
        await freshVisit(home, s[0], s[1], 'denied', noJs);
        if (sel === '.header-actions .btn' && w <= 640) continue; // oculto de propósito na home do celular (style.css); o do hero vale
        const existe = await ev(`!!document.querySelector(${JSON.stringify(sel)})`);
        if (!existe) { item(`N3 ${k} ${nome}`, `${nome} existe`, false, sel); continue; }
        const r = await clickNav(sel);
        const url = await ev('location.pathname'); const docs = [...reqs.values()].filter((q) => q.type === 'Document').map((q) => new URL(q.url).pathname);
        item(`N3 ${k} ${nome}`, `${nome}: a navegação pede ${esperado}`, r.clicked && docs.includes(esperado), `url=${url} pedidos=${docs.join(',')}`);
      }
      // âncoras da home por clique, na mesma página
      await freshVisit(home, s[0], s[1], 'denied', noJs);
      const ancs = await ev(`[...new Set([...document.querySelectorAll('main a[href^="#"]')].map((a) => a.getAttribute('href')))].filter((h) => h.length > 1)`);
      let falhas = [];
      for (const h of ancs) {
        await freshVisit(home, s[0], s[1], 'denied', noJs);
        const i = await ev(`[...document.querySelectorAll('main a[href^="#"]')].findIndex((a) => a.getAttribute('href') === ${JSON.stringify(h)})`);
        await send('Page.bringToFront').catch(() => {});
        await ev(`document.querySelectorAll('main a[href^="#"]')[${i}].click()`); await sleep(500);
        const t = await ev(`(() => { const e = document.getElementById(decodeURIComponent(location.hash.slice(1))); if (!e) return null; const r = e.getBoundingClientRect(); return { top: Math.round(r.top), ih: innerHeight, hash: location.hash }; })()`);
        if (!t || t.hash !== h || t.top < -1 || t.top > t.ih - 40) falhas.push(h + ' ' + JSON.stringify(t));
      }
      item(`N4 ${k}`, `${ancs.length} âncoras da home levam o destino para dentro da janela`, ancs.length >= 5 && falhas.length === 0, falhas.slice(0, 3).join(' | '));
    } catch (e) { item(`N ${k}`, 'groupN', false, e.message); }
  }
  await send('Emulation.setScriptExecutionDisabled', { value: false });
}

// ---------------------------------------------------------------------------------------------
// W: peso, carregamento e estabilidade
// ---------------------------------------------------------------------------------------------
const byType = () => { const o = { Document: 0, Stylesheet: 0, Script: 0, Image: 0, Font: 0, Other: 0, n: 0, imgs: {} }; for (const r of reqs.values()) { if (!r.url.startsWith(BASE) || !r.bytes) continue; const t = o[r.type] !== undefined ? r.type : 'Other'; o[t] += r.bytes; o.n++; if (r.type === 'Image') o.imgs[r.url.split('/').pop()] = r.bytes; } o.total = o.Document + o.Stylesheet + o.Script + o.Image + o.Font + o.Other; return o; };
async function groupW() {
  const disk = {};
  if (ROOT) for (const f of ['app-home.png', 'app-meus-gastos-por-dia.png', 'app-meus-gastos-por-categoria.png', 'og-home.png', 'logo-expense.png', 'logo-novemax.png', 'logo-expense-footer.png', 'favicon.png']) { try { disk[f] = fs.statSync(path.join(ROOT, 'assets', f)).size; } catch {} }
  info('imagens em disco', disk);
  for (const [p, s] of combos()) {
    const k = key(p, s);
    try {
      await freshVisit(p, s[0], s[1], 'denied');
      await sleep(900);
      const H0 = await ev('document.documentElement.scrollHeight'); const w0 = byType();
      const nImgReq0 = Object.keys(w0.imgs).length;
      const lazyAttr = await ev(`[...document.images].filter((i) => i.getAttribute('loading') === 'lazy').length`);
      await ev('window.__sweepT = performance.now()');
      await scrollSweep();
      const H1 = await ev('document.documentElement.scrollHeight'); const w1 = byType();
      const st = await ev(`({ cls: +window.__cls.toFixed(4), clsFiguras: +window.__shifts.filter((x) => x.t >= window.__sweepT).reduce((a, x) => a + x.v, 0).toFixed(4), shifts: window.__shifts.slice(0, 4), lcp: window.__lcp, imgs: [...document.images].map((i) => ({ s: (i.getAttribute('src') || '').split('/').pop(), ok: i.complete && i.naturalWidth > 0 })) })`);
      item(`W1 ${k}`, 'estabilidade: CLS total ≤ 0,1 do carregamento até o fim da rolagem', st.cls <= 0.1, `cls=${st.cls} ${JSON.stringify(st.shifts)}`);
      item(`W1b ${k}`, 'estabilidade na rolagem: nenhum deslocamento de layout depois que a rolagem começa (imagens de carga tardia com tamanho reservado)', st.clsFiguras === 0, `clsFiguras=${st.clsFiguras}`);
      item(`W2 ${k}`, 'estabilidade: altura do documento igual antes e depois de rolar (imagens com tamanho reservado)', Math.abs(H1 - H0) <= 1, `${H0} -> ${H1}`);
      item(`W3 ${k}`, 'todas as imagens carregaram depois da rolagem', st.imgs.every((i) => i.ok), JSON.stringify(st.imgs.filter((i) => !i.ok)));
      const figs = Object.keys(w1.imgs).filter((f) => /^app-/.test(f));
      const medidas = Object.entries(w1.imgs).map(([f, b]) => ({ f, b, disco: disk[f] || null }));
      const incoerente = medidas.filter((m) => m.disco && (m.b < m.disco || m.b > m.disco + 2000));
      const dims = await ev(`[...document.images].map((i) => ({ s: (i.getAttribute('src') || '').split('/').pop(), nw: i.naturalWidth, nh: i.naturalHeight, dw: +i.getAttribute('width'), dh: +i.getAttribute('height'), rw: i.getBoundingClientRect().width, rh: i.getBoundingClientRect().height, cw: i.clientWidth, ch: i.clientHeight, vis: i.checkVisibility(), fit: getComputedStyle(i).objectFit })).filter((i) => i.vis).filter((i) => i.rw > i.nw + 0.5 || (i.dw > 0 && (i.nw !== i.dw || i.nh !== i.dh || Math.abs(i.cw * i.dh / i.dw - i.ch) > 1)) || (i.dw === 0 && i.fit === 'fill' && Math.abs(i.cw * i.nh / i.nw - i.ch) > 1))`);
      item(`W6 ${k}`, 'depois da rolagem: toda imagem visível tem o tamanho declarado = real, sem ampliar e com a proporção mantida', dims.length === 0, JSON.stringify(dims).slice(0, 300));
      item(`W4 ${k}`, 'bytes transferidos de cada imagem batem com o arquivo em disco (sem recompressão nem refetch)', incoerente.length === 0, JSON.stringify(incoerente));
      if (p[0] === 'home') {
        const aoCarregar = Object.keys(w0.imgs).filter((f) => /^app-/.test(f));
        item(`W5 ${k}`, `home: as 3 telas do app têm loading="lazy" e todas chegam depois da rolagem (no load: ${aoCarregar.length})`, lazyAttr >= 3 && figs.length === 3, `lazy=${lazyAttr} app-*=${figs.join(',')}`);
      }
      info(`W ${k}`, { cls: st.cls, lcp: st.lcp, alturaLoad: H0, alturaFim: H1, bytesNoLoad: w0, bytesDepoisDaRolagem: w1, imgsNoLoad: nImgReq0 });
    } catch (e) { item(`W ${k}`, 'groupW', false, e.message); }
  }
}

// ---------------------------------------------------------------------------------------------
// B: aviso de cookies
// ---------------------------------------------------------------------------------------------
const SIGB = `(() => { let h = 5381, n = 0; document.querySelectorAll('body *').forEach((e) => { if (e.closest('#consent-banner')) return;
  const b = e.getBoundingClientRect(); const s = [Math.round(b.top + scrollY), Math.round(b.left), Math.round(b.width), Math.round(b.height)].join(',');
  for (let i = 0; i < s.length; i++) h = ((h * 33) ^ s.charCodeAt(i)) >>> 0; n++; }); return n + ':' + h + ':' + document.documentElement.scrollHeight; })()`;
function bannerState() {
  const ban = document.getElementById('consent-banner'); const de = document.documentElement;
  const v = !!ban && !ban.hidden && getComputedStyle(ban).display !== 'none'; const r = ban.getBoundingClientRect();
  const btns = [...ban.querySelectorAll('button')].map((b) => { const q = b.getBoundingClientRect(); return { t: txt(b, 12), vis: vis(b), top: Math.round(q.top), bottom: Math.round(q.bottom), h: Math.round(q.height), w: Math.round(q.width) }; });
  const foot = [...document.querySelectorAll('footer a, footer button, .legal-footer a, .legal-footer button')].filter((e) => vis(e) && !ban.contains(e));
  const ult = foot.length ? foot[foot.length - 1].getBoundingClientRect() : null;
  const prim = [...document.querySelectorAll('main a.btn, main button.btn, header a, header button')].filter((e) => vis(e)).map((e) => ({ l: txt(e, 22), top: Math.round(e.getBoundingClientRect().top), bottom: Math.round(e.getBoundingClientRect().bottom) }));
  return { v, h: r.height, top: r.top, ih: innerHeight, prop: de.style.getPropertyValue('--consent-space'), pad: getComputedStyle(document.body).paddingBottom, sp: getComputedStyle(de).scrollPaddingBottom, btns,
    ultBottom: ult ? ult.bottom : null, cta: [...document.querySelectorAll('a[href="/app/cadastro"]')].filter(vis).map((e) => { const q = e.getBoundingClientRect(); return { top: Math.round(q.top), bottom: Math.round(q.bottom) }; }), sy: Math.round(scrollY), maxScroll: de.scrollHeight - innerHeight, aria: ban.getAttribute('aria-label'), prim, cookie: document.cookie };
}
async function groupB() {
  for (const [p, s] of combos()) {
    const k = key(p, s);
    try {
      await freshVisit(p, s[0], s[1], 'denied'); await semAnimacao(); await sleep(300);
      const refSig = await ev(SIGB);
      await freshVisit(p, s[0], s[1], null); await sleep(300);
      const B = await run(bannerState);
      const cob = +(100 * B.h / B.ih).toFixed(1);
      item(`B1 ${k}`, 'aviso nasce visível sem decisão, com nome acessível, e os dois botões visíveis e na janela', B.v && B.aria === 'Aviso de cookies' && B.btns.length === 2 && B.btns.every((b) => b.vis && b.bottom <= B.ih && b.h >= 36), JSON.stringify({ v: B.v, aria: B.aria, btns: B.btns }));
      item(`B2 ${k}`, 'espaço reservado = altura do aviso (arredondada para cima); rolagem com margem igual', B.prop === Math.ceil(B.h) + 'px' && px(B.pad) === Math.ceil(B.h) && Math.abs(px(B.sp) - Math.ceil(B.h)) <= 0.01, `prop=${B.prop} pad=${B.pad} sp=${B.sp} h=${B.h.toFixed(1)}`);
      info(`B ${k}`, { alturaDoAviso: +B.h.toFixed(1), coberturaPct: cob, janela: B.ih });
      item(`B3 ${k}`, 'aviso cobre menos da metade da janela', cob < 50, `${cob}%`);
      // fim da página acima do aviso
      await ev('window.scrollTo(0, 1e7)'); await raf2(); await sleep(150);
      const E = await run(bannerState);
      item(`B4 ${k}`, 'fim da página: o último controle do rodapé fica acima do aviso', E.ultBottom !== null && E.ultBottom <= E.top + 0.5, `ult=${E.ultBottom && Math.round(E.ultBottom)} aviso=${Math.round(E.top)}`);
      // o que o aviso cobre na primeira tela
      await ev('window.scrollTo(0, 0)'); await raf2(); await sleep(100);
      const T = await run(bannerState);
      const cobertos = T.prim.filter((e) => e.bottom > T.top && e.top < T.ih).map((e) => e.l);
      info(`B1 ${k}`, { controlesDaPrimeiraTelaSobOAviso: cobertos });
      info(`B7 ${k}`, { ctaDeCadastroNaPrimeiraTelaAcimaDoAviso: T.cta.some((c) => c.top >= 0 && c.bottom <= T.top), ctasVisiveisNaPrimeiraTela: T.cta.filter((c) => c.top < T.ih).length, topoDoAviso: Math.round(T.top) });
      // recusar com o mouse
      await clickSel('#consent-banner [data-consent="denied"]'); await send('Input.dispatchMouseEvent', { type: 'mouseMoved', x: 1, y: 1 }); await sleep(450);
      await semAnimacao();
      const R = await run(bannerState);
      const sigDepois = await ev(SIGB);
      item(`B5 ${k}`, 'Recusar fecha o aviso, grava a decisão e não deixa espaço residual (layout igual ao de quem já decidiu)', !R.v && R.prop === '' && px(R.pad) === 0 && /scd_consent=denied/.test(R.cookie) && sigDepois === refSig, `v=${R.v} prop=${R.prop} pad=${R.pad} sig=${sigDepois === refSig}`);
      // reabrir pelo rodapé
      await ev('window.scrollTo(0, 1e7)'); await raf2(); await sleep(100);
      const aberto = await clickSel('footer [data-consent-open], .legal-footer [data-consent-open], [data-consent-open]'); await sleep(350);
      const O = await run(bannerState);
      const btn = await ev(`(() => { const b = document.querySelector('[data-consent-open]'); const r = b.getBoundingClientRect(); return { top: r.top, bottom: r.bottom }; })()`);
      item(`B6 ${k}`, 'reabrir pelo rodapé: aviso visível e o botão fica acima dele', aberto && O.v && btn.bottom <= O.top + 0.5 && btn.top >= 0, JSON.stringify({ v: O.v, btn, bannerTop: Math.round(O.top) }));
    } catch (e) { item(`B ${k}`, 'groupB', false, e.message); }
  }
}

// ---------------------------------------------------------------------------------------------
// X: links e âncoras buscados pelo navegador (fetch no contexto da página)
// ---------------------------------------------------------------------------------------------
async function groupX() {
  for (const p of PAGES) {
    const k = p[0];
    try {
      await freshVisit(p, 1440, 900, 'denied');
      const X = await ev(`(async () => {
        const hrefs = [...new Set([...document.querySelectorAll('a[href]')].map((a) => a.getAttribute('href')))];
        const out = { total: hrefs.length, app: [], ext: [], ruins: [], ancoras: [], pulados: 0 };
        const cache = {};
        for (const h of hrefs) {
          if (/^(mailto:|tel:)/.test(h)) { out.pulados++; continue; }
          if (/^https?:\\/\\//.test(h)) { out.ext.push(h); continue; }
          const u = new URL(h, location.href); const path = u.pathname;
          if (path === '/app' || path.startsWith('/app/')) { out.app.push(h); continue; }
          if (!cache[path]) { try { const r = await fetch(path); cache[path] = { s: r.status, html: await r.text() }; } catch (e) { cache[path] = { s: 0, html: '' }; } }
          if (cache[path].s !== 200) { out.ruins.push(h + ' ' + cache[path].s); continue; }
          if (u.hash.length > 1) { const d = new DOMParser().parseFromString(cache[path].html, 'text/html'); const id = decodeURIComponent(u.hash.slice(1)); if (!d.getElementById(id)) out.ancoras.push(h); }
        }
        out.dest = Object.keys(cache).length;
        return out; })()`);
      item(`X1 ${k}`, `${X.total} links distintos: todo link local responde 200 (${X.dest} destinos)`, X.ruins.length === 0, X.ruins.slice(0, 4).join(' | '));
      item(`X2 ${k}`, 'toda âncora (#id) existe no HTML da página de destino', X.ancoras.length === 0, X.ancoras.slice(0, 4).join(' | '));
      item(`X3 ${k}`, 'links para o app só vão para /app/ e /app/cadastro (não conferidos pelo servidor isolado)', X.app.length >= 2 && X.app.every((h) => h === '/app/' || h === '/app/cadastro'), JSON.stringify([...new Set(X.app)]));
      info(`X ${k}`, { externos: X.ext, pulados: X.pulados });
    } catch (e) { item(`X ${k}`, 'groupX', false, e.message); }
  }
}

// ---------------------------------------------------------------------------------------------
const GRUPOS = { L: groupL, H: groupH, J: groupJ, K: groupK, C: groupC, R: groupR, F: groupF, N: groupN, W: groupW, B: groupB, X: groupX };
const gravar = () => { if (OUT) fs.writeFileSync(OUT, JSON.stringify({ items: results, data }, null, 1)); };
if (ONLY && [...ONLY].some((g) => !GRUPOS[g])) sair(`--only tem grupo desconhecido: use ${Object.keys(GRUPOS).join(',')}`);
const t0 = Date.now();
for (const [g, fn] of Object.entries(GRUPOS)) {
  if (!want(g)) continue;
  const n0 = results.length; const t1 = Date.now();
  try { await fn(); } catch (e) { item(`${g} ERRO`, 'grupo abortou', false, e.message); }
  const rs = results.slice(n0); const ruins = rs.filter((r) => !r.ok);
  console.log(`grupo ${g}: ${rs.length - ruins.length}/${rs.length} OK em ${Math.round((Date.now() - t1) / 1000)}s`);
  for (const r of ruins.slice(0, 25)) console.log(`  FALHA ${r.id}: ${r.desc} -> ${r.detail}`);
  gravar();
}
const ok = results.filter((r) => r.ok).length;
console.log(`TOTAL ${ok}/${results.length} em ${Math.round((Date.now() - t0) / 1000)}s`);
gravar();
ws.close();
if (!results.length) sair('nenhum item rodou com esses filtros');
process.exit(ok === results.length ? 0 : 1);
