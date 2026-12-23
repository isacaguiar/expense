<?php

declare(strict_types=1);

/** Escapa texto/atributos para saída HTML segura. */
function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

/**
 * ID do Google Analytics a publicar na página, ou `null` fora de produção.
 *
 * O ID é fixo em `config.php`, então sem esta checagem qualquer visita, inclusive a do
 * servidor local de quem desenvolve, contaria na propriedade real quando a pessoa aceita o
 * banner (já aconteceu: `docs/feature/concluidas/202609/20260920-analytics-app-e-consentimento/`,
 * `implementation.md`). Só o host de `site_url` — e o `www.` dele — recebe o ID; sem ID,
 * o `consent.js` não carrega nada.
 *
 * `$host` é o `Host` da requisição, com ou sem porta. O cabeçalho vem do cliente, mas o pior
 * que um host forjado consegue é fazer o próprio navegador de quem o forjou medir.
 */
function analytics_id(array $config, ?string $host): ?string
{
    $producao = parse_url($config['site_url'], PHP_URL_HOST);

    if (!is_string($producao) || $host === null) {
        return null;
    }

    $producao = strtolower($producao);
    $atual = strtolower(preg_replace('/:\d+$/', '', $host) ?? '');

    return in_array($atual, [$producao, 'www.' . $producao], true) ? $config['ga_measurement_id'] : null;
}

/** Resolve o caminho público de um asset relativo a site/public/assets. */
function asset(string $path): string
{
    return 'assets/' . ltrim($path, '/');
}

/**
 * Bloco `<script type="application/ld+json">` com dados estruturados (schema.org) de uma página.
 *
 * O conteúdo sai de um array PHP por `json_encode`, nunca montado por concatenação de texto: é o `json_encode`
 * que escapa aspas, barras invertidas e quebras de linha. Dentro de um `<script>` o navegador só procura onde o
 * elemento termina (`</script`), e `e()` não serve aqui (o conteúdo de um `<script>` não é decodificado como HTML,
 * então `&quot;` chegaria literal e quebraria o JSON). As flags `JSON_HEX_*` trocam `<`, `>`, `&`, `'` e `"` por
 * `\uXXXX`, que o JSON decodifica de volta ao mesmo texto: nenhum valor, nem um nome de marca com `</script>`,
 * consegue fechar o bloco ou abrir outro. `JSON_UNESCAPED_UNICODE` mantém os acentos legíveis no código-fonte da
 * página e `JSON_UNESCAPED_SLASHES`, as URLs inteiras.
 *
 * Se o array não puder ser serializado (UTF-8 inválido, por exemplo), devolve '' e registra o motivo em
 * `error_log`: a página sai sem dados estruturados, em vez de sair com um bloco quebrado ou com erro 500. O
 * motivo da exceção não carrega o valor que falhou.
 *
 * @param array<string, mixed> $data
 */
function json_ld(array $data): string
{
    try {
        $json = json_encode(
            $data,
            JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
                | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
        );
    } catch (JsonException $erro) {
        error_log('Site: dados estruturados (JSON-LD) não gerados: ' . $erro->getMessage());

        return '';
    }

    return '<script type="application/ld+json">' . "\n" . $json . "\n" . '</script>';
}

/**
 * Ícones de linha (24x24, stroke=currentColor) usados nas seções da landing.
 * Retorna markup SVG confiável (definido por nós, não por input externo) — não precisa de e().
 */
