<?php

declare(strict_types=1);

/**
 * Verificação repetível do HTML público do site (TASK-965).
 *
 * Renderiza cada página em um processo PHP próprio, sem servidor e sem rede, e confere os contratos
 * de `docs/feature/concluidas/202612/20261218-evolucao-landing-page/plan.md` §6.2: títulos, H1, descrição, canonical,
 * imagem social, IDs únicos, âncoras, links, imagens, limite de grupos, exemplos, FAQ, JSON-LD,
 * marcação de medição, navegação e aviso de cookies; mais as referências do `site/README.md`.
 * Também renderiza uma página fora da home (`contato.php`) para detectar vazamento dos metadados da home.
 *
 * Uso:
 *   php site/tools/check-landing.php                      as cinco páginas: home, Recursos, Preços, Ajuda e o índice de guias
 *   php site/tools/check-landing.php --page precos.php    só uma (repita a opção para mais de uma)
 *   php site/tools/check-landing.php --root DIR           outra cópia do site (a pasta que tem public/ e src/)
 *   php site/tools/check-landing.php --quiet              mostra só as falhas
 *
 * Saída: 0 se tudo passa, 1 se algum item falha, 2 se a chamada ou o ambiente estão errados. Fica fora de
 * `site/public/` de propósito: nada daqui é publicado no deploy.
 *
 * O que ela NÃO vê: o app em `/app/` (o servidor PHP isolado não o serve; só se confere que os links de
 * cadastro e entrada usam os destinos configurados), o navegador (layout, contraste, foco) e o Google
 * Analytics. Os contratos de conteúdo (valores dos exemplos, as dez perguntas, os ids do manual) mudam
 * quando a proposta da página muda de propósito: nesse caso atualize a lista no fim deste arquivo.
 */

// ------------------------------------------------------------------------------------------------
// Modo filho: renderiza UMA página e imprime o HTML. Cada página roda num processo novo, então nada
// (constantes, `static`, `require_once`) vaza de uma para outra. Avisos e notices vão para a saída de erro.
// ------------------------------------------------------------------------------------------------
if (($argv[1] ?? '') === '--render') {
    $publicDir = (string) ($argv[2] ?? '');
    $pagina = (string) ($argv[3] ?? '');

    if (!is_dir($publicDir) || !is_file($publicDir . '/' . $pagina)) {
        fwrite(STDERR, "página inexistente: $pagina\n");
        exit(66);
    }

    chdir($publicDir);
    $_SERVER['HTTP_HOST'] = 'localhost';
    $_SERVER['REQUEST_URI'] = '/' . ($pagina === 'index.php' ? '' : $pagina);
    $_SERVER['PHP_SELF'] = '/' . $pagina;
    $_SERVER['SCRIPT_NAME'] = '/' . $pagina;

    ob_start();
    require $publicDir . '/' . $pagina;
    echo ob_get_clean();
    exit(0);
}

// ------------------------------------------------------------------------------------------------
// Relatório
// ------------------------------------------------------------------------------------------------
final class Relatorio
{
    /** @var list<array{pagina: string, id: string, ok: bool, desc: string, detalhe: string}> */
    public array $itens = [];

    public function __construct(private bool $silencioso)
    {
    }

    public function item(string $pagina, string $id, string $desc, bool $ok, string $detalhe = ''): void
    {
        $this->itens[] = ['pagina' => $pagina, 'id' => $id, 'ok' => $ok, 'desc' => $desc, 'detalhe' => $detalhe];

        if (!$ok || !$this->silencioso) {
            echo ($ok ? 'OK    ' : 'FALHA ') . str_pad($pagina, 14) . ' ' . str_pad($id, 4) . ' ' . $desc
                . ($ok || $detalhe === '' ? '' : ' | ' . $detalhe) . "\n";
        }
    }

    public function falhas(): int
    {
        return count(array_filter($this->itens, static fn (array $i): bool => !$i['ok']));
    }
}

// ------------------------------------------------------------------------------------------------
// Página renderizada
// ------------------------------------------------------------------------------------------------
final class Pagina
{
    public DOMDocument $dom;
    public DOMXPath $xp;

    /** @param string $html */
    public function __construct(public string $nome, public string $html)
    {
        $this->dom = new DOMDocument();
        libxml_use_internal_errors(true);
        $this->dom->loadHTML('<?xml encoding="UTF-8">' . $html);
        libxml_clear_errors();
        $this->xp = new DOMXPath($this->dom);
    }

    /** @return list<DOMElement> */
    public function q(string $xpath, ?DOMNode $contexto = null): array
    {
        $lista = $this->xp->query($xpath, $contexto);
        $saida = [];

        if ($lista !== false) {
            foreach ($lista as $no) {
                if ($no instanceof DOMElement) {
                    $saida[] = $no;
                }
            }
        }

        return $saida;
    }

    public function um(string $xpath, ?DOMNode $contexto = null): ?DOMElement
    {
        return $this->q($xpath, $contexto)[0] ?? null;
    }

    public static function classe(string $nome): string
    {
        return "contains(concat(' ', normalize-space(@class), ' '), ' $nome ')";
    }

    /** Texto visível de um nó: sem script nem style, espaços e `&nbsp;` normalizados. */
    public static function texto(DOMNode $no): string
    {
        $copia = $no->cloneNode(true);

        if ($copia instanceof DOMElement) {
            foreach (['script', 'style'] as $tag) {
                $remover = [];
                foreach ($copia->getElementsByTagName($tag) as $filho) {
                    $remover[] = $filho;
                }
                foreach ($remover as $filho) {
                    $filho->parentNode?->removeChild($filho);
                }
            }
        }

        $texto = str_replace("\u{00A0}", ' ', $copia->textContent);

        return trim((string) preg_replace('/\s+/u', ' ', $texto));
    }

    public function meta(string $atributo, string $valor): ?string
    {
        $no = $this->um("//meta[@$atributo='$valor']");

        return $no?->getAttribute('content');
    }

    /** @return list<string> */
    public function ids(): array
    {
        return array_map(static fn (DOMElement $e): string => $e->getAttribute('id'), $this->q('//*[@id]'));
    }

    public function titulo(): string
    {
        $no = $this->um('//head/title');

        return $no === null ? '' : self::texto($no);
    }

    public function textoTotal(): string
    {
        $corpo = $this->um('//body');

        return $corpo === null ? '' : self::texto($corpo);
    }
}

// ------------------------------------------------------------------------------------------------
// Verificador
// ------------------------------------------------------------------------------------------------
final class Verificador
{
    /** @var array<string, Pagina|null> */
    private array $cache = [];

    /** @var array<string, string> */
    private array $falhaRender = [];

    /** @var array<string, mixed> */
    public array $config = [];

    /** @var array<string, array{on: string, param?: string, values?: list<string>}>|null */
    public ?array $medidos = null;

    public function __construct(private string $raiz, private Relatorio $r)
    {
        $this->raiz = rtrim(str_replace('\\', '/', $raiz), '/');
    }

    public function publico(): string
    {
        return $this->raiz . '/public';
    }

    // --- renderização -------------------------------------------------------------------------

