/**
 * Consentimento de cookies e carregamento condicional do Google Analytics.
 *
 * O `header.php` já declarou o estado padrão do Consent Mode v2 como negado e
 * publicou `window.SCD_GA_ID`. Este arquivo é quem decide se o `gtag.js` chega
 * a ser carregado: sem um "aceitar" explícito, nenhuma requisição sai para o
 * Google e nenhum cookie de analytics é criado.
 *
 * Falha fechada de propósito: se este script não carregar, não há banner nem
 * medição. É o oposto do `nav.js`, onde o menu precisa sobreviver sem script —
 * lá o custo de falhar fechado seria uma navegação inacessível; aqui falhar
 * aberto seria medir sem consentimento.
 *
 * O cookie `scd_consent` é lido também pelo app React em /app, que roda na
 * mesma origem (ver `frontend/src/analytics/consent.ts`). Mudar o nome do
 * cookie ou os valores aceitos aqui exige mudar lá também: são deploys
 * separados, sem código compartilhado.
 *
 * Interações medidas (home e páginas públicas): seis eventos, listados em
 * `MEASURED` abaixo, marcados no HTML com `data-track` e `data-track-value`
 * (clique em link e abertura de pergunta) ou `data-track-view` (primeira exposição de um
 * título). Só o que está em `MEASURED` sai, e só com os valores listados: um
 * atributo desconhecido, ou com outro valor, é ignorado em silêncio. A lista é
 * fechada de propósito, para que nenhum texto, endereço, valor ou identificador
 * chegue ao Analytics por engano. Para medir um ponto novo: marque o HTML, inclua
 * o evento e o valor em `MEASURED`, em `docs/analytics/README.md` (seção 2.1) e
 * em `site/README.md`.
 *
 * O envio exige, a cada vez: decisão atual `granted` (relida do cookie, então uma
 * revogação em outra aba vale na hora), ID liberado para o host (`SCD_GA_ID`) e o
 * Analytics inicializado. Os ouvintes só existem entre o aceite e a revogação, e
 * nada é guardado para enviar depois: o que aconteceu antes do aceite não sai.
 *
 * Espaço do aviso: ele é `position: fixed` e não ocupa lugar na página. Enquanto está visível, este
 * arquivo publica a altura dele em `--consent-space` (no <html>) e o `style.css` a usa para deixar o
 * fim da página rolar até ficar acima do aviso e para o foco e as âncoras pararem acima dele. Ao
 * ocultar o aviso a propriedade é retirada, sem espaço residual.
 */