function icon(string $name): string
{
    $paths = [
        'users' => '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
        'list' => '<line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><line x1="3" y1="6" x2="3.01" y2="6"/><line x1="3" y1="12" x2="3.01" y2="12"/><line x1="3" y1="18" x2="3.01" y2="18"/>',
        'pie-chart' => '<path d="M21.21 15.89A10 10 0 1 1 8 2.83"/><path d="M22 12A10 10 0 0 0 12 2v10z"/>',
        'home' => '<path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/>',
        'credit-card' => '<rect x="1" y="4" width="22" height="16" rx="2"/><line x1="1" y1="10" x2="23" y2="10"/>',
        'bar-chart' => '<line x1="12" y1="20" x2="12" y2="10"/><line x1="18" y1="20" x2="18" y2="4"/><line x1="6" y1="20" x2="6" y2="16"/>',
        'settings' => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/>',
        'bell' => '<path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/>',
        'chevron-down' => '<polyline points="6 9 12 15 18 9"/>',
        'shield' => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>',
        'dollar' => '<circle cx="12" cy="12" r="10"/><path d="M12 6v12M15 9.5c0-1.4-1.3-2.5-3-2.5s-3 1.1-3 2.5 1.3 2.5 3 2.5 3 1.1 3 2.5-1.3 2.5-3 2.5-3-1.1-3-2.5"/>',
        'arrow-right' => '<line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/>',
        'play' => '<circle cx="12" cy="12" r="10"/><polygon points="10 8 16 12 10 16 10 8"/>',
        'check-circle' => '<path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/>',
        'layers' => '<polygon points="12 2 2 7 12 12 22 7 12 2"/><polyline points="2 17 12 22 22 17"/><polyline points="2 12 12 17 22 12"/>',
        'calculator' => '<rect x="4" y="2" width="16" height="20" rx="2"/><line x1="8" y1="6" x2="16" y2="6"/><line x1="8" y1="11" x2="8" y2="11.01"/><line x1="12" y1="11" x2="12" y2="11.01"/><line x1="16" y1="11" x2="16" y2="11.01"/><line x1="8" y1="15" x2="8" y2="15.01"/><line x1="12" y1="15" x2="12" y2="15.01"/><line x1="16" y1="15" x2="16" y2="15.01"/>',
        'user-plus' => '<path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="8.5" cy="7" r="4"/><line x1="20" y1="8" x2="20" y2="14"/><line x1="17" y1="11" x2="23" y2="11"/>',
        'file-plus' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="12" y1="12" x2="12" y2="18"/><line x1="9" y1="15" x2="15" y2="15"/>',
        'smartphone' => '<rect x="5" y="2" width="14" height="20" rx="2"/><line x1="12" y1="18" x2="12.01" y2="18"/>',
        'building' => '<rect x="4" y="2" width="16" height="20" rx="1"/><line x1="9" y1="7" x2="9" y2="7.01"/><line x1="15" y1="7" x2="15" y2="7.01"/><line x1="9" y1="12" x2="9" y2="12.01"/><line x1="15" y1="12" x2="15" y2="12.01"/>',
        'wifi' => '<path d="M5 12.55a11 11 0 0 1 14 0"/><path d="M1.42 9a16 16 0 0 1 21.16 0"/><path d="M8.53 16.11a6 6 0 0 1 6.95 0"/><line x1="12" y1="20" x2="12.01" y2="20"/>',
        'shopping-cart' => '<circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/>',
        'mail' => '<path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22 6 12 13 2 6"/>',
        'message-circle' => '<path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/>',
        'book-open' => '<path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/>',
    ];

    $body = $paths[$name] ?? '';

    return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" '
        . 'stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">'
        . $body . '</svg>';
}

/**
 * Fuso do projeto. O mesmo valor é usado pelo gerador de datas no deploy
 * (`site/tools/gerar-datas-legais.sh`) — os dois precisam concordar, senão um
 * documento alterado à noite é datado como do dia seguinte.
 */
const FUSO_DO_PROJETO = 'America/Sao_Paulo';