    /** Renderiza uma página em processo próprio. Devolve null (e guarda o motivo) se falhar. */
    public function renderizar(string $nome): ?Pagina
    {
        if (array_key_exists($nome, $this->cache)) {
            return $this->cache[$nome];
        }

        $cmd = [PHP_BINARY, '-d', 'display_errors=stderr', '-d', 'error_reporting=-1', '-d', 'html_errors=0', '-d', 'max_execution_time=30',
            __FILE__, '--render', $this->publico(), $nome];
        $proc = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);

        if (!is_resource($proc)) {
            $this->falhaRender[$nome] = 'não consegui iniciar o PHP';

            return $this->cache[$nome] = null;
        }

        $saida = (string) stream_get_contents($pipes[1]);
        $erro = trim((string) stream_get_contents($pipes[2]));
        fclose($pipes[1]);
        fclose($pipes[2]);
        $codigo = proc_close($proc);

        if ($codigo !== 0 || $erro !== '') {
            $this->falhaRender[$nome] = 'saída ' . $codigo . ($erro !== '' ? ': ' . substr(str_replace("\n", ' ', $erro), 0, 300) : '');
        }

        if ($codigo !== 0 || trim($saida) === '') {
            return $this->cache[$nome] = null;
        }

        return $this->cache[$nome] = new Pagina($nome, $saida);
    }

    public function motivoRender(string $nome): string
    {
        return $this->falhaRender[$nome] ?? '';
    }

    // --- dados de apoio -----------------------------------------------------------------------

    /** @return array<string, mixed> */
    public function carregarConfig(): array
    {
        $arquivo = $this->raiz . '/src/config.php';

        return $this->config = is_file($arquivo) ? (array) require $arquivo : [];
    }

    /**
     * Lê a lista fechada `MEASURED` de `consent.js`. O arquivo é JavaScript; o literal do objeto é convertido
     * em JSON (chaves sem aspas, aspas simples, vírgula final) em vez de executar o script.
     *
     * @return array<string, array<string, mixed>>|null
     */
    public function carregarMedidos(): ?array
    {
        $arquivo = $this->publico() . '/assets/consent.js';

        if (!is_file($arquivo)) {
            return $this->medidos = null;
        }

        $js = (string) file_get_contents($arquivo);

        if (preg_match('/var MEASURED = (\{.*?\n  \});/s', $js, $m) !== 1) {
            return $this->medidos = null;
        }

        $literal = (string) preg_replace('#^\s*//.*$#m', '', $m[1]);
        $literal = (string) preg_replace("/'([^']*)'/", '"$1"', $literal);
        $literal = (string) preg_replace('/([{,]\s*)([A-Za-z_]\w*)\s*:/', '$1"$2":', $literal);
        $literal = (string) preg_replace('/,(\s*[}\]])/', '$1', $literal);
        $dados = json_decode($literal, true);

        return $this->medidos = is_array($dados) ? $dados : null;
    }

    public function caminhoParaArquivo(string $caminho): ?string
    {
        $limpo = rawurldecode(self::semConsulta($caminho));

        if ($limpo === '' || $limpo === '/') {
            return $this->publico() . '/index.php';
        }

        $arquivo = $this->publico() . '/' . ltrim($limpo, '/');

        return str_contains($limpo, '..') ? null : $arquivo;
    }

    public function raizDoRepositorio(): ?string
    {
        $pai = dirname($this->raiz);

        return is_dir($pai . '/docs') && is_dir($pai . '/site') ? $pai : null;
    }

    // --- verificações por página --------------------------------------------------------------

    public function conferirPagina(string $nome, bool $ehHome, bool $controle): void
    {
        $p = $this->renderizar($nome);
        $motivo = $this->motivoRender($nome);

        $this->r->item($nome, 'R1', 'renderiza sem aviso, notice nem erro e devolve HTML completo', $p !== null && $motivo === '', $motivo !== '' ? $motivo : 'sem HTML');

        if ($p === null) {
            return;
        }

        $this->r->item($nome, 'R2', 'doctype, <html lang="pt-BR">, um só <main>', preg_match('/^\s*<!doctype html>/i', $p->html) === 1
            && $p->um('//html[@lang="pt-BR"]') !== null && count($p->q('//main')) === 1);

        $this->titulo($p, $ehHome);
        $this->h1($p, $ehHome);
        $this->descricao($p, $ehHome);
        $this->canonical($p, $ehHome);
        $this->imagemSocial($p, $ehHome);
        $this->idsUnicos($p);
        $this->referenciasAria($p);
        $this->ancoras($p);
        $this->links($p);
        $this->imagens($p);
        $this->jsonLd($p, $ehHome);
        $this->medicao($p);
        $this->navegacao($p);
        $this->avisoDeCookies($p);

        if (!$ehHome) {
            $this->vazamento($p);
        }

        if (!$controle) {
            $this->limiteDeGrupos($p, $ehHome);
        }

        match ($nome) {
            'index.php' => $this->conteudoDaHome($p),
            'precos.php' => $this->conteudoDePrecos($p),
            'recursos.php' => $this->conteudoDeRecursos($p),
            'manual.php' => $this->conteudoDoManual($p),
            default => null,
        };
    }

    private function titulo(Pagina $p, bool $ehHome): void
    {
        $titulos = $p->q('//head/title');
        $texto = count($titulos) === 1 ? Pagina::texto($titulos[0]) : '';
        $marca = (string) ($this->config['brand_name'] ?? '');
        $ok = count($titulos) === 1 && $texto !== '' && mb_strlen($texto) <= 70 && ($marca === '' || str_contains($texto, $marca));
        $this->r->item($p->nome, 'T1', 'um <title> com a marca, de até 70 caracteres', $ok, "títulos=" . count($titulos) . " texto=\"$texto\"");

        if ($ehHome) {
            $esperado = 'Dividir despesas e controlar gastos | ' . $marca;
            $this->r->item($p->nome, 'T2', 'título da home é o aprovado, com a marca configurada', $texto === $esperado, "\"$texto\"");
        }

        $og = $p->meta('property', 'og:title');
        $tw = $p->meta('name', 'twitter:title');
        $this->r->item($p->nome, 'T3', 'og:title e twitter:title iguais ao <title>', $og === $texto && $tw === $texto, "og=\"$og\" tw=\"$tw\"");
    }

    private function h1(Pagina $p, bool $ehHome): void
    {
        $h1s = $p->q('//h1');
        $texto = count($h1s) === 1 ? Pagina::texto($h1s[0]) : '';
        $this->r->item($p->nome, 'H1', 'um único <h1>, com texto', count($h1s) === 1 && $texto !== '', 'h1=' . count($h1s));

        if ($ehHome) {
            $this->r->item($p->nome, 'H2', 'H1 da home é o aprovado', $texto === 'Divida as despesas. Controle seus gastos.', "\"$texto\"");
        }
    }

    private function descricao(Pagina $p, bool $ehHome): void
    {
        $descricoes = $p->q('//meta[@name="description"]');
        $texto = count($descricoes) === 1 ? $descricoes[0]->getAttribute('content') : '';
        $tamanho = mb_strlen($texto);
        $this->r->item($p->nome, 'D1', 'uma <meta name="description"> de 20 a 160 caracteres (regra do README)', count($descricoes) === 1 && $tamanho >= 20 && $tamanho <= 160, "n=" . count($descricoes) . " tamanho=$tamanho");

        $this->r->item($p->nome, 'D2', 'og:description e twitter:description iguais à descrição',
            $p->meta('property', 'og:description') === $texto && $p->meta('name', 'twitter:description') === $texto);

        if ($ehHome) {
            $this->r->item($p->nome, 'D3', 'a descrição da home não repete a padrão do config.php', $texto !== (string) ($this->config['description'] ?? ''));
        }
    }

    private function canonical(Pagina $p, bool $ehHome): void
    {
        $base = (string) ($this->config['site_url'] ?? '');
        $esperado = $base . ($ehHome ? '/' : '/' . $p->nome);
        $links = $p->q('//link[@rel="canonical"]');
        $href = count($links) === 1 ? $links[0]->getAttribute('href') : '';
        $this->r->item($p->nome, 'C1', 'um só canonical, absoluto, sem query nem fragmento, igual a site_url + caminho',
            count($links) === 1 && $href === $esperado && !str_contains($href, '?') && !str_contains($href, '#') && str_starts_with($href, 'https://'),
            "canonical=\"$href\" esperado=\"$esperado\"");
        $this->r->item($p->nome, 'C2', 'og:url igual ao canonical', $p->meta('property', 'og:url') === $href);
    }

    private function imagemSocial(Pagina $p, bool $ehHome): void
    {
        $base = (string) ($this->config['site_url'] ?? '');
        $og = (string) $p->meta('property', 'og:image');
        $largura = (string) $p->meta('property', 'og:image:width');
        $altura = (string) $p->meta('property', 'og:image:height');
        $alt = (string) $p->meta('property', 'og:image:alt');
        $arquivo = str_starts_with($og, $base . '/') ? $this->publico() . substr($og, strlen($base)) : null;
        $dim = $arquivo !== null && is_file($arquivo) ? @getimagesize($arquivo) : false;

        $this->r->item($p->nome, 'S1', 'og:image absoluta do próprio site e o arquivo existe', $dim !== false, "og:image=\"$og\"");
        $this->r->item($p->nome, 'S2', 'og:image:width e height são as dimensões reais do arquivo', $dim !== false && $largura === (string) $dim[0] && $altura === (string) $dim[1],
            "declarado={$largura}x{$altura} real=" . ($dim !== false ? $dim[0] . 'x' . $dim[1] : '?'));
        $this->r->item($p->nome, 'S3', 'og:image:alt descreve a imagem e twitter:image/card batem', trim($alt) !== ''
            && $p->meta('name', 'twitter:image') === $og && $p->meta('name', 'twitter:card') === 'summary_large_image');

        if ($ehHome) {
            $esperado = $base . '/assets/og-home.png';
            $this->r->item($p->nome, 'S4', 'a home usa a imagem social própria de 1200 × 630 px', $og === $esperado && $largura === '1200' && $altura === '630', "og:image=\"$og\" {$largura}x{$altura}");
            $this->r->item($p->nome, 'S5', 'o alt da imagem social cita os valores do exemplo (R$ 300 e R$ 100)', str_contains($alt, 'R$ 300') && str_contains($alt, 'R$ 100'), "alt=\"$alt\"");
        }
    }

    private function idsUnicos(Pagina $p): void
    {
        $contagem = array_count_values($p->ids());
        $repetidos = array_keys(array_filter($contagem, static fn (int $n): bool => $n > 1));
        $vazios = in_array('', $p->ids(), true);
        $this->r->item($p->nome, 'I1', 'todo id é único e não vazio', $repetidos === [] && !$vazios, 'repetidos: ' . implode(', ', $repetidos) . ($vazios ? ' (há id vazio)' : ''));
    }

    private function referenciasAria(Pagina $p): void
    {
        $ids = array_flip($p->ids());
        $quebradas = [];

        foreach (['aria-labelledby', 'aria-describedby', 'aria-controls'] as $atributo) {
            foreach ($p->q("//*[@$atributo]") as $no) {
                foreach (preg_split('/\s+/', trim($no->getAttribute($atributo))) ?: [] as $alvo) {
                    if ($alvo !== '' && !isset($ids[$alvo])) {
                        $quebradas[] = "$atributo=\"$alvo\"";
                    }
                }
            }
        }

        foreach ($p->q('//label[@for]') as $rotulo) {
            if (!isset($ids[$rotulo->getAttribute('for')])) {
                $quebradas[] = 'for="' . $rotulo->getAttribute('for') . '"';
            }
        }

        $this->r->item($p->nome, 'I2', 'aria-labelledby, aria-describedby, aria-controls e for apontam para ids que existem', $quebradas === [], implode(', ', array_unique($quebradas)));
    }

    /**
     * Um href local visto de uma página que está na raiz do site: caminho absoluto, sem query nem fragmento.
     * Caminho vazio quer dizer "a própria página" (href que começa em # ou ?). Nunca usar strtok aqui: ele
     * pula um delimitador no começo e transformaria "#exemplo" em "exemplo".
     *
     * @return array{caminho: string, fragmento: ?string}|null
     */
    private function normalizarLocal(string $href): ?array
    {
        if ($href === '' || preg_match('#^([a-z][a-z0-9+.-]*:|//)#i', $href) === 1) {
            return null;
        }

        $fragmento = str_contains($href, '#') ? substr($href, (int) strpos($href, '#') + 1) : null;
        $caminho = self::semConsulta($href);

        if ($caminho !== '' && $caminho[0] !== '/') {
            $caminho = '/' . $caminho;
        }

        return ['caminho' => $caminho, 'fragmento' => $fragmento];
    }

    /** O que vem antes do primeiro ? ou #. */
    private static function semConsulta(string $href): string
    {
        return (string) (preg_split('/[?#]/', $href, 2)[0] ?? '');
    }

    private function ehDoApp(string $caminho): bool
    {
        return $caminho === '/app' || str_starts_with($caminho, '/app/');
    }

    private function ancoras(Pagina $p): void
    {
        $quebradas = [];
        $total = 0;

        foreach ($p->q('//a[@href]') as $a) {
            $href = $a->getAttribute('href');
            $local = $this->normalizarLocal($href);

            if ($href === '#' || $href === '') {
                $quebradas[] = "href vazio ou \"#\" em \"" . Pagina::texto($a) . '"';
                continue;
            }

            if ($local === null || $local['fragmento'] === null || $local['fragmento'] === '' || $this->ehDoApp($local['caminho'])) {
                continue;
            }

            $total++;
            $alvo = $local['caminho'] === '/' ? 'index.php' : ltrim($local['caminho'], '/');
            $mesma = $local['caminho'] === '' || $alvo === $p->nome;
            $pagina = $mesma ? $p : (str_ends_with($alvo, '.php') && is_file($this->publico() . '/' . $alvo) ? $this->renderizar($alvo) : null);

            if ($pagina === null) {
                $quebradas[] = "$href (a página de destino não renderiza)";
            } elseif (!in_array($local['fragmento'], $pagina->ids(), true)) {
                $quebradas[] = "$href (não há id \"{$local['fragmento']}\" em {$pagina->nome})";
            }
        }

        $this->r->item($p->nome, 'A1', "todo link com #fragmento (mesma página ou outra página do site) chega a um id que existe ($total conferidos)", $quebradas === [], implode(' ; ', array_slice($quebradas, 0, 6)));
    }

    private function links(Pagina $p): void
    {
        $inexistentes = [];
        $inseguros = [];
        $app = [(string) ($this->config['app_login_url'] ?? ''), (string) ($this->config['app_signup_url'] ?? '')];
        $nao_configurados = [];
        $conferidos = 0;

        $recursos = array_merge(
            array_map(static fn (DOMElement $e): string => $e->getAttribute('href'), $p->q('//a[@href]|//link[@href]')),
            array_map(static fn (DOMElement $e): string => $e->getAttribute('src'), $p->q('//script[@src]|//img[@src]'))
        );

        foreach ($recursos as $href) {
            $local = $this->normalizarLocal($href);

            if ($local === null || $local['caminho'] === '') {
                continue;
            }

            if ($this->ehDoApp($local['caminho'])) {
                if (!in_array($local['caminho'], $app, true)) {
                    $nao_configurados[] = $href;
                }
                continue;
            }

            $conferidos++;
            $arquivo = $this->caminhoParaArquivo($local['caminho']);

            if ($arquivo === null || !is_file($arquivo)) {
                $inexistentes[] = $href;
            }
        }

        foreach ($p->q('//a[@href]') as $a) {
            $href = trim($a->getAttribute('href'));

            if (preg_match('#^(javascript|data):#i', $href) === 1 || preg_match('#^http://#i', $href) === 1) {
                $inseguros[] = $href;
            }

            if (strtolower($a->getAttribute('target')) === '_blank' && !str_contains(strtolower($a->getAttribute('rel')), 'noopener')) {
                $inseguros[] = "target=_blank sem noopener: $href";
            }
        }

        $this->r->item($p->nome, 'L1', "todo link, script, folha de estilo e imagem local aponta para um arquivo que existe ($conferidos conferidos)", $inexistentes === [], implode(', ', array_unique($inexistentes)));
        $this->r->item($p->nome, 'L2', 'links para /app/ usam só os destinos configurados (o app não é servido aqui e não é verificado)', $nao_configurados === [], implode(', ', array_unique($nao_configurados)));
        $this->r->item($p->nome, 'L3', 'sem javascript:, data: nem http:; target=_blank leva rel="noopener"', $inseguros === [], implode(' ; ', array_unique($inseguros)));
    }

    private function imagens(Pagina $p): void
    {
        $problemas = [];
        $total = 0;

        foreach ($p->q('//img') as $img) {
            $total++;
            $src = $img->getAttribute('src');
            $local = $this->normalizarLocal($src);
            $arquivo = $local !== null ? $this->caminhoParaArquivo($local['caminho']) : null;

            if (!$img->hasAttribute('alt')) {
                $problemas[] = "$src sem alt";
                continue;
            }

            $conteudo = $p->q('ancestor::figure', $img) !== [];

            if (!$conteudo) {
                continue;
            }

            $dim = $arquivo !== null && is_file($arquivo) ? @getimagesize($arquivo) : false;
            $largura = $img->getAttribute('width');
            $altura = $img->getAttribute('height');

            if ($dim === false) {
                $problemas[] = "$src não existe ou não é imagem";
            } elseif ($largura !== (string) $dim[0] || $altura !== (string) $dim[1]) {
                $problemas[] = "$src width/height \"{$largura}x{$altura}\" diferem do arquivo ({$dim[0]}x{$dim[1]})";
            }

            if (mb_strlen(trim($img->getAttribute('alt'))) < 20) {
                $problemas[] = "$src com alt curto demais para uma captura";
            }
        }

        $this->r->item($p->nome, 'G1', "toda <img> tem alt; as figuras têm alt específico e width/height iguais aos do arquivo ($total imagens)", $problemas === [], implode(' ; ', $problemas));
    }

    private function jsonLd(Pagina $p, bool $ehHome): void
    {
        $blocos = $p->q('//script[@type="application/ld+json"]');

        if (!$ehHome) {
            $this->r->item($p->nome, 'J0', 'fora da home não há JSON-LD', $blocos === [], 'blocos=' . count($blocos));

            return;
        }

        $dados = null;
        $erro = '';

        if (count($blocos) === 1) {
            try {
                $dados = json_decode($blocos[0]->textContent, true, 512, JSON_THROW_ON_ERROR);
            } catch (JsonException $e) {
                $erro = $e->getMessage();
            }
        }

        $this->r->item($p->nome, 'J1', 'a home tem um único bloco JSON-LD e ele decodifica', is_array($dados), 'blocos=' . count($blocos) . " $erro");

        if (!is_array($dados)) {
            return;
        }

        $base = (string) ($this->config['site_url'] ?? '');
        $grafo = is_array($dados['@graph'] ?? null) ? $dados['@graph'] : [];
        $tipos = array_map(static fn ($n): string => is_array($n) ? (string) ($n['@type'] ?? '') : '', $grafo);
        sort($tipos);
        $this->r->item($p->nome, 'J2', '@context schema.org e exatamente WebSite e WebApplication', ($dados['@context'] ?? '') === 'https://schema.org' && $tipos === ['WebApplication', 'WebSite'], implode(',', $tipos));

        $porTipo = [];
        foreach ($grafo as $no) {
            if (is_array($no)) {
                $porTipo[(string) ($no['@type'] ?? '')] = $no;
            }
        }

        $site = $porTipo['WebSite'] ?? [];
        $app = $porTipo['WebApplication'] ?? [];
        $marca = (string) ($this->config['brand_name'] ?? '');
        $ok = ($site['@id'] ?? '') === $base . '/#website' && ($app['@id'] ?? '') === $base . '/#webapp'
            && ($site['url'] ?? '') === $base . '/' && ($app['url'] ?? '') === $base . '/'
            && ($site['name'] ?? '') === $marca && ($app['name'] ?? '') === $marca
            && ($site['inLanguage'] ?? '') === 'pt-BR' && ($app['inLanguage'] ?? '') === 'pt-BR'
            && ($app['applicationCategory'] ?? '') === 'FinanceApplication'
            && (($site['about']['@id'] ?? '') === $base . '/#webapp');
        $this->r->item($p->nome, 'J3', 'ids canônicos, url, nome da marca, idioma pt-BR, categoria financeira e about ligando o site ao aplicativo', $ok, json_encode([$site['@id'] ?? null, $app['@id'] ?? null, $app['applicationCategory'] ?? null]) ?: '');

        $recursos = $app['featureList'] ?? null;
        $this->r->item($p->nome, 'J4', 'featureList é uma lista não vazia de textos curtos, e o app não declara avaliação, review nem FAQ',
            is_array($recursos) && $recursos !== [] && array_filter($recursos, static fn ($r): bool => !is_string($r) || $r === '' || mb_strlen($r) > 80) === []
            && !isset($app['aggregateRating'], $app['review']) && !str_contains((string) json_encode($dados), 'FAQPage'));
    }

    private function medicao(Pagina $p): void
    {
        if ($this->medidos === null) {
            $this->r->item($p->nome, 'M0', 'MEASURED de consent.js foi lido', false, 'não consegui ler a lista (formato mudou?)');

            return;
        }

        $problemas = [];
        $assinatura = (string) ($this->config['app_signup_url'] ?? '');

        foreach ($p->q('//*[@data-track or @data-track-value or @data-track-view]') as $no) {
            $tag = strtolower($no->tagName);
            $evento = $no->getAttribute('data-track');
            $valor = $no->getAttribute('data-track-value');
            $exposicao = $no->getAttribute('data-track-view');
            $rotulo = "<$tag" . ($no->getAttribute('id') !== '' ? ' id=' . $no->getAttribute('id') : '') . '>';

            if ($no->hasAttribute('data-track')) {
                $def = $this->medidos[$evento] ?? null;
                $esperado = $def['on'] ?? null;

                if ($def === null || !in_array($esperado, ['click', 'toggle'], true)) {
                    $problemas[] = "$rotulo data-track=\"$evento\" fora de MEASURED";
                } elseif ($esperado === 'click' && $tag !== 'a') {
                    $problemas[] = "$rotulo: evento de clique só vale em <a>";
                } elseif ($esperado === 'toggle' && $tag !== 'details') {
                    $problemas[] = "$rotulo: evento de abertura só vale em <details>";
                } elseif (!in_array($valor, $def['values'] ?? [], true)) {
                    $problemas[] = "$rotulo $evento com valor \"$valor\" fora da lista";
                }
            } elseif ($no->hasAttribute('data-track-value')) {
                $problemas[] = "$rotulo data-track-value sem data-track";
            }

            if ($no->hasAttribute('data-track-view')) {
                $def = $this->medidos[$exposicao] ?? null;

                if (($def['on'] ?? null) !== 'view') {
                    $problemas[] = "$rotulo data-track-view=\"$exposicao\" não é uma exposição de MEASURED";
                } elseif (!in_array($tag, ['h1', 'h2', 'h3', 'h4'], true)) {
                    $problemas[] = "$rotulo: exposição só vale em título";
                }
            }
        }

        foreach ($p->q('//a[@href]') as $a) {
            $local = $this->normalizarLocal($a->getAttribute('href'));

            if ($local !== null && $assinatura !== '' && $local['caminho'] === $assinatura && $a->getAttribute('data-track') !== 'signup_click') {
                $problemas[] = 'link de cadastro sem data-track="signup_click": "' . Pagina::texto($a) . '"';
            }
        }

        $this->r->item($p->nome, 'M1', 'data-track* só com eventos, tipos de elemento e valores de MEASURED; todo link de cadastro é medido', $problemas === [], implode(' ; ', array_slice($problemas, 0, 6)));
    }

    private function navegacao(Pagina $p): void
    {
        $faltam = [];

        foreach ((array) ($this->config['nav'] ?? []) as $item) {
            if ($p->um('//nav[@aria-label="Navegação principal"]//a[@href="' . $item['href'] . '"]') === null) {
                $faltam[] = "menu: {$item['label']}";
            }
        }

        foreach ((array) ($this->config['footer_nav'] ?? []) as $item) {
            if ($p->um('//footer//a[@href="' . $item['href'] . '"]') === null) {
                $faltam[] = "rodapé: {$item['label']}";
            }
        }

        $entrar = $p->um('//div[' . Pagina::classe('header-actions') . ']//a[@href="' . ($this->config['app_login_url'] ?? '') . '"]');
        $criar = $p->um('//div[' . Pagina::classe('header-actions') . ']//a[@href="' . ($this->config['app_signup_url'] ?? '') . '"]');

        if ($entrar === null || Pagina::texto($entrar) !== 'Entrar') {
            $faltam[] = 'cabeçalho: "Entrar"';
        }

        if ($criar === null || Pagina::texto($criar) !== 'Criar conta grátis') {
            $faltam[] = 'cabeçalho: "Criar conta grátis"';
        }

        $this->r->item($p->nome, 'N1', 'menu e rodapé trazem todos os destinos do config.php; cabeçalho tem "Entrar" e "Criar conta grátis" com os destinos configurados', $faltam === [], implode(', ', $faltam));
    }

    private function avisoDeCookies(Pagina $p): void
    {
        $aviso = $p->um('//*[@id="consent-banner"]');
        $botoes = $aviso !== null ? array_map(static fn (DOMElement $b): string => $b->getAttribute('data-consent'), $p->q('.//button[@data-consent]', $aviso)) : [];
        sort($botoes);
        $preferencias = $p->um('//footer//button[@data-consent-open]');
        $this->r->item($p->nome, 'K1', 'aviso de cookies nasce oculto, tem Aceitar e Recusar e o rodapé tem "Preferências de cookies" (oculto sem JavaScript)',
            $aviso !== null && $aviso->hasAttribute('hidden') && $botoes === ['denied', 'granted'] && $preferencias !== null && $preferencias->hasAttribute('hidden'), 'botões=' . implode(',', $botoes));
        $scripts = array_map(static fn (DOMElement $s): string => $s->getAttribute('src'), $p->q('//script[@src]'));
        $this->r->item($p->nome, 'K2', 'consent.js é carregado (sem ele não há aviso nem medição)', in_array('assets/consent.js', $scripts, true), implode(',', $scripts));
    }

    /** Fora da home: nada do que é só da home pode aparecer (imagem social, JSON-LD, título, descrição). */
    private function vazamento(Pagina $p): void
    {
        $home = $this->renderizar('index.php');

        if ($home === null) {
            $this->r->item($p->nome, 'V1', 'sem vazamento de metadados da home', false, 'a home não renderiza para comparar');

            return;
        }

        $base = (string) ($this->config['site_url'] ?? '');
        $marca = (string) ($this->config['brand_name'] ?? '');
        $problemas = [];
        $compara = [
            ['title', $home->titulo(), $p->titulo()],
            ['description', (string) $home->meta('name', 'description'), (string) $p->meta('name', 'description')],
            ['canonical', (string) $home->um('//link[@rel="canonical"]')?->getAttribute('href'), (string) $p->um('//link[@rel="canonical"]')?->getAttribute('href')],
            ['og:image', (string) $home->meta('property', 'og:image'), (string) $p->meta('property', 'og:image')],
            ['og:image:alt', (string) $home->meta('property', 'og:image:alt'), (string) $p->meta('property', 'og:image:alt')],
        ];

        foreach ($compara as [$nome, $daHome, $daPagina]) {
            if ($daHome === $daPagina) {
                $problemas[] = "$nome igual ao da home";
            }
        }

        if ($p->meta('property', 'og:image') !== $base . '/assets/app-home.png' || $p->meta('property', 'og:image:width') !== '1349' || $p->meta('property', 'og:image:height') !== '592') {
            $problemas[] = 'imagem social diferente da padrão (assets/app-home.png, 1349 × 592)';
        }

        if ($p->meta('property', 'og:image:alt') !== 'Tela inicial do ' . $marca . ' com o resumo de despesas do grupo.') {
            $problemas[] = 'descrição da imagem social diferente da padrão';
        }

        if ($p->um('//meta[@name="twitter:image:alt"]') !== null) {
            $problemas[] = 'twitter:image:alt só existe com imagem social própria';
        }

        if (str_contains($p->html, 'og-home.png')) {
            $problemas[] = 'cita og-home.png';
        }

        $this->r->item($p->nome, 'V1', 'sem vazamento de metadados da home: título, descrição, canonical e imagem social próprios ou padrão', $problemas === [], implode(' ; ', $problemas));
    }

    private function limiteDeGrupos(Pagina $p, bool $ehHome): void
    {
        $limite = $this->config['free_groups_limit'] ?? null;

        if (!is_int($limite) || $limite < 1) {
            $this->r->item($p->nome, 'X1', 'free_groups_limit é um inteiro positivo no config.php', false, 'valor=' . var_export($limite, true));

            return;
        }

        $texto = $p->textoTotal();
        $divergentes = [];
        $mencoes = 0;

        if (preg_match_all('/(?<![\d.,])(\d+)\s+grupos?\b|\blimite de (\d+)\b/iu', $texto, $achados, PREG_SET_ORDER) !== false) {
            foreach ($achados as $a) {
                $n = (int) ($a[1] !== '' ? $a[1] : ($a[2] ?? 0));
                $mencoes++;

                if ($n !== $limite) {
                    $divergentes[] = trim($a[0]);
                }
            }
        }

        $this->r->item($p->nome, 'X1', "todo número ligado a \"grupos\" ou a \"limite de\" é o limite configurado ($limite; $mencoes menções)", $divergentes === [], implode(' ; ', $divergentes));

        if ($ehHome) {
            $hero = $p->um('//section[' . Pagina::classe('hero') . ']');
            $faq = $p->um('//*[@id="faq-gratuidade"]');
            $this->r->item($p->nome, 'X2', 'o limite aparece na abertura (hero) e na pergunta "É grátis?"',
                $hero !== null && str_contains(Pagina::texto($hero), "até $limite grupos") && $faq !== null && str_contains(Pagina::texto($faq), "até $limite grupos"));
        }
    }

    // --- contratos de conteúdo ----------------------------------------------------------------

    /** Extrai os valores "R$ n" (inteiros, em reais) de um texto, na ordem em que aparecem. @return list<int> */
    private function reais(string $texto): array
    {
        preg_match_all('/R\$ ?(\d{1,3}(?:\.\d{3})+|\d+)(?![\d]|,\d)/u', $texto, $m);

        return array_map(static fn (string $v): int => (int) str_replace('.', '', $v), $m[1]);
    }

    private function conteudoDaHome(Pagina $p): void
    {
        // Exemplo integrado (#exemplo): R$ 300 entre três participantes, vendo pela Ana.
        $ex = $p->um('//*[@id="exemplo"]');
        $ok = false;
        $detalhe = 'sem #exemplo';

        if ($ex !== null) {
            $rotulo = $p->um('.//h2', $ex);
            $dds = array_map(static fn (DOMElement $d): string => Pagina::texto($d), $p->q('.//dl//dd', $ex));
            $resultado = $p->um('.//*[' . Pagina::classe('example-result') . ']', $ex);
            $pessoal = $p->um('.//*[' . Pagina::classe('example-personal') . ']', $ex);
            $total = $this->reais($dds[0] ?? '')[0] ?? 0;
            $parte = $this->reais($dds[1] ?? '')[0] ?? 0;
            $receber = $this->reais($resultado !== null ? (Pagina::texto($p->um('.//strong', $resultado) ?? $resultado)) : '')[0] ?? 0;
            $devem = $this->reais($resultado !== null ? Pagina::texto($resultado) : '');
            $meus = $this->reais($pessoal !== null ? Pagina::texto($p->um('.//strong', $pessoal) ?? $pessoal) : '')[0] ?? 0;
            $titulo = $rotulo !== null && $rotulo->getAttribute('id') === $ex->getAttribute('aria-labelledby');
            $ok = $titulo && count($dds) === 2 && $total === 300 && $parte === 100 && $total === 3 * $parte
                && $receber === $total - $parte && in_array($parte, $devem, true) && $meus === $parte
                && str_contains(Pagina::texto($ex), 'Exemplo fictício');
            $detalhe = "dd=" . implode('|', $dds) . " receber=$receber meusGastos=$meus titulo=" . ($titulo ? 'ok' : 'não liga ao heading');
        }

        $this->r->item($p->nome, 'E1', '#exemplo: título ligado por aria-labelledby, R$ 300 e três participantes, parte de R$ 100, R$ 200 a receber, R$ 100 devidos por pessoa e R$ 100 em Meus gastos', $ok, $detalhe);

        // Viagem de R$ 900 (R$ 300 por pessoa) e passeio em que só parte do grupo divide.
        $todos = $p->um('//*[@id="viagem-todos"]');
        $ok = false;
        $detalhe = 'sem #viagem-todos';

        if ($todos !== null) {
            $pagos = array_map(fn (DOMElement $d): int => $this->reais(Pagina::texto($d))[0] ?? 0, $p->q('.//dl//dd', $todos));
            $totais = array_map(fn (DOMElement $d): int => $this->reais(Pagina::texto($d))[0] ?? 0, $p->q('.//*[' . Pagina::classe('example-total') . ']//strong', $todos));
            $ok = array_sum($pagos) === 900 && ($totais[0] ?? 0) === 900 && ($totais[1] ?? 0) === 300 && 900 === 3 * 300
                && str_contains(Pagina::texto($todos), 'Carla transfere R$ 300 para Ana');
            $detalhe = 'pagos=' . implode('+', $pagos) . ' totais=' . implode('/', $totais);
        }

        $this->r->item($p->nome, 'E2', '#viagem-todos: R$ 900 no total, R$ 300 por pessoa, e Carla transfere R$ 300 para Ana', $ok, $detalhe);

        $parcial = $p->um('//*[@id="viagem-parcial"]');
        $ok = false;
        $detalhe = 'sem #viagem-parcial';

        if ($parcial !== null) {
            $dds = array_map(fn (DOMElement $d): int => $this->reais(Pagina::texto($d))[0] ?? 0, $p->q('.//dl//dd', $parcial));
            $resultado = Pagina::texto($parcial);
            $ok = ($dds[0] ?? 0) === 240 && ($dds[1] ?? 0) === 80 && ($dds[2] ?? 0) === 0 && 240 === 3 * 80
                && str_contains($resultado, 'Fábio tem R$ 160 a receber') && 160 === 240 - 80;
            $detalhe = 'dd=' . implode('|', $dds);
        }

        $this->r->item($p->nome, 'E3', '#viagem-parcial: R$ 240 entre três (R$ 80 cada), R$ 0 para quem não foi, R$ 160 a receber', $ok, $detalhe);

        // As dez perguntas do Specify: ids, resumo, resposta, e id == valor medido.
        $esperadas = array_values(array_filter(array_keys(array_flip($this->medidos['faq_open']['values'] ?? []))));
        $entradas = $p->q('//details[' . Pagina::classe('faq-entry') . ']');
        $ids = array_map(static fn (DOMElement $d): string => $d->getAttribute('id'), $entradas);
        $problemas = [];

        foreach ($entradas as $d) {
            $resumo = $p->um('.//summary', $d);
            $resposta = $p->um('.//*[' . Pagina::classe('faq-answer') . ']', $d);

            if ($resumo === null || Pagina::texto($resumo) === '' || $resposta === null || Pagina::texto($resposta) === '') {
                $problemas[] = $d->getAttribute('id') . ' sem resumo ou sem resposta';
            }

            if ($d->getAttribute('data-track') !== 'faq_open' || $d->getAttribute('data-track-value') !== $d->getAttribute('id')) {
                $problemas[] = $d->getAttribute('id') . ': data-track/data-track-value não é "faq_open" + o próprio id';
            }
        }

        $this->r->item($p->nome, 'F1', 'FAQ: exatamente as ' . count($esperadas) . ' perguntas de MEASURED, cada uma com resumo, resposta e o próprio id como valor medido',
            count($entradas) === 10 && $ids === $esperadas && $problemas === [], 'ids=' . implode(',', $ids) . ' ' . implode(' ; ', $problemas));

        // Demonstração: as três telas com figura, legenda e acesso à imagem ampliada.
        $faltam = [];

        foreach (['tela-grupo', 'tela-por-dia', 'tela-por-categoria'] as $id) {
            $fig = $p->um('//figure[@id="' . $id . '"]');

            if ($fig === null || $p->um('.//img', $fig) === null || $p->um('.//figcaption', $fig) === null || $p->um('.//a[@target="_blank"]', $fig) === null) {
                $faltam[] = $id;
            }
        }

        $this->r->item($p->nome, 'P1', 'demonstração: as três telas são <figure> com imagem, legenda e link para a imagem ampliada', $faltam === [], implode(', ', $faltam));

        // Os dois pilares e os passos das duas jornadas.
        $passos = array_map(static fn (string $id): int => count($p->q('//*[@id="' . $id . '"]//ol/li')), ['caminho-grupo', 'caminho-individual']);
        $this->r->item($p->nome, 'P2', 'dois pilares (#grupos, #meus-gastos) e duas jornadas com três passos cada, ambas no HTML', $p->um('//*[@id="grupos"]') !== null && $p->um('//*[@id="meus-gastos"]') !== null && $passos === [3, 3], 'passos=' . implode('/', $passos));

        // Atalhos do hero: "Ver como funciona" e o acesso direto ao exemplo.
        $hero = $p->um('//section[' . Pagina::classe('hero') . ']');
        $this->r->item($p->nome, 'P3', 'hero liga a #como-funciona e a #exemplo',
            $hero !== null && $p->um('.//a[@href="#como-funciona"]', $hero) !== null && $p->um('.//a[@href="#exemplo"]', $hero) !== null);
    }

    private function conteudoDePrecos(Pagina $p): void
    {
        $planos = (array) ($this->config['plans'] ?? []);
        $ordem = $p->q('//*[' . Pagina::classe('free-terms') . ' or ' . Pagina::classe('plan-grid') . ']');
        $primeira = $ordem[0] ?? null;
        $this->r->item($p->nome, 'Q1', 'as condições gratuitas (.free-terms) vêm antes da comparação dos planos (.plan-grid)', $primeira !== null && str_contains(' ' . $primeira->getAttribute('class') . ' ', ' free-terms '));

        $problemas = [];
        $cartoes = $p->q('//article[' . Pagina::classe('plan-card') . ']');

        if (count($cartoes) !== count($planos)) {
            $problemas[] = 'cartões=' . count($cartoes) . ' planos no config=' . count($planos);
        }

        foreach ($planos as $i => $plano) {
            $cartao = $cartoes[$i] ?? null;

            if ($cartao === null) {
                continue;
            }

            $texto = Pagina::texto($cartao);
            $cta = $p->um('.//a[' . Pagina::classe('btn') . ']', $cartao);

            if (!str_contains($texto, (string) $plano['name']) || !str_contains($texto, (string) $plano['price'])) {
                $problemas[] = "cartão {$plano['name']} sem nome ou preço do config";
            }

            if (($plano['badge'] ?? null) !== null && !str_contains($texto, (string) $plano['badge'])) {
                $problemas[] = "cartão {$plano['name']} sem o selo \"{$plano['badge']}\"";
            }

            if ($cta === null || $cta->getAttribute('href') !== ($this->config['app_signup_url'] ?? null) || Pagina::texto($cta) !== (string) $plano['cta_label']) {
                $problemas[] = "CTA de {$plano['name']} não leva ao cadastro configurado com o rótulo configurado";
            }
        }

        $this->r->item($p->nome, 'Q2', 'cada plano do config.php vira um cartão com nome, preço, selo e CTA para o cadastro (nunca um checkout)', $problemas === [], implode(' ; ', $problemas));
    }

    private function conteudoDeRecursos(Pagina $p): void
    {
        $obrigatorios = ['grupos', 'divisao', 'saldos-e-acerto', 'meus-gastos', 'contato-e-avisos'];
        $this->r->item($p->nome, 'U1', 'os blocos estáveis a que a home e o manual apontam existem: ' . implode(', ', $obrigatorios), array_diff($obrigatorios, $p->ids()) === [], 'faltam: ' . implode(', ', array_diff($obrigatorios, $p->ids())));
    }

    private function conteudoDoManual(Pagina $p): void
    {
        $originais = ['criar-conta', 'criar-grupo', 'convidar', 'chave-pix', 'lancar-despesa', 'entender-divisao', 'pagar', 'fechar-ciclo', 'historico', 'acompanhar-gastos'];
        $this->r->item($p->nome, 'U2', 'os ids originais do manual foram preservados', array_diff($originais, $p->ids()) === [], 'faltam: ' . implode(', ', array_diff($originais, $p->ids())));

        $atalhos = ['rateio-parcial', 'parcelas', 'saldos', 'acompanhar-gastos'];
        $faltam = [];

        foreach ($atalhos as $id) {
            if ($p->um('//nav[' . Pagina::classe('shortcuts') . ']//a[@href="#' . $id . '"]') === null) {
                $faltam[] = $id;
            }
        }

        foreach (['/contato.php', '/sugestoes.php'] as $destino) {
            if ($p->um('//aside[' . Pagina::classe('support-box') . ']//a[@href="' . $destino . '"]') === null) {
                $faltam[] = $destino;
            }
        }

        $this->r->item($p->nome, 'U3', 'atalhos (rateio parcial, parcelas, saldos, Meus gastos) e caixa de suporte com Contato e Sugestões', $faltam === [], implode(', ', $faltam));

        $indice = $p->q('//nav[@aria-label]//a[starts-with(@href, "#")]');
        $this->r->item($p->nome, 'U4', 'o índice do manual existe e tem links', count($indice) >= 10, 'links=' . count($indice));
    }

    // --- verificações do site todo ------------------------------------------------------------

    /** @param list<string> $paginas */
    public function conferirConjunto(array $paginas): void
    {
        $titulos = [];

        foreach ($paginas as $nome) {
            $p = $this->renderizar($nome);

            if ($p !== null) {
                $titulos[$nome] = $p->titulo();
            }
        }

        $repetidos = array_keys(array_filter(array_count_values($titulos), static fn (int $n): bool => $n > 1));
        $this->r->item('(conjunto)', 'T4', 'cada página verificada tem um título diferente', $repetidos === [], implode(' ; ', $repetidos));

        $sitemap = $this->publico() . '/sitemap.xml';
        $problemas = [];
        $base = (string) ($this->config['site_url'] ?? '');

        if (!is_file($sitemap)) {
            $problemas[] = 'sitemap.xml não existe';
        } else {
            $xml = @simplexml_load_file($sitemap);

            if ($xml === false) {
                $problemas[] = 'sitemap.xml não é XML válido';
            } else {
                foreach ($xml->url as $url) {
                    $loc = (string) $url->loc;
                    $arquivo = str_starts_with($loc, $base) ? $this->caminhoParaArquivo(substr($loc, strlen($base))) : null;

                    if ($arquivo === null || !is_file($arquivo)) {
                        $problemas[] = $loc;
                    }
                }
            }
        }

        $this->r->item('(conjunto)', 'Z1', 'todo endereço do sitemap.xml é uma página que existe', $problemas === [], implode(', ', $problemas));
    }

    public function conferirReadme(): void
    {
        $arquivo = $this->raiz . '/README.md';

        if (!is_file($arquivo)) {
            $this->r->item('README.md', 'W0', 'site/README.md existe', false, $arquivo);

            return;
        }

        $md = str_replace("\r\n", "\n", (string) file_get_contents($arquivo));
        $repo = $this->raizDoRepositorio();
        $semArquivo = [];
        $semAlvo = [];
        $ids = [];

        foreach (['index.php', 'recursos.php', 'manual.php', 'precos.php', 'guias.php'] as $nome) {
            $pagina = $this->renderizar($nome);
            $ids = array_merge($ids, $pagina?->ids() ?? []);
        }

        $ids = array_flip($ids);
        preg_match_all('/`([^`\n]+)`/', $md, $codigos);

        foreach (array_unique($codigos[1]) as $token) {
            if (preg_match('/[\s*<>{}()$|]/', $token) === 1) {
                continue;
            }

            if (preg_match('#^(site|docs|backend|frontend|\.github)/#', $token) === 1) {
                $relativo = rtrim($token, '/');
                $alvo = str_starts_with($relativo, 'site/') ? $this->raiz . '/' . substr($relativo, 5) : ($repo !== null ? $repo . '/' . $relativo : null);

                if ($alvo !== null && !file_exists($alvo)) {
                    $semArquivo[] = $token;
                }
            } elseif (preg_match('/^[\w.-]+\.(php|js|css|png|md|sh|html|xml|txt)$/', $token) === 1) {
                if (!$this->existeNoSite(basename($token))) {
                    $semArquivo[] = $token;
                }
            } elseif (preg_match('/^#[a-z][a-z0-9-]*$/', $token) === 1) {
                if (!isset($ids[substr($token, 1)])) {
                    $semAlvo[] = $token;
                }
            }
        }

        $this->r->item('README.md', 'W1', 'todo caminho e arquivo citado em `código` existe', $semArquivo === [], implode(', ', $semArquivo));
        $this->r->item('README.md', 'W2', 'todo `#id` citado existe em alguma das quatro páginas', $semAlvo === [], implode(', ', $semAlvo));

        $quebrados = [];

        if (preg_match_all('/\]\(([^)\s]+)\)/', $md, $links) !== false) {
            foreach ($links[1] as $destino) {
                if (preg_match('#^([a-z][a-z0-9+.-]*:|\#)#i', $destino) === 1) {
                    continue;
                }

                $caminho = self::semConsulta($destino);

                if ($caminho !== '' && !file_exists($this->raiz . '/' . $caminho)) {
                    $quebrados[] = $destino;
                }
            }
        }

        $this->r->item('README.md', 'W3', 'todo link relativo do README resolve', $quebrados === [], implode(', ', $quebrados));

        $chaves = [];

        if (preg_match('/^## Uma fonte só\n(.*?)(?=^## )/ms', $md, $secao) === 1 && preg_match_all('/`([a-z]+(?:_[a-z]+)+)`/', $secao[1], $achadas) !== false) {
            foreach (array_unique($achadas[1]) as $chave) {
                if (!array_key_exists($chave, $this->config)) {
                    $chaves[] = $chave;
                }
            }
        }

        $this->r->item('README.md', 'W4', 'toda chave citada em "Uma fonte só" existe no config.php', $chaves === [], implode(', ', $chaves));
        $this->r->item('README.md', 'W5', 'o README ensina o comando desta verificação e o arquivo existe', str_contains($md, 'php site/tools/check-landing.php') && is_file(__FILE__));

        // Todo evento e todo valor de MEASURED consta na tabela de docs/analytics/README.md (só com o repositório inteiro).
        if ($repo !== null && is_file($repo . '/docs/analytics/README.md') && $this->medidos !== null) {
            $doc = (string) file_get_contents($repo . '/docs/analytics/README.md');
            $faltam = [];

            foreach ($this->medidos as $evento => $def) {
                foreach (array_merge([$evento], $def['values'] ?? []) as $termo) {
                    if (!str_contains($doc, '`' . $termo . '`')) {
                        $faltam[] = $termo;
                    }
                }
            }

            $this->r->item('README.md', 'W6', 'todo evento e valor de MEASURED consta, entre crases, em docs/analytics/README.md', $faltam === [], implode(', ', $faltam));
        }
    }

    private function existeNoSite(string $nome): bool
    {
        foreach (['public', 'public/assets', 'src', 'src/templates', 'src/legal', 'tools'] as $pasta) {
            if (is_file($this->raiz . '/' . $pasta . '/' . $nome)) {
                return true;
            }
        }

        return is_file($this->raiz . '/' . $nome);
    }
}