(function () {
  'use strict';

  var COOKIE = 'scd_consent';

  // 180 dias: consentimento renovável, não eterno — depois disso perguntamos
  // de novo.
  var MAX_AGE = 60 * 60 * 24 * 180;

  var banner = document.getElementById('consent-banner');

  // Sem o bloco do `header.php` não há Consent Mode declarado; carregar o
  // analytics assim mesmo seria medir a partir de um estado indefinido.
  if (typeof window.gtag !== 'function') {
    return;
  }

  function decision() {
    var match = document.cookie.match(/(?:^|;\s*)scd_consent=(granted|denied)/);
    return match ? match[1] : null;
  }

  function remember(value) {
    // `Secure` só em https: no servidor local o site roda em http e o cookie
    // precisa ser gravado do mesmo jeito, senão a escolha não sobrevive.
    var secure = window.location.protocol === 'https:' ? '; Secure' : '';
    document.cookie =
      COOKIE + '=' + value + '; Path=/; Max-Age=' + MAX_AGE + '; SameSite=Lax' + secure;
  }

  function loadAnalytics() {
    var id = window.SCD_GA_ID;

    if (!id) {
      return;
    }

    // Também num novo "aceitar" na mesma carga: a revogação negou o armazenamento
    // e o gtag.js, já carregado, não o concede de volta sozinho.
    window.gtag('consent', 'update', { analytics_storage: 'granted' });

    if (window.SCD_GA_LOADED) {
      return;
    }

    window.SCD_GA_LOADED = true;

    var script = document.createElement('script');
    script.async = true;
    script.src = 'https://www.googletagmanager.com/gtag/js?id=' + encodeURIComponent(id);
    document.head.appendChild(script);

    window.gtag('js', new Date());
    window.gtag('config', id);
  }

  // --- Interações medidas -------------------------------------------------------------------

  // Eventos permitidos, o parâmetro que cada um leva e os únicos valores aceitos. `on` diz o que
  // dispara: `click` (<a> com `data-track`), `toggle` (abrir um <details> com `data-track`) ou
  // `view` (primeira exposição de um título com `data-track-view`, sem parâmetro).
  var MEASURED = {
    signup_click: {
      on: 'click',
      param: 'cta_position',
      values: ['menu', 'hero', 'pilares', 'como-funciona', 'final', 'precos', 'recursos']
    },
    example_click: {
      on: 'click',
      param: 'link_position',
      values: ['hero', 'recursos']
    },
    feature_preview_select: {
      on: 'click',
      param: 'preview_screen',
      values: ['tela-grupo', 'tela-por-dia', 'tela-por-categoria']
    },
    faq_open: {
      on: 'toggle',
      param: 'faq_question',
      values: [
        'faq-produto',
        'faq-sem-grupo',
        'faq-divisao',
        'faq-lancamento-duplicado',
        'faq-pagamento-integral',
        'faq-visibilidade',
        'faq-categorias',
        'faq-parcelas',
        'faq-pix',
        'faq-gratuidade'
      ]
    },
    example_view: { on: 'view' },
    personal_spending_view: { on: 'view' }
  };

  function spec(name, on) {
    return typeof name === 'string' &&
      Object.prototype.hasOwnProperty.call(MEASURED, name) &&
      MEASURED[name].on === on
      ? MEASURED[name]
      : null;
  }

  // Tudo o que precisa valer no momento do envio, não só no início da carga.
  function canMeasure() {
    return (
      decision() === 'granted' &&
      !!window.SCD_GA_ID &&
      window.SCD_GA_LOADED === true &&
      typeof window.gtag === 'function'
    );
  }

  function send(name, definition, value) {
    var params = {};

    if (!definition || !canMeasure()) {
      return false;
    }

    if (definition.param) {
      if (typeof value !== 'string' || definition.values.indexOf(value) === -1) {
        return false;
      }

      params[definition.param] = value;
    }

    // Medir nunca pode atrapalhar a navegação: o clique segue o seu destino, sem
    // `preventDefault` nem espera, e um erro aqui não chega à página.
    try {
      window.gtag('event', name, params);
    } catch (error) {
      return false;
    }

    return true;
  }

  function onClick(event) {
    // Só links: um `data-track` posto num contêiner não faz todo clique dentro dele virar evento.
    var node = event.target && event.target.closest ? event.target.closest('a[data-track]') : null;

    if (!node) {
      return;
    }

    var name = node.getAttribute('data-track');
    var definition = spec(name, 'click');

    if (definition) {
      send(name, definition, node.getAttribute('data-track-value'));
    }
  }

  // `toggle` não sobe na árvore: por isso o ouvinte é de captura.
  function onToggle(event) {
    var node = event.target;

    if (!node || !node.matches || !node.matches('details[data-track]') || !node.open) {
      return;
    }

    var name = node.getAttribute('data-track');
    var definition = spec(name, 'toggle');

    if (definition) {
      send(name, definition, node.getAttribute('data-track-value'));
    }
  }

  // Exposições já enviadas nesta carga da página: cada título conta uma vez, mesmo que a pessoa
  // revogue e aceite de novo.
  var seen = {};
  var observer = null;

  // O segundo argumento é o observador que disparou o callback: `observer` pode já ser `null` se a
  // revogação desligou tudo com notificações ainda na fila.
  function onView(entries, source) {
    entries.forEach(function (entry) {
      var name = entry.target.getAttribute('data-track-view');

      if (!entry.isIntersecting || !spec(name, 'view')) {
        return;
      }

      if (seen[name] || send(name, MEASURED[name], null)) {
        seen[name] = true;
        source.unobserve(entry.target);
      }
    });
  }

  function startViews() {
    // Sem IntersectionObserver não há medição de exposição: contar o título como visto só por
    // existir na página seria inventar o dado.
    if (observer || typeof window.IntersectionObserver !== 'function') {
      return;
    }

    observer = new window.IntersectionObserver(onView, { threshold: 0.5 });

    Array.prototype.forEach.call(document.querySelectorAll('[data-track-view]'), function (node) {
      if (!seen[node.getAttribute('data-track-view')]) {
        observer.observe(node);
      }
    });
  }

  var measuring = false;

  function startMeasuring() {
    if (measuring || !canMeasure()) {
      return;
    }

    measuring = true;
    document.addEventListener('click', onClick);
    document.addEventListener('toggle', onToggle, true);
    startViews();
  }

  function stopMeasuring() {
    measuring = false;
    document.removeEventListener('click', onClick);
    document.removeEventListener('toggle', onToggle, true);

    if (observer) {
      observer.disconnect();
      observer = null;
    }
  }

  // --- Espaço do aviso aberto ---------------------------------------------------------------

  var SPACE = '--consent-space';

  function reserveSpace() {
    var root = document.documentElement;

    if (!banner || banner.hidden) {
      root.style.removeProperty(SPACE);
      return;
    }

    // Arredonda para cima: o aviso tem altura fracionária, e faltar um pixel deixaria uma fresta.
    root.style.setProperty(SPACE, Math.ceil(banner.getBoundingClientRect().height) + 'px');
  }

  // A altura muda sem o aviso ser aberto nem fechado: redimensionar a janela, girar o aparelho,
  // aumentar o texto. O ResizeObserver cobre os três; sem ele resta o `resize` da janela.
  function watchSpace() {
    if (!banner) {
      return;
    }

    if (typeof window.ResizeObserver === 'function') {
      new window.ResizeObserver(reserveSpace).observe(banner);
    } else {
      window.addEventListener('resize', reserveSpace);
    }
  }

  function show() {
    if (banner) {
      banner.hidden = false;
      reserveSpace();
    }
  }

  function hide() {
    if (banner) {
      banner.hidden = true;
      reserveSpace();
    }
  }

  // Reabrir pelo botão do rodapé: o botão está no fim da página, onde o aviso acaba de aparecer.
  // `nearest` só rola se ele tiver ficado sob o aviso, e respeita a margem de rolagem do `style.css`.
  function reopen(event) {
    var trigger = event && event.currentTarget;

    show();

    if (trigger && typeof trigger.scrollIntoView === 'function') {
      trigger.scrollIntoView({ block: 'nearest' });
    }
  }

  function choose(value) {
    remember(value);
    hide();

    if (value === 'granted') {
      loadAnalytics();
      startMeasuring();
      return;
    }

    stopMeasuring();

    // Numa primeira visita isto é redundante (o padrão já é negado), mas é o
    // que faz a revogação valer na hora, sem esperar o próximo carregamento.
    window.gtag('consent', 'update', { analytics_storage: 'denied' });
  }

  if (banner) {
    banner.addEventListener('click', function (event) {
      var button = event.target.closest('[data-consent]');

      if (button) {
        choose(button.getAttribute('data-consent'));
      }
    });
  }

  // O botão do rodapé nasce com `hidden` no markup justamente para não existir
  // sem este script — clicar nele sem JS não faria nada.
  Array.prototype.forEach.call(document.querySelectorAll('[data-consent-open]'), function (button) {
    button.hidden = false;
    button.addEventListener('click', reopen);
  });

  watchSpace();

  var current = decision();

  if (current === 'granted') {
    loadAnalytics();
    startMeasuring();
  } else if (current === null) {
    show();
  }

  // Usado pelo botão "Preferências de cookies" do rodapé, que reabre a escolha.
  window.scdConsent = { open: show, decision: decision };
})();
