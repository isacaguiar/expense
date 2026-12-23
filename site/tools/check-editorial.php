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

echo '== ' . ($falhas === 0 ? 'tudo OK' : "$falhas FALHA(S)") . "\n";
exit($falhas === 0 ? 0 : 1);
