<?php

declare(strict_types=1);

/**
 * Verifica os contratos do time editorial (ADR-014): agentes em `.claude/agents/`, a skill `/novo-artigo`
 * e as regras em `docs/editorial/`. A independência do `revisor` é um contrato verificável aqui: se ele
 * ganhar ferramenta de escrita, este script reprova.
 *
 * Uso: php site/tools/check-editorial.php [--root DIR]   (DIR = raiz do repositório)
 * Saída: 0 se tudo passa, 1 se algum item falha.
 */

$raiz = dirname(__DIR__, 2);

if (($argv[1] ?? '') === '--root' && isset($argv[2])) {
    $raiz = rtrim(str_replace('\\', '/', $argv[2]), '/');
}

$falhas = 0;

function item(bool $ok, string $descricao, string $detalhe = ''): void
{
    global $falhas;
    echo ($ok ? 'OK    ' : 'FALHA ') . $descricao . (!$ok && $detalhe !== '' ? " — $detalhe" : '') . "\n";
    $falhas += $ok ? 0 : 1;
}

function ler(string $caminho): ?string
{
    return is_file($caminho) ? str_replace("\r\n", "\n", (string) file_get_contents($caminho)) : null;
}

/** @return array{name: string, description: string, tools: list<string>, corpo: string}|null */
function agente(string $texto): ?array
{
    if (preg_match('/\A---\n(.*?)\n---\n(.*)\z/s', $texto, $m) !== 1) {
        return null;
    }

    $campos = [];

    foreach (explode("\n", $m[1]) as $linha) {
        if (preg_match('/^([a-z]+):\s*(.*)$/', $linha, $c) === 1) {
            $campos[$c[1]] = trim($c[2]);
        }
    }

    return [
        'name' => $campos['name'] ?? '',
        'description' => $campos['description'] ?? '',
        'tools' => array_values(array_filter(array_map('trim', explode(',', $campos['tools'] ?? '')))),
        'corpo' => $m[2],
    ];
}

// --- docs/editorial -----------------------------------------------------------------------------------
$readme = ler("$raiz/docs/editorial/README.md");
$checklist = ler("$raiz/docs/editorial/checklist-revisao.md");
$modelo = ler("$raiz/docs/editorial/templates/plano-artigo.md");

foreach (['## Ciclo e portões', '## Autoria', '## Exemplos numéricos', '## Limpeza depois do merge'] as $titulo) {
    item($readme !== null && str_contains($readme, "\n$titulo\n"), "docs/editorial/README.md tem \"$titulo\"");
}

$numerados = $checklist === null ? 0 : preg_match_all('/^[1-7]\. .*[Ee]vidência: comando e resultado/m', $checklist);
item($numerados === 7, 'checklist-revisao.md tem os 7 itens, cada um com "evidência: comando e resultado"', "itens=$numerados");

foreach (['Decisão', 'Valor exclusivo', 'Vizinhos considerados', 'Estrutura', 'Fatos do produto a conferir', 'Exemplo numérico', 'Ligação com home e cadastro', 'Slug e metadados'] as $campo) {
    item($modelo !== null && str_contains($modelo, "**$campo:**"), "templates/plano-artigo.md tem o campo \"$campo\"");
}

// --- agentes ------------------------------------------------------------------------------------------
$referenciasEsperadas = [
    'editor-chefe' => 'docs/editorial/templates/plano-artigo.md',
    'redator' => 'docs/editorial/README.md',
    'revisor' => 'docs/editorial/checklist-revisao.md',
];