// ------------------------------------------------------------------------------------------------
// Principal
// ------------------------------------------------------------------------------------------------
$raiz = dirname(__DIR__);
$paginas = [];
$silencioso = false;
$args = array_slice($argv, 1);

for ($i = 0; $i < count($args); $i++) {
    switch ($args[$i]) {
        case '--root':
            $raiz = (string) ($args[++$i] ?? '');
            break;
        case '--page':
            $paginas[] = (string) ($args[++$i] ?? '');
            break;
        case '--quiet':
            $silencioso = true;
            break;
        case '--help':
        case '-h':
            echo "Uso: php site/tools/check-landing.php [--page ARQUIVO.php]... [--root DIR] [--quiet]\n";
            exit(0);
        default:
            fwrite(STDERR, "opção desconhecida: {$args[$i]}\n");
            exit(2);
    }
}

$raiz = rtrim(str_replace('\\', '/', $raiz), '/');

if (!is_file($raiz . '/public/index.php') || !is_file($raiz . '/src/config.php')) {
    fwrite(STDERR, "--root deve apontar para a pasta que tem public/ e src/ (recebi: $raiz)\n");
    exit(2);
}

$padrao = ['index.php', 'recursos.php', 'precos.php', 'manual.php', 'guias.php'];
$paginas = $paginas === [] ? $padrao : $paginas;

