<?php

declare(strict_types=1);

require __DIR__ . '/../src/helpers.php';
$config = require __DIR__ . '/../src/config.php';

// `$guias` pode vir definida de fora (o teste a injeta); no site vale a lista única de src/guias.php.
$guias = $guias ?? require __DIR__ . '/../src/guias.php';

// Lista inválida nunca vira link para arquivo inexistente: é tratada como vazia e o motivo vai para o log.
if (($erros = guias_validar($guias)) !== []) {
    error_log('Site: guias.php ignorado por lista inválida: ' . implode(' | ', $erros));
    $guias = [];
}

$pageTitle = 'Guias — ' . $config['brand_name'];
$pageDescription = 'Guias práticos para dividir despesas de viagem, de casa e de grupo, com exemplos conferidos e o passo a passo no '
    . $config['brand_name'] . '.';
$pagePath = '/guias.php';

// Sem guia publicado o índice não tem o que oferecer ao buscador: fica fora do índice até o primeiro entrar.
if ($guias === []) {
    $pageRobots = 'noindex,follow';
}

require __DIR__ . '/../src/templates/header.php';
require __DIR__ . '/../src/templates/nav.php';
?>
<main>
  <section class="section">
    <div class="container">
      <div class="section-head">
        <h1 class="section-title">Guias para dividir despesas <span class="accent">sem confusão</span></h1>
        <p class="section-lede">
          Exemplos com contas que você pode conferir, do jeito que o <?= e($config['brand_name']) ?> calcula.
        </p>
      </div>

      <?php if ($guias === []) : ?>
        <p class="guide-empty">
          Os primeiros guias estão em preparação. Enquanto isso, o <a href="/manual.php">manual de uso</a>
          explica como usar o <?= e($config['brand_name']) ?> passo a passo.
        </p>
      <?php else : ?>
        <ul class="guide-list">
          <?php foreach ($guias as $guia) : ?>
            <li>
              <a class="guide-card" href="<?= e(guia_url($guia['slug'])) ?>">
                <h2><?= e($guia['title']) ?></h2>
                <p><?= e($guia['description']) ?></p>
                <time datetime="<?= e($guia['published']) ?>"><?= e(data_por_extenso($guia['published'])) ?></time>
              </a>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </div>
  </section>

  <?php if ($guias !== []) { include __DIR__ . '/../src/templates/guia-cta.php'; } ?>
</main>
<?php require __DIR__ . '/../src/templates/footer.php'; ?>
