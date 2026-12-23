<?php

declare(strict_types=1);

/**
 * Espera, definidas pela página que faz o include:
 * @var array<string, mixed> $config
 * @var string $pageTitle
 * @var string|null $pageDescription
 * @var string|null $bodyClass
 * @var string|null $pagePath  Caminho absoluto da página (ex.: '/precos.php').
 * @var array{file: string, width: int, height: int, alt: string}|null $socialImage  Imagem de compartilhamento
 *   própria da página: arquivo em assets/, dimensões reais e descrição. Sem ela vale a captura do app (1349x592).
 * @var string|null $pageRobots  Valor do `<meta name="robots">` (ex.: 'noindex,follow'); sem a variável, a página não emite o meta.
 * @var array<string, mixed>|null $structuredData  Dados estruturados (schema.org) da página, como array: saem em
 *   JSON-LD por `json_ld()`. Só a home os declara (TASK-961); sem a variável, a página não emite o bloco.
 */

$description = $pageDescription ?? $config['description'];

/*
 * A URL canônica vem de $pagePath declarado pela página, não de
 * $_SERVER['REQUEST_URI'] — derivar do request traria query string para dentro
 * da canonical, que é justamente o que ela existe para evitar.
 */
$canonical = $config['site_url'] . ($pagePath ?? '/');

// Imagem de compartilhamento. O padrão, que vale para toda página que não declara a sua, é a captura do app
// (1349x592). A home declara uma própria de 1200x630 em $socialImage (TASK-960): quem troca o arquivo troca
// também as dimensões e a descrição, porque as três saem daqui juntas.
$ogImage = $config['site_url'] . '/' . asset($socialImage['file'] ?? 'app-home.png');
$ogImageWidth = $socialImage['width'] ?? 1349;
$ogImageHeight = $socialImage['height'] ?? 592;
$ogImageAlt = $socialImage['alt'] ?? 'Tela inicial do ' . $config['brand_name'] . ' com o resumo de despesas do grupo.';
?>
<!doctype html>
<html lang="pt-BR">
<head>
  <meta charset="UTF-8" />
  <?php
  /*
   * Consent Mode v2 — estado padrão NEGADO, declarado antes de qualquer outra
   * coisa que possa medir. O `gtag.js` não é carregado aqui: quem carrega é o
   * `consent.js`, e só depois de um "aceitar" explícito. Até lá não há nenhuma
   * requisição ao Google, nem cookie.
   *
   * Antes desta feature este bloco carregava o gtag incondicionalmente, o que
   * era o item 048 do backlog (LGPD).
   *
   * O ID sai por `json_encode` e não por `e()`: aqui o contexto é JavaScript,
   * não HTML, e são regras de escape diferentes. E só sai no host de produção
   * (`analytics_id()`, em `helpers.php`): fora dele vai `null` e o `consent.js`
   * não carrega nada, para o tráfego de desenvolvimento não contar na propriedade real.
   */
  ?>
  <script>
    window.dataLayer = window.dataLayer || [];
    function gtag(){dataLayer.push(arguments);}
    gtag('consent', 'default', {
      ad_storage: 'denied',
      ad_user_data: 'denied',
      ad_personalization: 'denied',
      analytics_storage: 'denied'
    });
    window.SCD_GA_ID = <?= json_encode(analytics_id($config, $_SERVER['HTTP_HOST'] ?? null)) ?>;
  </script>
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title><?= e($pageTitle) ?></title>
  <meta name="description" content="<?= e($description) ?>" />
<?php if (isset($pageRobots)) : ?>
  <meta name="robots" content="<?= e($pageRobots) ?>" />
<?php endif; ?>

  <link rel="canonical" href="<?= e($canonical) ?>" />

  <meta property="og:type" content="website" />
  <meta property="og:title" content="<?= e($pageTitle) ?>" />
  <meta property="og:description" content="<?= e($description) ?>" />
  <meta property="og:site_name" content="<?= e($config['brand_name']) ?>" />
  <meta property="og:url" content="<?= e($canonical) ?>" />
  <meta property="og:locale" content="pt_BR" />
  <meta property="og:image" content="<?= e($ogImage) ?>" />
  <meta property="og:image:width" content="<?= e((string) $ogImageWidth) ?>" />
  <meta property="og:image:height" content="<?= e((string) $ogImageHeight) ?>" />
  <meta property="og:image:alt" content="<?= e($ogImageAlt) ?>" />

  <meta name="twitter:card" content="summary_large_image" />
  <meta name="twitter:title" content="<?= e($pageTitle) ?>" />
  <meta name="twitter:description" content="<?= e($description) ?>" />
  <meta name="twitter:image" content="<?= e($ogImage) ?>" />
<?php if (isset($socialImage)) : ?>
  <meta name="twitter:image:alt" content="<?= e($ogImageAlt) ?>" />
<?php endif; ?>
<?php if (isset($structuredData)) : ?>

  <?= json_ld($structuredData) ?>
<?php endif; ?>

  <link rel="icon" href="/favicon.ico" sizes="any" />
  <link rel="icon" type="image/png" href="<?= e(asset('favicon.png')) ?>" />
  <link rel="stylesheet" href="<?= e(asset('style.css')) ?>" />
  <script src="<?= e(asset('nav.js')) ?>" defer></script>
  <script src="<?= e(asset('consent.js')) ?>" defer></script>
</head>
<body class="<?= e($bodyClass ?? '') ?>">
