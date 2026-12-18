<?php

declare(strict_types=1);

/** @var array<string, mixed> $config — só o texto do documento; ver README.md deste diretório. */
?>

  <section>
    <h2>1. Quem somos</h2>
    <p>
      O <?= e($config['legal_name']) ?> ("nós", "o aplicativo") é um serviço para organizar
      grupos, despesas compartilhadas e cobranças entre participantes (incluindo geração de
      cobrança via Pix). Esta página descreve quais dados coletamos, para que os usamos e como
      você pode entrar em contato conosco sobre eles.
    </p>
  </section>

  <section>
    <h2>2. Quais dados coletamos</h2>
    <ul>
      <li><strong>Dados de conta:</strong> nome, e-mail e senha (ou identificador de login social, quando aplicável).</li>
      <li><strong>Dados de grupos e despesas:</strong> grupos que você cria ou participa, despesas lançadas, parcelas, categorias e participantes.</li>
      <li><strong>Gastos pessoais:</strong> lançamentos que você registra no Meus gastos fora de qualquer grupo (descrição, data, valor e categoria) e as categorias que você escolhe para as suas cotas nos grupos. Só você tem acesso a esses dados; os demais membros e os administradores dos grupos não os veem.</li>
      <li><strong>Dados de pagamento:</strong> informações necessárias para gerar cobranças via Pix e comprovantes de pagamento anexados por você.</li>
      <li><strong>Dados técnicos:</strong> registros de acesso e uso básicos, necessários para segurança e funcionamento do serviço.</li>
      <li>
        <strong>Dados de medição de uso (só com o seu consentimento):</strong> se você aceitar,
        usamos o Google Analytics para entender como o site e o aplicativo são usados — páginas
        e telas visitadas, origem da visita, tipo de dispositivo e navegador — e se algumas ações
        foram concluídas: finalizar o cadastro (e se foi por e-mail, pelo Google ou por convite),
        criar um grupo e registrar uma despesa. Cada ação é registrada apenas como algo que
        aconteceu, sem o seu conteúdo: não enviamos nomes, e-mails, valores, descrições nem
        identificadores de grupo ou de despesa. Essa medição usa cookies.
        <strong>Enquanto você não aceitar, nenhum cookie de medição é criado e nenhum dado é
        enviado ao Google.</strong> No aplicativo, os endereços das telas são enviados sem
        identificadores: o endereço de uma despesa, por exemplo, é registrado como um padrão
        genérico, nunca com o número do seu grupo nem da sua despesa, e e-mails ou códigos de
        convite que venham no endereço nunca são enviados. Do que vem depois do endereço, o
        aplicativo envia apenas etiquetas de campanha (“utm_source”, “utm_medium”,
        “utm_campaign” e “utm_content”), que dizem de onde veio o link em que você clicou — por
        exemplo, de qual publicação ou comunidade — e não identificam você.
      </li>
    </ul>
  </section>

  <section>
    <h2>3. Como usamos seus dados</h2>
    <p>
      Usamos os dados coletados exclusivamente para operar o aplicativo: autenticar seu acesso,
      exibir e calcular despesas e saldos dos grupos dos quais você participa, gerar cobranças
      Pix e permitir que os participantes de um grupo acompanhem o que é devido entre si.
    </p>
  </section>

  <section>
    <h2>4. Compartilhamento de dados</h2>
    <p>
      Não vendemos nem compartilhamos seus dados pessoais com terceiros para fins de publicidade.
      Dados de um grupo (despesas, saldos, participantes) são visíveis apenas para os membros
      daquele grupo. Podemos compartilhar informações estritamente necessárias com provedores que
      viabilizam funcionalidades do serviço (por exemplo, geração de cobrança Pix), sempre limitado
      ao necessário para a funcionalidade.
    </p>
    <p>
      O seu Pix e o seu WhatsApp são visíveis aos membros dos grupos em que você está. No seu
      perfil, você pode desligar essa exibição; o e-mail e a foto não fazem parte dessa opção.
      Mesmo com a opção desligada, quem divide um grupo com você consegue gerar um código de
      pagamento Pix para você, e esse código contém a sua chave.
    </p>
    <p>
      Se — e somente se — você aceitar a medição de uso, os dados descritos no item 2 são tratados
      pelo <strong>Google</strong> (Google Analytics), que atua como operador desses dados e pode
      processá-los fora do Brasil. Nenhum dado de conta, grupo, despesa ou pagamento é enviado ao
      Google: apenas o registro de que uma ação aconteceu, sem o seu conteúdo.
    </p>
  </section>

  <section>
    <h2>5. Retenção e exclusão</h2>
    <p>
      Mantemos seus dados enquanto sua conta existir. Você tem duas escolhas, no fim do seu
      <strong>Perfil</strong> no aplicativo, e a página
      <a href="/excluir-conta.php">Desativar ou excluir a sua conta</a> explica como fazer cada uma.
    </p>
    <p>
      <strong>Desativar</strong> é uma pausa: você não consegue entrar e não recebe e-mail nem
      WhatsApp, mas nada é apagado e você continua nos grupos. A conta volta ao normal quando você
      pede para reativá-la. Não há prazo para a desativação acabar sozinha em exclusão.
    </p>
    <p>
      <strong>Excluir</strong> é imediato e não pode ser desfeito. Ao excluir, apagamos o seu nome,
      e-mail, chave Pix, número de WhatsApp, foto e a vinculação com o login do Google; os avisos
      do aplicativo que eram seus; os convites pendentes e o cadastro ainda não concluído feitos
      com o seu e-mail; e tudo o que você lançou em <strong>Meus gastos</strong> (lançamentos
      privados e classificações). Você sai dos grupos de que participava.
    </p>
    <p>
      <strong>O que fica para as outras pessoas.</strong> Os grupos continuam existindo para quem
      ficou, e eles precisam do histórico para as contas fecharem. Por isso permanecem as despesas,
      parcelas, acertos e os fechamentos de ciclo de que você participou, o adiantamento de parcela
      que você enviou e os comprovantes e observações que você anexou. Neles, o seu nome é
      substituído por &ldquo;Conta excluída #número&rdquo;, e o número não leva de volta a você.
      Comprovantes de pagamento substituídos ou retirados de um acerto não são apagados: ficam em
      um histórico visível ao credor, ao devedor e a quem os enviou, enquanto o grupo existir.
    </p>
    <p>
      <strong>Uma limitação importante.</strong> Quem participava do grupo conhece o contexto de
      uma despesa (a descrição, o valor, a data) e ainda pode deduzir quem era a conta excluída.
      Por isso, dentro do grupo, a exclusão se aproxima mais de uma pseudonimização do que de uma
      eliminação total: tiramos o dado pessoal direto, mas não conseguimos apagar o que os outros
      já sabem.
    </p>
    <p>
      <strong>Registros técnicos e cópias de segurança.</strong> O servidor guarda registros
      técnicos de funcionamento, usados para diagnosticar falhas. Eles não têm prazo de expiração
      automático, e uma linha antiga pode conter o e-mail usado numa tentativa de entrada que
      falhou; esses registros não são editados um a um quando uma conta é excluída. Hoje não
      mantemos cópias de segurança periódicas do banco de dados. Se isso mudar, esta política será
      atualizada com o prazo em que uma cópia pode reter dados, e uma restauração nunca devolve a
      conta que você excluiu.
    </p>
  </section>

  <section>
    <h2>6. Seus direitos</h2>
    <p>
      Você pode solicitar acesso, correção ou exclusão dos seus dados pessoais a qualquer momento.
      A exclusão você faz sozinho no aplicativo, como descrito no item 5. Se não conseguir entrar,
      peça pelo e-mail informado abaixo, escrevendo <strong>a partir do e-mail cadastrado na
      conta</strong>. Para proteger a sua conta, podemos pedir uma confirmação a mais antes de
      apagar qualquer coisa, e não agimos em nome de quem não conseguiu se identificar.
    </p>
    <p>
      A medição de uso descrita no item 2 depende do seu consentimento, e esse consentimento é
      <strong>revogável a qualquer momento</strong>, sem prejuízo de nada: continuar usando o
      serviço não exige aceitá-la. Para rever ou mudar a sua escolha, use
      <strong>"Preferências de cookies"</strong>, no rodapé deste site, ou a seção
      <strong>Privacidade</strong> do seu perfil, dentro do aplicativo. Ao recusar, a medição
      deixa de acontecer a partir daquele momento.
    </p>
  </section>

  <section>
    <h2>7. Alterações a esta política</h2>
    <p>
      Podemos atualizar esta política periodicamente. A data da última atualização é sempre
      indicada no topo desta página.
    </p>
  </section>

  <section>
    <h2>8. Contato</h2>
    <p>
      Dúvidas sobre esta Política de Privacidade podem ser enviadas para
      <a href="mailto:<?= e($config['contact_email']) ?>"><?= e($config['contact_email']) ?></a>.
    </p>
  </section>