foreach ($paginas as $nome) {
    if (preg_match('/^[a-z0-9-]+\.php$/', $nome) !== 1) {
        fwrite(STDERR, "nome de página inválido: $nome\n");
        exit(2);
    }
}

$relatorio = new Relatorio($silencioso);
$v = new Verificador($raiz, $relatorio);
$v->carregarConfig();
$v->carregarMedidos();

if ($v->config === []) {
    fwrite(STDERR, "config.php não devolveu um array\n");
    exit(2);
}

foreach ($paginas as $nome) {
    if (!is_file($raiz . '/public/' . $nome)) {
        $relatorio->item($nome, 'R0', 'a página existe em public/', false, $raiz . '/public/' . $nome);
        continue;
    }

    $v->conferirPagina($nome, $nome === 'index.php', false);
}

// Uma página fora da home, sempre, para detectar vazamento de metadados mesmo quando se pede só a home.
if (!in_array('contato.php', $paginas, true) && is_file($raiz . '/public/contato.php')) {
    $v->conferirPagina('contato.php', false, true);
}

$v->conferirConjunto($paginas);
$v->conferirReadme();

$total = count($relatorio->itens);
$falhas = $relatorio->falhas();
echo "== " . ($total - $falhas) . "/$total itens OK" . ($falhas > 0 ? ", $falhas FALHA(S)" : '') . "\n";
exit($falhas > 0 ? 1 : 0);
