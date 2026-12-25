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
return [
    [
        'slug' => 'como-dividir-despesas-de-viagem-em-grupo',
        'title' => 'Como dividir despesas de viagem em grupo',
        'description' => 'Hospedagem para todos, passeio só para parte do grupo e acerto final: veja a conta completa de uma viagem e quem paga quem.',
        'published' => '2026-12-23',
        'updated' => '2026-12-23',
    ],
    [
        'slug' => 'como-dividir-aluguel-e-contas-da-casa-em-republica',
        'title' => 'Como dividir aluguel e contas da casa em uma república',
        'description' => 'Aluguel, internet, mercado e uma compra parcelada: veja o fechamento de um mês de república, com a parte de cada morador e quem paga quem.',
        'published' => '2026-12-24',
        'updated' => '2026-12-24',
    ],
    [
        'slug' => 'como-calcular-quem-deve-a-quem-quando-varias-pessoas-pagam',
        'title' => 'Como calcular quem deve a quem quando várias pessoas pagam',
        'description' => 'Quem pagou, quanto cada um deve e o saldo de cada pessoa, numa conta passo a passo: churrasco com quem pagou mais de uma vez e quem não pagou nada.',
        'published' => '2026-12-24',
        'updated' => '2026-12-24',
    ],
    [
        'slug' => 'como-acertar-despesas-em-grupo-pelo-pix',
        'title' => 'Como acertar despesas em grupo pelo Pix',
        'description' => 'Da lista de quem paga a quem ao Pix de cada linha: QR Code, Pix Copia e Cola e comprovante, passo a passo, com um exemplo de fim de semana.',
        'published' => '2026-12-24',
        'updated' => '2026-12-24',
    ],
];