foreach (['editor-chefe', 'redator', 'revisor'] as $nome) {
    $texto = ler("$raiz/.claude/agents/$nome.md");
    $a = $texto === null ? null : agente($texto);

    item($a !== null, "agente $nome existe com frontmatter");

    if ($a === null) {
        continue;
    }

    item($a['name'] === $nome && $a['description'] !== '' && $a['tools'] !== [], "$nome: name igual ao arquivo, description e tools preenchidos");

    foreach (['## Decisão', '## Entradas', '## Saídas', '## Autonomia', '## Quando parar'] as $titulo) {
        item(str_contains($a['corpo'], "\n$titulo\n") || str_starts_with($a['corpo'], "$titulo\n"), "$nome: tem \"$titulo\"");
    }

    item(
        str_contains($a['corpo'], 'Autônomo') && str_contains($a['corpo'], 'Exige aprovação') && str_contains($a['corpo'], 'Proibido'),
        "$nome: Autonomia declara Autônomo, Exige aprovação e Proibido"
    );

    item(str_contains($a['corpo'], $referenciasEsperadas[$nome]), "$nome: cita {$referenciasEsperadas[$nome]}");

    $ferramentas = $a['tools'];
    sort($ferramentas);

    match ($nome) {
        'revisor' => item($ferramentas === ['Bash', 'Glob', 'Grep', 'Read'], 'revisor: tools é exatamente Read, Grep, Glob, Bash (sem Write nem Edit)', implode(', ', $a['tools'])),
        'editor-chefe' => item(array_intersect($ferramentas, ['Write', 'Edit']) === [], 'editor-chefe: tools sem Write nem Edit', implode(', ', $a['tools'])),
        'redator' => item(
            array_diff(['Read', 'Grep', 'Glob', 'Write', 'Edit'], $ferramentas) === [] && !in_array('Bash', $ferramentas, true),
            'redator: tools tem Read, Grep, Glob, Write, Edit e não tem Bash',
            implode(', ', $a['tools'])
        ),
    };
}

// --- skill /novo-artigo ------------------------------------------------------------------------------
$skill = ler("$raiz/.claude/skills/novo-artigo/SKILL.md");

item($skill !== null && preg_match('/\A---\nname: novo-artigo\n/', $skill) === 1, 'skill novo-artigo existe com name: novo-artigo');

foreach (['PORTÃO 1', 'PORTÃO 2', 'PORTÃO 3', 'gh pr view', 'git branch -d', 'git push origin --delete'] as $trecho) {
    item($skill !== null && str_contains($skill, $trecho), "skill novo-artigo cita \"$trecho\"");
}

item($skill !== null && !str_contains($skill, 'git branch -D'), 'skill novo-artigo nunca manda usar git branch -D');

// Aprovação e revisão em duas rodadas (achados I3 e I5 da revisão final).
item(
    $skill !== null && !str_contains($skill, '("aprovado", "pode seguir", "ajusta X e segue")') && str_contains($skill, 'repita a revisão e o portão'),
    'skill novo-artigo: pedido de ajuste não é aprovação (repete a revisão e o portão)'
);
item($skill !== null && str_contains($skill, 'segunda revisão'), 'skill novo-artigo: a página integrada passa por uma segunda revisão independente');
item(
    $checklist !== null && str_contains($checklist, 'itens 1 a 4 e 7') && str_contains($checklist, 'itens 5 e 6'),
    'checklist-revisao.md separa os itens do texto (1 a 4 e 7) dos da página (5 e 6)'
);

// Consistência da lista de guias com o sitemap e o menu (achado I6).
$guiasArquivo = "$raiz/site/src/guias.php";
$configArquivo = "$raiz/site/src/config.php";
$sitemapTexto = ler("$raiz/site/public/sitemap.xml");

if (is_file($guiasArquivo) && is_file($configArquivo) && $sitemapTexto !== null) {
    $guias = require $guiasArquivo;
    $config = require $configArquivo;
    $base = rtrim((string) $config['site_url'], '/');

    foreach ($guias as $guia) {
        $url = $base . '/guia-' . $guia['slug'] . '.php';
        item(str_contains($sitemapTexto, "<loc>$url</loc>"), "guia {$guia['slug']} está no sitemap.xml", $url);
        item(is_file("$raiz/site/public/guia-{$guia['slug']}.php"), "guia {$guia['slug']} tem a página site/public/guia-{$guia['slug']}.php");
    }

    if ($guias !== []) {
        item(str_contains($sitemapTexto, "<loc>$base/guias.php</loc>"), 'com guia publicado, guias.php está no sitemap.xml');
        $rotulos = array_column($config['nav'], 'label');
        item(in_array('Guias', $rotulos, true), 'com guia publicado, "Guias" está no menu (nav do config.php)');
    }
}

echo '== ' . ($falhas === 0 ? 'tudo OK' : "$falhas FALHA(S)") . "\n";
exit($falhas === 0 ? 0 : 1);
