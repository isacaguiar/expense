<?php

declare(strict_types=1);

/**
 * Teste da consistência guias x sitemap x menu de `site/tools/check-editorial.php`. Monta uma cópia da árvore em
 * uma pasta temporária (nada do repositório é alterado). Sai com 1 na primeira falha.
 * Uso: php site/tools/tests/check-editorial-test.php
 */

$repo = dirname(__DIR__, 3);
$total = 0;

function afirmar(bool $ok, string $nome, string $detalhe = ''): void
{
    global $total;
    $total++;

    if (!$ok) {
        fwrite(STDERR, "FALHA $nome" . ($detalhe !== '' ? "\n$detalhe" : '') . "\n");
        exit(1);
    }
}

function copiar(string $de, string $para): void
{
    if (is_file($de)) {
        @mkdir(dirname($para), 0777, true);
        copy($de, $para);

        return;
    }

    foreach (scandir($de) ?: [] as $nome) {
        if ($nome !== '.' && $nome !== '..') {
            copiar("$de/$nome", "$para/$nome");
        }
    }
}

function apagar(string $caminho): void
{
    if (is_dir($caminho)) {
        foreach (scandir($caminho) ?: [] as $nome) {
            if ($nome !== '.' && $nome !== '..') {
                apagar("$caminho/$nome");
            }
        }

        rmdir($caminho);
    } elseif (is_file($caminho)) {
        unlink($caminho);
    }
}

function rodar(string $raiz): array
{
    $saida = [];
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/../check-editorial.php') . ' --root ' . escapeshellarg($raiz) . ' 2>&1', $saida, $codigo);

    return [$codigo, implode("\n", $saida)];
}

$tmp = sys_get_temp_dir() . '/check-editorial-test-' . bin2hex(random_bytes(4));

try {
    foreach (['.claude', 'docs/editorial', 'site/src', 'site/public/sitemap.xml'] as $parte) {
        copiar("$repo/$parte", "$tmp/$parte");
    }

    // Parte de uma lista vazia e do menu/sitemap sem guias: o repositório real já tem um guia publicado.
    file_put_contents("$tmp/site/src/guias.php", "<?php\nreturn [];\n");
    file_put_contents("$tmp/site/src/config.php", str_replace("        ['label' => 'Guias', 'href' => '/guias.php'],\n", '', (string) file_get_contents("$tmp/site/src/config.php")));
    $semGuias = preg_replace('#  <url>\s*<loc>[^<]*/guias?[^<]*\.php</loc>.*?</url>\n#s', '', (string) file_get_contents("$tmp/site/public/sitemap.xml"));
    file_put_contents("$tmp/site/public/sitemap.xml", $semGuias);

    [$codigo, $saida] = rodar($tmp);
    afirmar($codigo === 0, 'sem guia: tudo OK', $saida);

    // Um guia na lista, sem página, sem sitemap e sem "Guias" no menu: reprova em cada ponto.
    file_put_contents("$tmp/site/src/guias.php", "<?php\nreturn [['slug' => 'viagem', 'title' => 'T', 'description' => 'D', 'published' => '2026-12-23', 'updated' => '2026-12-23']];\n");
    [$codigo, $saida] = rodar($tmp);
    afirmar($codigo === 1, 'guia fora do sitemap reprova', $saida);
    afirmar(str_contains($saida, 'guia viagem está no sitemap.xml'), 'a falha cita o guia e o sitemap', $saida);
    afirmar(str_contains($saida, 'tem a página'), 'a falha cita a página ausente', $saida);
    afirmar(str_contains($saida, 'guias.php está no sitemap.xml'), 'a falha cita o índice fora do sitemap', $saida);
    afirmar(str_contains($saida, '"Guias" está no menu'), 'a falha cita o menu sem Guias', $saida);

    // Corrigido: página, sitemap (guia e índice) e menu.
    $base = (require "$tmp/site/src/config.php")['site_url'];
    file_put_contents("$tmp/site/public/guia-viagem.php", "<?php\n");
    $sitemap = (string) file_get_contents("$tmp/site/public/sitemap.xml");
    $novo = "  <url><loc>$base/guias.php</loc></url>\n  <url><loc>$base/guia-viagem.php</loc></url>\n</urlset>";
    file_put_contents("$tmp/site/public/sitemap.xml", str_replace('</urlset>', $novo, $sitemap));
    $config = (string) file_get_contents("$tmp/site/src/config.php");
    file_put_contents("$tmp/site/src/config.php", str_replace("'nav' => [", "'nav' => [\n        ['label' => 'Guias', 'href' => '/guias.php'],", $config));
    [$codigo, $saida] = rodar($tmp);
    afirmar($codigo === 0, 'guia com página, sitemap e menu: tudo OK', $saida);

    // Segundo guia esquecido no sitemap: reprova (o achado I6 era exatamente este).
    file_put_contents("$tmp/site/src/guias.php", "<?php\nreturn [\n['slug' => 'viagem', 'title' => 'T', 'description' => 'D', 'published' => '2026-12-23', 'updated' => '2026-12-23'],\n['slug' => 'republica', 'title' => 'T2', 'description' => 'D2', 'published' => '2026-12-24', 'updated' => '2026-12-24'],\n];\n");
    file_put_contents("$tmp/site/public/guia-republica.php", "<?php\n");
    [$codigo, $saida] = rodar($tmp);
    afirmar($codigo === 1 && str_contains($saida, 'guia republica está no sitemap.xml'), 'segundo guia fora do sitemap reprova', $saida);
} finally {
    apagar($tmp);
}

echo "OK $total/$total\n";
