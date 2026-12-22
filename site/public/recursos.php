<?php

declare(strict_types=1);

require __DIR__ . '/../src/helpers.php';
$config = require __DIR__ . '/../src/config.php';

$pageTitle = 'Recursos — ' . $config['brand_name'];
$pageDescription = 'Grupos, despesas fixas e parceladas, divisão entre os participantes, '
    . 'fechamento de ciclo, adiantamento de parcela, acerto de contas, cobrança via Pix e controle dos seus gastos.';
$pagePath = '/recursos.php';

/*
 * Regra de redação desta página: nada aqui pode ser aspiracional. Cada item
 * corresponde a um fluxo descrito em docs/sdd/01-specify.md §3. Se uma
 * funcionalidade sair do produto, ela sai daqui junto.
 */
$blocks = [
    [
        'id' => 'grupos',
        'title' => 'Grupos e pessoas',
        'items' => [
            ['icon' => 'users', 'title' => 'Grupos para cada contexto', 'text' => 'Uma república, a família, a viagem com os amigos. Cada grupo tem os seus participantes e as suas despesas, sem se misturar.'],
            ['icon' => 'user-plus', 'title' => 'Convite por e-mail', 'text' => 'Convide alguém pelo e-mail. A pessoa só entra no grupo depois de aceitar o convite, e quem ainda não tem conta recebe um link para definir a própria senha.'],
            ['icon' => 'settings', 'title' => 'Dia de fechamento por grupo', 'text' => 'Cada grupo define em que dia do mês o ciclo fecha, para bater com o calendário real das contas.'],
            ['icon' => 'users', 'title' => 'Sair ou remover alguém', 'text' => 'Você pode sair de um grupo, e quem criou o grupo pode remover um membro. As despesas já lançadas continuam no histórico. Não dá para sair enquanto você for o credor de uma parcela em aberto ou participar de uma despesa fixa ativa. Quem é removido por outra pessoa recebe um aviso.'],
        ],
    ],
    [
        // Pagador e participante são papéis diferentes: o Pagador do formulário (o credor nas listas)
        // adiantou o valor; "Quem participa desta despesa?" define a divisão. Quem pagou pode ficar de fora dela.
        'id' => 'divisao',
        'title' => 'Quem pagou e quem divide',
        'items' => [
            ['icon' => 'shopping-cart', 'title' => 'Registre quem pagou', 'text' => 'Ao lançar a despesa, escolha em Pagador quem adiantou o valor. Essa pessoa passa a ser o credor: é a ela que os outros devem.'],
            ['icon' => 'users', 'title' => 'Escolha quem divide cada despesa', 'text' => 'Marque quem participa da despesa. O valor é dividido igualmente entre essas pessoas, e não entre o grupo inteiro. Quem pagou pode ou não estar na divisão.'],
            ['icon' => 'calculator', 'title' => 'A parte de cada participante', 'text' => 'A cota de cada um é o valor da despesa, ou de cada parcela, dividido pelo número de participantes, sem peso por pessoa. É a cota que entra no saldo do grupo e, para quem participa, em Meus gastos.'],
            ['icon' => 'layers', 'title' => 'Fixa, parcelada ou à vista', 'text' => 'Aluguel todo mês, a geladeira em 10x, o mercado de sábado. Os três tipos convivem no mesmo grupo.'],
            ['icon' => 'file-plus', 'title' => 'Parcelas com cronograma', 'text' => 'A despesa parcelada já nasce com todas as parcelas posicionadas nos meses certos.'],
        ],
    ],
    [
        'id' => 'saldos-e-acerto',
        'title' => 'Conferir os saldos e acertar',
        'items' => [
            ['icon' => 'pie-chart', 'title' => 'Saldo por pessoa', 'text' => 'Quem deve, quanto e para quem. O cálculo é refeito a cada mudança, sem planilha paralela.'],
            ['icon' => 'dollar', 'title' => 'Acerto pelo banco, via Pix', 'text' => 'O sistema gera o QR Code e o copia-e-cola com o valor certo, e você paga no aplicativo do banco. O pagamento acontece direto entre as pessoas, pelos bancos delas. Para receber, cadastre a sua chave (CPF, CNPJ, celular, e-mail ou chave aleatória), com máscara e aviso quando ela é inválida.'],
            ['icon' => 'credit-card', 'title' => 'Comprovante com histórico', 'text' => 'Quem paga anexa o comprovante, e ele fica guardado junto da despesa e abre num modal, sem sair da tela. Se for substituído ou retirado, vai para um histórico e não se perde. O credor pode recusar o comprovante enviado por quem paga por outra pessoa, informando o motivo.'],
            ['icon' => 'check-circle', 'title' => 'Fechamento de ciclo', 'text' => 'No fim da competência o ciclo fecha e vira histórico. O que ficou em aberto continua visível até ser acertado. O aviso de ciclo fechado diz quem ainda falta acertar e a quem, e as despesas em aberto aparecem primeiro nas listas.'],
            ['icon' => 'calculator', 'title' => 'Adiantar uma parcela', 'text' => 'Quem deve pode pagar a sua parte de uma parcela que o credor já registrou como paga, antes de o ciclo fechar. O credor aceita ou recusa, e a parte aceita desconta do acerto.'],
            ['icon' => 'bar-chart', 'title' => 'Histórico e relatórios', 'text' => 'Ciclos anteriores ficam consultáveis mês a mês, com o que foi gasto e como ficou o acerto.'],
        ],
    ],
    [
        // O espaço antes do número em "R$ 300" é não separável (U+00A0), para o símbolo não ficar sozinho no fim da linha.
        'id' => 'meus-gastos',
        'title' => 'Seus gastos, só seus',
        'intro' => 'No exemplo da página inicial, Ana paga R$' . "\u{00A0}" . '300 no supermercado e divide com Bruno e Carla: no grupo ela tem R$' . "\u{00A0}" . '200 a receber, e em Meus gastos aparecem os R$' . "\u{00A0}" . '100 da cota dela.',
        'link' => ['href' => '/#exemplo', 'label' => 'Ver o exemplo', 'example_click' => 'recursos'],
        'items' => [
            ['icon' => 'pie-chart', 'title' => 'Total e categorias', 'text' => 'Veja o total do mês e quanto foi para Alimentação, Moradia, Transporte, Saúde, Lazer e Outros.'],
            ['icon' => 'layers', 'title' => 'Gastos só seus', 'text' => 'Lance o que você pagou sozinho: à vista, parcelado ou fixo, como o aluguel que se repete todo mês.'],
            ['icon' => 'users', 'title' => 'As suas cotas entram sozinhas', 'text' => 'Se você participa de despesas de grupos, a sua cota aparece aqui sem digitar de novo. Ela depende de você participar da divisão: quem só adiantou o valor e ficou de fora não ganha um gasto, e o acerto do grupo não reduz o que você gastou. Quem lança a despesa do grupo pode sugerir a categoria; você vê a sugestão aqui e troca só a sua.'],
        ],
    ],
    [
        'id' => 'contato-e-avisos',
        'title' => 'Pagar por outra pessoa, contato e avisos',
        'items' => [
            ['icon' => 'users', 'title' => 'Quem paga por você', 'text' => 'Indique quem pode pagar por você, ou declare-se responsável por outra pessoa. As pessoas envolvidas são avisadas, e o devedor pode remover o vínculo em Quem paga por mim. O comprovante de quem paga por outra pessoa fica aguardando o aceite do credor.'],
            ['icon' => 'shield', 'title' => 'Contato sob o seu controle', 'text' => 'Você escolhe se o seu Pix e o seu WhatsApp aparecem para os membros dos seus grupos. Com a opção desligada, quem divide um grupo com você ainda consegue gerar um código de pagamento para você, e esse código contém a sua chave.'],
            ['icon' => 'bell', 'title' => 'Avisos de pagamento', 'text' => 'Notificação no app quando alguém lança despesa, paga ou confirma um acerto. Por WhatsApp, para quem optar por receber.'],
        ],
    ],
];

