<?php

declare(strict_types=1);

/**
 * Lista única dos guias publicados (item BL-062, `docs/editorial/README.md`).
 *
 * Cada guia é uma página `site/public/guia-<slug>.php` e uma entrada aqui, na ordem em que aparecem no índice
 * (`guias.php`). Quem acrescenta é o passo de integração de `/novo-artigo`; `guias_validar()` (helpers.php)
 * confere os campos:
 *
 *   ['slug' => 'como-dividir-despesas-de-viagem-em-grupo', 'title' => '...', 'description' => '...',
 *    'published' => 'AAAA-MM-DD', 'updated' => 'AAAA-MM-DD']
 *
 * Vazia, o índice fica com `noindex` e fora do menu e do sitemap.
 *
 * @return list<array{slug: string, title: string, description: string, published: string, updated: string}>
 */
return [];
