<?php

declare(strict_types=1);

/**
 * Teste da área de guias: validação da lista, URL, índice e meta robots. Sem PHPUnit: sai com 1 na primeira falha.
 * Uso: php site/tools/tests/guias-test.php
 */

require __DIR__ . '/../../src/helpers.php';

$total = 0;

function afirmar(bool $condicao, string $nome, string $detalhe = ''): void
{
    global $total;
    $total++;

    if (!$condicao) {
        fwrite(STDERR, "FALHA $nome" . ($detalhe !== '' ? "\n  $detalhe" : '') . "\n");
        exit(1);
    }
}

function renderizar(string $pagina, ?array $guias = null): string
{
    $comando = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/render-pagina.php') . ' ' . escapeshellarg($pagina);

    if ($guias !== null) {
        $comando .= ' ' . escapeshellarg(base64_encode(json_encode($guias, JSON_UNESCAPED_UNICODE)));
    }

    return (string) shell_exec($comando . ' 2>&1');
}

$valido = ['slug' => 'viagem-em-grupo', 'title' => 'Como dividir a viagem', 'description' => 'Aprenda a dividir.', 'published' => '2026-12-23', 'updated' => '2026-12-23'];

// Validação da lista.
afirmar(guias_validar([$valido]) === [], 'guia válido não tem erro');
afirmar(guias_validar([]) === [], 'lista vazia é válida');

foreach (['Viagem', 'viagem/x', 'viagem--x', '-viagem', 'viagem.php', 'viagem x'] as $ruim) {
    afirmar(guias_validar([['slug' => $ruim] + $valido]) !== [], "slug \"$ruim\" reprova");
}

afirmar(guias_validar([$valido, $valido]) !== [], 'slug repetido reprova');
afirmar(guias_validar([['published' => '23/12/2026'] + $valido]) !== [], 'data fora de AAAA-MM-DD reprova');
afirmar(guias_validar([['updated' => '2026-02-30'] + $valido]) !== [], 'data inexistente reprova');
afirmar(guias_validar([['title' => ''] + $valido]) !== [], 'título vazio reprova');
afirmar(guias_validar([['description' => ' '] + $valido]) !== [], 'descrição vazia reprova');

afirmar(guia_url('viagem-em-grupo') === '/guia-viagem-em-grupo.php', 'guia_url monta o endereço plano');

// Índice com a lista vazia: renderiza, mas fora do índice do Google e sem cartões.
$vazio = renderizar('guias.php', []);
afirmar(str_contains($vazio, '<h1'), 'índice vazio renderiza uma h1', substr($vazio, 0, 200));
afirmar(str_contains($vazio, '<meta name="robots" content="noindex,follow"'), 'índice vazio tem noindex,follow');
afirmar(!str_contains($vazio, 'class="guide-card"'), 'índice vazio não tem cartões');
afirmar(!str_contains($vazio, 'id="guide-cta-title"'), 'índice vazio não tem o CTA de cadastro do guia');
afirmar(!str_contains($vazio, 'Warning') && !str_contains($vazio, 'Notice') && !str_contains($vazio, 'Fatal'), 'índice vazio sem aviso nem erro do PHP');

// Índice com um guia: sem noindex, com cartão e link plano.
$cheio = renderizar('guias.php', [$valido]);
afirmar(!str_contains($cheio, 'name="robots"'), 'índice com guia não tem meta robots');
afirmar(str_contains($cheio, 'class="guide-card"') && str_contains($cheio, 'href="/guia-viagem-em-grupo.php"'), 'índice com guia mostra o cartão e o link plano');
afirmar(str_contains($cheio, '23 de dezembro de 2026'), 'índice mostra a data por extenso');
afirmar(
    str_contains($cheio, 'id="guide-cta-title"') && str_contains($cheio, 'data-track-value="final"'),
    'índice com guia tem o CTA de cadastro, medido como signup_click'
);

// Lista inválida (slug com barra) é tratada como vazia: nunca gera link para arquivo inexistente.
$invalido = renderizar('guias.php', [['slug' => 'viagem/x'] + $valido]);
afirmar(!str_contains($invalido, 'class="guide-card"') && str_contains($invalido, 'noindex,follow'), 'lista inválida vira índice vazio com noindex');

// As outras páginas não ganham meta robots.
afirmar(!str_contains(renderizar('precos.php'), 'name="robots"'), 'precos.php não tem meta robots');

echo "OK $total/$total\n";
