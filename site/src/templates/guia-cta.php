<?php

declare(strict_types=1);

/**
 * Chamada para o cadastro no fim do índice e das páginas de guia.
 * Espera `$config` (para `app_signup_url`). O link usa o evento `signup_click` com a posição `final`, que é a
 * que a medição (`consent.js`, MEASURED) já conhece; separar a origem "guia" é assunto do item 066.
 *
 * @var array<string, mixed> $config
 */
?>
<section class="guide-cta" aria-labelledby="guide-cta-title">
  <div class="container">
    <h2 id="guide-cta-title">Dividir as despesas do seu grupo no <?= e($config['brand_name']) ?></h2>
    <p>Reúna os gastos num só lugar, veja o que cada pessoa deve e faça o acerto pelo Pix, no aplicativo do seu banco.</p>
    <a class="btn btn-primary" href="<?= e($config['app_signup_url']) ?>" data-track="signup_click" data-track-value="final">
      Criar conta grátis <?= icon('arrow-right') ?>
    </a>
  </div>
</section>
