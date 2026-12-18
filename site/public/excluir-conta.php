<?php

declare(strict_types=1);

require __DIR__ . '/../src/helpers.php';
$config = require __DIR__ . '/../src/config.php';

$pageTitle = 'Desativar ou excluir a sua conta — ' . $config['brand_name'];
$pageDescription = 'Como desativar ou excluir a sua conta do ' . $config['brand_name']
    . ', o que acontece com os seus dados e como pedir pela equipe.';
$pagePath = '/excluir-conta.php';

$mailto = 'mailto:' . $config['contact_email'];

require __DIR__ . '/../src/templates/header.php';
require __DIR__ . '/../src/templates/nav.php';
?>
<main class="page">
  <header class="doc-header">
    <h1>Desativar ou excluir a sua conta</h1>
    <p class="page-lede">
      Você decide o que acontece com a sua conta. Há duas ações, e elas são bem diferentes:
      uma pausa, que dá para desfazer, e uma exclusão, que não dá.
    </p>
  </header>

  <section>
    <h2>Desativar a conta (reversível)</h2>
    <p>
      Pausa a sua conta: você não consegue entrar e não recebe e-mail nem WhatsApp. Você continua
      nos grupos, com os seus dados como estão.
    </p>
    <p>
      Para voltar, use <strong>Esqueci minha senha</strong> na tela de entrada ou entre com o Google.
      A conta volta ao normal na hora.
    </p>
    <p>
      Se você recebe parcelas de outras pessoas, elas não serão confirmadas por ninguém enquanto a
      sua conta estiver desativada, e as suas despesas fixas continuam cobrando. O aplicativo avisa
      isso antes de você confirmar.
    </p>
  </section>

  <section>
    <h2>Excluir a conta definitivamente</h2>
    <p>
      A exclusão é imediata e <strong>não pode ser desfeita</strong>. Seus dados pessoais (nome,
      e-mail, Pix, WhatsApp e foto) são apagados, e o que você lançou em
      <strong>Meus gastos</strong> (lançamentos privados e classificações) também é apagado de vez.
    </p>
    <p>
      As despesas, parcelas e acertos em que você participou continuam nos grupos, porque os outros
      participantes precisam deles para as contas fecharem, e você passa a aparecer como
      &ldquo;Conta excluída #número&rdquo;. O adiantamento de parcela que você enviou também continua
      com os outros envolvidos. Quem conhece o contexto de uma despesa ainda pode deduzir que era você.
    </p>
    <p>
      Antes de excluir, o aplicativo mostra o que impediria a exclusão: por exemplo, uma despesa fixa
      ativa sua ou parcelas a receber em aberto num grupo. Resolva essas pendências e tente de novo.
    </p>
  </section>

  <section>
    <h2>Como fazer pelo aplicativo</h2>
    <ol>
      <li>Entre no aplicativo e abra o <strong>Perfil</strong>.</li>
      <li>Role até o fim da página, depois de &ldquo;Privacidade&rdquo;.</li>
      <li>
        Escolha <strong>Desativar minha conta</strong> ou <strong>Excluir minha conta</strong>.
      </li>
      <li>
        Confirme com a sua senha. Se a sua conta foi criada pelo Google e não tem senha, o aplicativo
        pede o e-mail da conta.
      </li>
    </ol>
  </section>

  <section>
    <h2>Não consegue entrar? Peça pela equipe</h2>
    <p>
      Se você não consegue usar o aplicativo, escreva para
      <a href="<?= e($mailto) ?>"><?= e($config['contact_email']) ?></a> pedindo a desativação ou a
      exclusão. Para proteger a sua conta, a pessoa que pede precisa provar quem é:
    </p>
    <ul>
      <li>Escreva <strong>a partir do e-mail cadastrado na conta</strong>.</li>
      <li>Diga se quer <strong>desativar</strong> ou <strong>excluir definitivamente</strong>.</li>
      <li>
        Podemos responder pedindo uma confirmação a mais antes de apagar qualquer coisa, e não
        fazemos nada em nome de quem não conseguiu se identificar.
      </li>
    </ul>
    <p>
      <strong>Nunca envie a sua senha</strong> por e-mail. Ninguém da equipe vai pedir isso.
    </p>
  </section>

  <section>
    <h2>Mais sobre os seus dados</h2>
    <p>
      O que coletamos, por quê e por quanto tempo está na
      <a href="/privacidade.php">Política de Privacidade</a>. Outras dúvidas: <a href="/contato.php">Contato</a>.
    </p>
  </section>

  <a class="back-link" href="/">&larr; Voltar para a página inicial</a>
</main>
<?php require __DIR__ . '/../src/templates/footer.php'; ?>
