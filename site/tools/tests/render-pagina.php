<?php

declare(strict_types=1);

/**
 * Renderiza uma página de site/public em processo próprio e imprime o HTML (usado por guias-test.php).
 * Uso: php render-pagina.php <pagina.php> [lista-de-guias-em-JSON-codificado-em-base64]
 * (base64 porque no Windows o escapeshellarg remove as aspas duplas de um JSON passado direto)
 * A lista, quando dada, vira `$guias` antes do `require`, como faz o teste; sem ela vale `site/src/guias.php`.
 */

$publico = realpath(__DIR__ . '/../../public');
$pagina = (string) ($argv[1] ?? '');

if ($publico === false || !is_file($publico . '/' . $pagina)) {
    fwrite(STDERR, "página inexistente: $pagina\n");
    exit(66);
}

if (isset($argv[2])) {
    $guias = json_decode((string) base64_decode($argv[2], true), true, 512, JSON_THROW_ON_ERROR);
}

chdir($publico);
$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/' . $pagina;
$_SERVER['PHP_SELF'] = '/' . $pagina;
$_SERVER['SCRIPT_NAME'] = '/' . $pagina;

ob_start();
require $publico . '/' . $pagina;
echo ob_get_clean();