require __DIR__ . '/../src/templates/header.php';
require __DIR__ . '/../src/templates/nav.php';
?>
<main>
  <section class="section">
    <div class="container">
      <div class="section-head">
        <h1 class="section-title">O que o <span class="accent"><?= e($config['brand_name']) ?></span> faz</h1>
        <p class="section-lede">
          Do primeiro convite ao último Pix: tudo que o grupo precisa para saber quem deve
          quanto, sem ninguém virar o cobrador oficial. Os blocos abaixo seguem a ordem do uso:
          quem pagou, quem divide, os saldos e o acerto.
        </p>
      </div>

      <?php foreach ($blocks as $block) : ?>
        <section class="resource-block" id="<?= e($block['id']) ?>" aria-labelledby="<?= e($block['id']) ?>-titulo">
          <h2 class="resource-block-title" id="<?= e($block['id']) ?>-titulo"><?= e($block['title']) ?></h2>
          <?php if (isset($block['intro'])) : ?>
            <p class="resource-block-intro">
              <?= e($block['intro']) ?>
              <?php if (isset($block['link'])) : ?>
                <a href="<?= e($block['link']['href']) ?>"<?php if (isset($block['link']['example_click'])) : ?> data-track="example_click" data-track-value="<?= e($block['link']['example_click']) ?>"<?php endif; ?>><?= e($block['link']['label']) ?></a>
              <?php endif; ?>
            </p>
          <?php endif; ?>
          <div class="feature-grid">
            <?php foreach ($block['items'] as $item) : ?>
              <div class="feature-card">
                <span class="icon-box"><?= icon($item['icon']) ?></span>
                <h3><?= e($item['title']) ?></h3>
                <p><?= e($item['text']) ?></p>
              </div>
            <?php endforeach; ?>
          </div>
        </section>
      <?php endforeach; ?>
    </div>
  </section>

  <section class="cta-banner">
    <div class="container cta-banner-inner">
      <div class="cta-banner-heading">
        <?php $logoVariant = 'dark'; include __DIR__ . '/../src/templates/logo.php'; ?>
        <div>
          <h2>Tudo isso no plano Gratuito</h2>
          <p>Até <?= (int) $config['free_groups_limit'] ?> grupos criados por você, sem cobrança.</p>
        </div>
      </div>
      <div class="cta-banner-actions">
        <a class="btn btn-primary" href="<?= e($config['app_signup_url']) ?>" data-track="signup_click" data-track-value="recursos">
          Criar conta grátis <?= icon('arrow-right') ?>
        </a>
        <a class="btn btn-on-dark" href="/precos.php">Ver os planos</a>
      </div>
    </div>
  </section>
</main>
<?php require __DIR__ . '/../src/templates/footer.php'; ?>