/**
 * Data da última alteração de um documento legal, por extenso.
 *
 * A fonte da verdade é `legal-dates.php`, gerado no deploy a partir do último
 * commit que tocou o arquivo de conteúdo do documento (ver
 * `site/tools/gerar-datas-legais.sh`). O servidor não tem git, por isso o
 * cálculo acontece no runner e chega aqui como dado pronto.
 *
 * Fora do deploy — servidor local, onde o artefato não existe — cai no
 * `filemtime`, que é aproximadamente verdadeiro na máquina de quem edita.
 * Prefere o arquivo de conteúdo e aceita a própria página enquanto a extração
 * do texto não aconteceu.
 *
 * Nada de `IntlDateFormatter`: a extensão `intl` não está disponível no
 * ambiente de desenvolvimento nem é garantida na hospedagem compartilhada.
 */
function legal_updated_at(string $documento): string
{
    static $geradas = null;

    if ($geradas === null) {
        $artefato = __DIR__ . '/legal-dates.php';
        $geradas = is_file($artefato) ? require $artefato : [];
    }

    $iso = $geradas[$documento] ?? null;

    if ($iso === null) {
        foreach ([__DIR__ . '/legal/' . $documento . '.php', __DIR__ . '/../public/' . $documento . '.php'] as $candidato) {
            if (is_file($candidato)) {
                /*
                 * Fuso explícito, e não `date()`: o `date.timezone` deste
                 * projeto está vazio, o que faz o PHP assumir UTC. Um arquivo
                 * tocado às 22h de um dia seria datado como do dia seguinte —
                 * foi o que aconteceu ao verificar esta função pela primeira
                 * vez. A data de um documento legal segue o fuso do projeto.
                 */
                $momento = (new DateTimeImmutable('@' . filemtime($candidato)))
                    ->setTimezone(new DateTimeZone(FUSO_DO_PROJETO));

                $iso = $momento->format('Y-m-d');
                break;
            }
        }
    }

    return $iso === null ? '' : data_por_extenso($iso);
}

/** Converte `AAAA-MM-DD` em `20 de setembro de 2026`. */
function data_por_extenso(string $iso): string
{
    static $meses = [
        1 => 'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho',
        'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro',
    ];

    [$ano, $mes, $dia] = array_map('intval', explode('-', $iso));

    return sprintf('%d de %s de %d', $dia, $meses[$mes] ?? '?', $ano);
}

/**
 * Erros da lista de guias de `site/src/guias.php`; lista vazia de erros = lista válida.
 *
 * Cada guia: `slug` (kebab-case minúsculo, sem acento nem barra: vira o arquivo `guia-<slug>.php`), `title`,
 * `description`, `published` e `updated` (`AAAA-MM-DD`, data que existe). Uma lista inválida nunca vira link:
 * o índice a trata como vazia, em vez de apontar para um arquivo que não existe.
 *
 * @param array<int, array<string, mixed>> $guias
 * @return list<string>
 */
function guias_validar(array $guias): array
{
    $erros = [];
    $vistos = [];

    foreach ($guias as $i => $guia) {
        $slug = (string) ($guia['slug'] ?? '');

        if (preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $slug) !== 1) {
            $erros[] = "guia $i: slug inválido (\"$slug\")";
        } elseif (isset($vistos[$slug])) {
            $erros[] = "guia $i: slug repetido (\"$slug\")";
        }

        $vistos[$slug] = true;

        foreach (['title', 'description'] as $campo) {
            if (trim((string) ($guia[$campo] ?? '')) === '') {
                $erros[] = "guia $i: $campo vazio";
            }
        }

        foreach (['published', 'updated'] as $campo) {
            $data = (string) ($guia[$campo] ?? '');
            $lida = DateTimeImmutable::createFromFormat('!Y-m-d', $data);

            if ($lida === false || $lida->format('Y-m-d') !== $data) {
                $erros[] = "guia $i: $campo fora de AAAA-MM-DD (\"$data\")";
            }
        }
    }

    return $erros;
}

/** Endereço público de um guia: arquivo plano `guia-<slug>.php` (o `asset()` é relativo, subpasta quebraria o CSS). */
function guia_url(string $slug): string
{
    return '/guia-' . $slug . '.php';
}
