<?php

declare(strict_types=1);

require __DIR__ . '/../src/helpers.php';
$config = require __DIR__ . '/../src/config.php';

$pageTitle = 'Dividir despesas e controlar gastos | ' . $config['brand_name'];
// Título e descrição de busca e de compartilhamento (TASK-959). A descrição resume divisão, acerto e a ligação com
// o Meus gastos, e cada afirmação existe no texto visível da página (pilares e perguntas): se uma delas deixar de
// valer, mudar aqui junto. Fica abaixo de 160 caracteres (e perto de 900 px em Arial de 14 px) para não ser cortada
// nos resultados de busca.
$pageDescription = 'Divida despesas entre quem participa, veja o saldo e acerte via Pix pelo banco. '
    . 'Sua parte entra sozinha no Meus gastos, que funciona sem grupo.';
$pagePath = '/';
$bodyClass = 'home-page';

// Imagem de compartilhamento da home (TASK-960): 1200x630, gerada de site/tools/og-home.html. O texto da imagem e o
// alt dizem o mesmo (exemplo fictício, R$ 300 divididos entre três, R$ 100 por participante): mudou o exemplo de
// `#exemplo`, regenerar a imagem e reescrever o alt. Largura e altura são as do arquivo; o header.php as lê daqui.
$socialImage = [
    'file' => 'og-home.png',
    'width' => 1200,
    'height' => 630,
    'alt' => 'Exemplo fictício do ' . $config['brand_name'] . ': Ana pagou R$ 300 no supermercado e a compra foi dividida '
        . 'igualmente entre Ana, Bruno e Carla, R$ 100 por participante. A parte da Ana entra sozinha em Meus gastos. '
        . 'Divida as despesas. Controle seus gastos.',
];

// Dois pilares, lado a lado no desktop e empilhados no celular (TASK-954). O primeiro é o benefício
// principal; o segundo mantém o id `meus-gastos`, que a home sempre expôs. Cada afirmação tem lastro em
// docs/sdd/01-specify.md (§3.4 divisão, §3.8 Meus gastos) e nas features de Meus gastos arquivadas em
// docs/feature/concluidas/202612/. Nada aspiracional. Os destinos de `links` são ids de recursos.php e
// manual.php (TASK-951 e TASK-953): se um id sair de lá, o verificador da home acusa.
$pillars = [
    [
        'id' => 'grupos',
        'icon' => 'users',
        'title' => 'Divida as despesas em grupo',
        'lede' => 'Para a casa, a viagem, a turma: cada pessoa vê o que deve e o que tem a receber.',
        'items' => [
            ['title' => 'Registre quem pagou.', 'text' => 'Lance a despesa uma vez e informe quem adiantou o valor.'],
            ['title' => 'Escolha quem participa.', 'text' => 'O valor é dividido igualmente entre essas pessoas, e não entre o grupo inteiro.'],
            ['title' => 'Veja o saldo de cada um.', 'text' => 'Veja quem deve, quanto e para quem, sem fazer conta.'],
            ['title' => 'Acerte pelo banco.', 'text' => 'O Pix sai do aplicativo do seu banco, direto para a pessoa.'],
        ],
        'links' => [
            ['href' => '/recursos.php#divisao', 'label' => 'Recursos da divisão'],
            ['href' => '/manual.php#entender-divisao', 'label' => 'Como a divisão funciona'],
        ],
    ],
    [
        'id' => 'meus-gastos',
        'view' => 'personal_spending_view',
        'icon' => 'pie-chart',
        'title' => 'Controle os seus gastos',
        'lede' => 'Não tem grupo? O Meus gastos funciona sozinho e mostra quanto você gastou no mês e em quê.',
        'items' => [
            ['title' => 'Total, categorias e origem.', 'text' => 'Veja o total do mês e quanto foi para Alimentação, Moradia, Transporte, Saúde, Lazer e Outros, com filtros por origem (cada grupo ou os seus lançamentos) e por categoria.'],
            ['title' => 'Gastos só seus.', 'text' => 'Lance o que você pagou sozinho: à vista, parcelado ou fixo, como o aluguel que se repete todo mês.'],
            ['title' => 'As suas cotas entram sozinhas.', 'text' => 'Se você divide despesas em grupos, a sua parte aparece aqui sem digitar de novo.'],
            ['title' => 'Só você vê.', 'text' => 'Os seus lançamentos e categorias são privados e não mudam nenhum grupo.'],
        ],
        'links' => [
            ['href' => '/recursos.php#meus-gastos', 'label' => 'Recursos do Meus gastos'],
            ['href' => '/manual.php#acompanhar-gastos', 'label' => 'Como acompanhar os gastos'],
        ],
    ],
];

// Recursos que não são de um pilar só, sem repetir o que os pilares já dizem (divisão, saldo e acerto
// moram no pilar do grupo; total, categorias e gastos pessoais, no do Meus gastos). A faixa fica depois dos
// cenários, junto da privacidade e das perguntas (TASK-958). O limite de grupos grátis fica no hero, na
// pergunta sobre gratuidade e em Preços, sempre vindo do config.
$moreResources = [
    ['icon' => 'layers', 'title' => 'Fixas, parceladas e à vista', 'text' => 'Aluguel todo mês, geladeira em 10x, mercado de sábado: os três tipos valem nos grupos e nos seus gastos pessoais.'],
    ['icon' => 'bar-chart', 'title' => 'Histórico e relatórios', 'text' => 'Consulte os ciclos anteriores mês a mês, com o que foi gasto e como ficou o acerto.'],
    ['icon' => 'smartphone', 'title' => 'Pix com QR Code', 'text' => 'O sistema gera o QR Code e o Pix Copia e Cola com o valor certo. O pagamento acontece direto entre as pessoas, pelos bancos delas.'],
];

// "Comece do seu jeito" (TASK-955): dois percursos de três passos, ambos à vista desde a carga e sem
// script. O individual dispensa grupo (01-specify.md §3.8: o mês vazio oferece "Adicionar despesa" também
// a quem não tem grupos). Os três passos do grupo são os de antes, com a ligação à Meus gastos no passo 2.
$journeys = [
    [
        'id' => 'caminho-grupo',
        'title' => 'Dividir despesas em grupo',
        'steps' => [
            ['title' => 'Crie seu grupo', 'text' => 'Cadastre um grupo e convide as pessoas que vão compartilhar as despesas.'],
            ['title' => 'Adicione despesas', 'text' => 'Registre quem pagou e escolha quem participa da divisão de cada gasto. A sua parte aparece em Meus gastos, sem novo lançamento.'],
            ['title' => 'Acerte as contas', 'text' => 'Veja quem deve, quanto e para quem. Se quiser, faça a transferência via Pix pelo seu banco.'],
        ],
    ],
    [
        'id' => 'caminho-individual',
        'title' => 'Acompanhar os seus gastos, sem grupo',
        'steps' => [
            ['title' => 'Crie sua conta', 'text' => 'É grátis, não pede cartão e você não precisa criar nem entrar em um grupo.'],
            ['title' => 'Lance o que você pagou', 'text' => 'Em Meus gastos, adicione despesas à vista, parceladas ou fixas, como o aluguel que se repete todo mês.'],
            ['title' => 'Acompanhe o mês', 'text' => 'Veja o total do mês e quanto foi para cada categoria, e filtre por origem. Só você vê.'],
        ],
    ],
];

// Demonstração do produto (TASK-956): três telas reais do app (capturas da TASK-947), com dados 100%
// fictícios do mesmo mês. Os valores das legendas e dos textos alternativos foram conferidos nas imagens; se
// uma imagem for recapturada, revise os dois. `width` e `height` são os do arquivo (o verificador lê o PNG).
// A `app-home.png` também é a imagem social padrão (header.php): trocar as dimensões exige ajustar lá.
$screens = [
    [
        'id' => 'tela-grupo',
        'file' => 'app-home.png',
        'width' => 1349,
        'height' => 592,
        'wide' => true,
        'nav' => 'Despesas do grupo',
        'zoom' => 'Ver a tela do grupo ampliada',
        'alt' => 'Tela Despesas do grupo Casa, de 1 a 31 de dezembro: total de R$ 300,00, a despesa Supermercado paga pela Ana e, no painel de saldo, Ana com R$ 200,00 a receber e Bruno com R$ 100,00 a pagar.',
        'caption' => 'Despesas do grupo Casa em dezembro: o supermercado de R$ 300,00, pago pela Ana. Ana tem R$ 200,00 a receber e Bruno deve R$ 100,00; a Carla, que também deve R$ 100,00, fica abaixo do recorte.',
    ],
    [
        'id' => 'tela-por-dia',
        'file' => 'app-meus-gastos-por-dia.png',
        'width' => 1069,
        'height' => 930,
        'wide' => false,
        'nav' => 'Meus gastos por dia',
        'zoom' => 'Ver Meus gastos por dia ampliado',
        'alt' => 'Tela Meus gastos da Ana em dezembro de 2026, na visão Por dia: total do mês de R$ 270,00, barra por categoria e cinco gastos, entre eles o Supermercado do grupo Casa, de R$ 100,00.',
        'caption' => 'Meus gastos da Ana em dezembro, por dia: o total do mês (R$ 270,00) e cada lançamento, inclusive a parte dela no supermercado do grupo Casa (R$ 100,00), ao lado dos gastos só dela.',
    ],
    [
        'id' => 'tela-por-categoria',
        'file' => 'app-meus-gastos-por-categoria.png',
        'width' => 1069,
        'height' => 790,
        'wide' => false,
        'nav' => 'Meus gastos por categoria',
        'zoom' => 'Ver Meus gastos por categoria ampliado',
        'alt' => 'Tela Meus gastos da Ana em dezembro de 2026, na visão Por categoria: Alimentação, de R$ 125,00, aberta com Padaria e Supermercado; Transporte, Saúde e Lazer fechadas.',
        'caption' => 'Meus gastos da Ana em dezembro, por categoria: Alimentação (R$ 125,00) reúne a padaria (R$ 25,00) e a parte dela no supermercado (R$ 100,00); Transporte, Saúde e Lazer aparecem logo abaixo.',
    ],
];

// Cenários de uso (TASK-957): casais, casa, uso individual e viagens, sempre à vista e sem script. São exemplos
// fictícios e as contas fecham com as regras do manual (manual.php, "Entender a divisão") e de
// docs/sdd/01-specify.md §3.4 e §3.8: a divisão é sempre igual entre os participantes escolhidos, a fixa se
// repete todo mês e na parcelada cada parcela é dividida. Nada promete peso por pessoa, orçamento nem
// transferência feita pelo Expense: o Pix sai do aplicativo do banco. Os destinos de `link` são ids de
// manual.php (TASK-953): se um id sair de lá, o verificador da home acusa. Não há guia publicado, então não
// há link para guias. Os dois exemplos de viagem são grupos diferentes e não se somam (nomes distintos).
$scenarios = [
    [
        'id' => 'cenario-casais',
        'title' => 'Casais',
        'lede' => 'Dividem as contas em comum e anotam, em Meus gastos, o que é só de cada um.',
        'label' => 'Exemplo fictício: Lia e Davi',
        'rows' => [
            ['Lia pagou o mercado', 'R$ 180'],
            ['Parte de cada um dos dois', 'R$ 90'],
        ],
        'result' => ['Davi deve R$ 90 à Lia.', 'O acerto pode ser feito via Pix, pelo aplicativo do banco.'],
        'link' => ['href' => '/manual.php#saldos', 'label' => 'Como ler os saldos'],
    ],
    [
        'id' => 'cenario-casa',
        'title' => 'Casa ou república',
        'lede' => 'Contas que se repetem e compras parceladas, divididas entre quem mora junto.',
        'label' => 'Exemplo fictício: quatro moradores',
        'rows' => [
            ['Aluguel, despesa fixa de todo mês', 'R$ 2.000'],
            ['Geladeira de R$ 1.200 em 10x, cada parcela', 'R$ 120'],
        ],
        'result' => ['Cada morador fica com R$ 500 do aluguel e R$ 30 por parcela da geladeira.', 'A fixa se repete sozinha e as parcelas já ficam distribuídas nos meses seguintes. A parte de cada um aparece em Meus gastos.'],
        'link' => ['href' => '/manual.php#parcelas', 'label' => 'Como funcionam as parcelas'],
    ],
    [
        'id' => 'cenario-individual',
        'title' => 'Uso individual',
        'lede' => 'Sem grupo e sem convidar ninguém: lance os seus gastos e acompanhe o mês.',
        'label' => 'Exemplo fictício: um mês só seu',
        'rows' => [
            ['Aluguel, despesa fixa', 'R$ 1.200'],
            ['Curso de R$ 900 em 6x, cada parcela', 'R$ 150'],
            ['Mercado, à vista', 'R$ 340'],
        ],
        'result' => ['No mês em que as três contas caem, Meus gastos soma R$ 1.690.', 'O total aparece separado por categoria, e só você vê os seus lançamentos.'],
        'link' => ['href' => '/manual.php#acompanhar-gastos', 'label' => 'Como acompanhar os gastos'],
    ],
];

// Viagens: o exemplo original (R$ 900, R$ 300 por pessoa, Carla transfere R$ 300 para Ana) e, separado,
// outro passeio em que só parte do grupo divide o gasto (rateio parcial).
$trips = [
    [
        'id' => 'viagem-todos',
        'title' => 'Fim de semana com amigos',
        'lede' => 'Três pessoas dividiram os gastos da viagem igualmente.',
        'label' => 'Exemplo fictício: todos dividem',
        'rows' => [
            ['Ana pagou a hospedagem', 'R$ 600'],
            ['Bruno pagou as compras', 'R$ 300'],
            ['Carla não adiantou nada', 'R$ 0'],
        ],
        'total' => [['R$ 900', ' no total · '], ['R$ 300', ' por pessoa']],
        'result' => ['Carla transfere R$ 300 para Ana.', 'Bruno já pagou a parte dele. O acerto pode ser feito via Pix, pelo aplicativo do banco.'],
    ],
    [
        'id' => 'viagem-parcial',
        'title' => 'Passeio de barco só de quem foi',
        'lede' => 'Quatro amigos viajaram: Elisa, Fábio, Gil e Helena. Só três foram ao passeio, e só eles dividem esse gasto.',
        'label' => 'Outro exemplo fictício: só parte do grupo divide',
        'rows' => [
            ['Fábio pagou o passeio de barco', 'R$ 240'],
            ['Parte de cada um dos três que foram', 'R$ 80'],
            ['Parte da Helena, que não foi', 'R$ 0'],
        ],
        'result' => ['Elisa e Gil devem R$ 80 cada ao Fábio.', 'Fábio tem R$ 160 a receber por esse passeio. Helena não deve nada, e o gasto não entra em Meus gastos dela. Na despesa, basta marcar só quem participa.'],
        'link' => ['href' => '/manual.php#rateio-parcial', 'label' => 'Como funciona o rateio parcial'],
    ],
];

// Privacidade e perguntas frequentes (TASK-958). Cada afirmação tem lastro em src/legal/privacidade.php (§2, §4
// e §6), em manual.php (convidar, chave Pix, lançar despesa, divisão, pagar e Meus gastos) e em
// docs/sdd/01-specify.md (§3.8 e regra 10 da seção 4). Nada promete orçamento, integração bancária nem
// dinheiro movido pelo Expense. Os exemplos com nome são fictícios e dizem isso. Os destinos de `link` são
// ids de recursos.php e manual.php: se um id sair de lá, o verificador da home acusa. O rótulo e o destino da
// política vêm do footer_nav do config (um só lugar para os nomes legais, TASK-953).
$limit = (int) $config['free_groups_limit'];
$policy = ['label' => 'Política de Privacidade', 'href' => '/privacidade.php'];
foreach ($config['footer_nav'] as $navItem) {
    if ($navItem['href'] === '/privacidade.php') {
        $policy = $navItem;
        break;
    }
}

$privacy = [
    [
        'id' => 'privacidade-grupo',
        'icon' => 'users',
        'title' => 'O que o seu grupo vê',
        'items' => [
            'As despesas, os saldos e os participantes de um grupo aparecem só para os membros dele.',
            'Quem é convidado só entra depois de aceitar e, até lá, vê apenas o nome do grupo.',
            'O Pix e o WhatsApp do seu perfil ficam visíveis aos membros dos seus grupos. Dá para desligar essa exibição, mas o código de pagamento Pix que um membro gera para você ainda contém a sua chave.',
        ],
    ],
    [
        'id' => 'privacidade-pessoal',
        'icon' => 'shield',
        'title' => 'O que só você vê',
        'items' => [
            'Os lançamentos que você faz em Meus gastos e as categorias que você escolhe são privados: nem os outros membros nem quem administra os grupos têm acesso.',
            'Nada disso muda o saldo, o ciclo nem o relatório de nenhum grupo.',
            'A sua parte nas despesas dos grupos aparece em Meus gastos só para você.',
        ],
    ],
];

$faq = [
    [
        'id' => 'faq-produto',
        'question' => 'O que é o ' . $config['brand_name'] . '?',
        'answer' => [
            'É um aplicativo para dividir despesas com outras pessoas e controlar os seus próprios gastos, tudo na mesma conta. Em grupo, você registra quem pagou, escolhe quem participa e vê quem deve a quem. Em Meus gastos, você vê o total do mês, as categorias e de onde vem cada gasto.',
            'Funciona no navegador, no computador e no celular.',
        ],
        'link' => ['href' => '/recursos.php', 'label' => 'Ver os recursos'],
    ],
    [
        'id' => 'faq-sem-grupo',
        'question' => 'Preciso criar um grupo para usar?',
        'answer' => [
            'Não. O Meus gastos funciona sem grupo: crie a conta, lance o que você pagou sozinho, à vista, parcelado ou fixo, e acompanhe o mês. Quando precisar dividir uma despesa, crie um grupo e convide as pessoas.',
        ],
        'link' => ['href' => '/manual.php#acompanhar-gastos', 'label' => 'Como acompanhar os gastos'],
    ],
    [
        'id' => 'faq-divisao',
        'question' => 'Como o valor é dividido?',
        'answer' => [
            'Igualmente entre as pessoas que você marca em cada despesa, e não necessariamente entre o grupo todo. Não há peso por pessoa, e quem pagou pode ou não estar entre os participantes.',
            'Exemplo fictício: Ana paga um supermercado de R$ 300 e divide com Bruno e Carla. A parte de cada um dos três é R$ 100.',
        ],
        'link' => ['href' => '/manual.php#entender-divisao', 'label' => 'Como a divisão funciona'],
    ],
    [
        'id' => 'faq-lancamento-duplicado',
        'question' => 'Preciso lançar a mesma compra no grupo e no Meus gastos?',
        'answer' => [
            'Não. Lance a despesa uma vez, no grupo: a sua parte entra sozinha em Meus gastos, no mês da despesa.',
            'Use Adicionar despesa em Meus gastos só para o que você pagou sozinho. Uma compra que já está no grupo e é lançada de novo ali passa a contar duas vezes no seu total do mês.',
        ],
        'link' => ['href' => '/manual.php#acompanhar-gastos', 'label' => 'Como acompanhar os gastos'],
    ],
    [
        'id' => 'faq-pagamento-integral',
        'question' => 'Paguei a compra inteira. O gasto é todo meu?',
        'answer' => [
            'Não. Participar, pagar e acertar são coisas diferentes. Participar define a sua parte do gasto. Pagar é adiantar o dinheiro da conta. Acertar é devolver o valor a quem adiantou.',
            'Exemplo fictício: Ana pagou R$ 300 e divide a compra com Bruno e Carla. Em Meus gastos entram os R$ 100 da parte dela, e os outros R$ 200 ficam como valor a receber. Quando Bruno e Carla acertam com a Ana, o gasto dela continua em R$ 100. Quem paga por outras pessoas sem participar da despesa não ganha gasto pessoal.',
        ],
        'link' => ['href' => '/manual.php#saldos', 'label' => 'Como ler os saldos'],
    ],
    [
        'id' => 'faq-visibilidade',
        'question' => 'Quem vê o que eu lanço?',
        'answer' => [
            'As despesas de um grupo, os saldos e os participantes aparecem só para os membros desse grupo. O que você lança em Meus gastos e as categorias que você escolhe são privados: nem os outros membros nem quem administra os grupos têm acesso.',
            'O Pix e o WhatsApp do seu perfil ficam visíveis aos membros dos seus grupos, e dá para desligar essa exibição. Mesmo assim, quem divide um grupo com você ainda pode gerar um código de pagamento Pix para você, e esse código contém a sua chave.',
        ],
        'link' => ['href' => $policy['href'], 'label' => $policy['label']],
    ],
    [
        'id' => 'faq-categorias',
        'question' => 'Posso escolher a categoria de cada gasto?',
        'answer' => [
            'Sim. Quem lança uma despesa de grupo pode sugerir uma categoria, e cada participante vê a sugestão em Meus gastos e pode trocar a categoria só para si, sem mudar a de ninguém. Nos lançamentos só seus, você escolhe a categoria ao lançar.',
            'As categorias são Alimentação, Moradia, Transporte, Saúde, Lazer e Outros.',
        ],
        'link' => ['href' => '/manual.php#lancar-despesa', 'label' => 'Como lançar uma despesa'],
    ],
    [
        'id' => 'faq-parcelas',
        'question' => 'Como funcionam as despesas parceladas e fixas?',
        'answer' => [
            'Na despesa parcelada, o valor é dividido em parcelas que já ficam distribuídas nos meses seguintes, e cada parcela é dividida igualmente entre os participantes. A fixa se repete todo mês, como o aluguel.',
            'Exemplo fictício: uma geladeira de R$ 1.200 em 10x tem parcelas de R$ 120. Com quatro participantes, cada um fica com R$ 30 por parcela, e esse valor entra em Meus gastos a cada mês.',
        ],
        'link' => ['href' => '/manual.php#parcelas', 'label' => 'Como funcionam as parcelas'],
    ],
    [
        'id' => 'faq-pix',
        'question' => 'O aplicativo faz o Pix por mim?',
        'answer' => [
            'Não. O sistema gera o QR Code e o Pix Copia e Cola com o valor certo, e quem deve paga pelo aplicativo do próprio banco, direto para a pessoa. Para receber, a pessoa cadastra a chave Pix no perfil.',
            'O ' . $config['brand_name'] . ' não recebe, não guarda e não repassa dinheiro. Depois de pagar, dá para anexar o comprovante.',
        ],
        'link' => ['href' => '/manual.php#pagar', 'label' => 'Como pagar e comprovar'],
    ],
    [
        'id' => 'faq-gratuidade',
        'question' => 'É grátis?',
        'answer' => [
            'Sim. Criar a conta não custa nada e não pede cartão. No plano Gratuito, você cria até ' . $limit . ' grupos e participa de quantos grupos for convidado, sem custo: participar de um grupo criado por outra pessoa não conta para o limite de ' . $limit . '.',
            'O plano Pro aparece em Preços como “em breve” e ainda não pode ser contratado.',
        ],
        'link' => ['href' => '/precos.php', 'label' => 'Ver os planos'],
    ],
];

// Dados estruturados da home (TASK-961): `WebSite` e `WebApplication` em JSON-LD, impressos pelo header.php só aqui
// (as outras páginas não declaram `$structuredData`). Tudo vem de dados da própria página, para não afirmar o que o
// texto visível não diz: marca (config), idioma, descrição de busca (`$pageDescription`) e recursos (`$featureList`:
// os títulos dos itens dos pilares e da faixa "Mais recursos", sem o ponto final). Sem `offers`, avaliações nem
// FAQPage: o preço mora em Preços (o Pro ainda não é vendável), não há nota nem depoimento reais e as perguntas já
// estão no HTML. A `url` é a da home, que o robots deixa indexar; o app, em /app/, ele bloqueia. Os `@id` saem da
// mesma URL do canonical do header.php (`site_url` + `$pagePath`): mudando um, mudam juntos. A categoria e o
// sistema valem enquanto o app for financeiro e funcionar no navegador, como diz a pergunta "O que é o ...?".
$homeUrl = $config['site_url'] . $pagePath;
$featureList = [];
foreach ($pillars as $pillar) {
    foreach ($pillar['items'] as $item) {
        $featureList[] = rtrim($item['title'], '.');
    }
}
foreach ($moreResources as $resource) {
    $featureList[] = $resource['title'];
}

$structuredData = [
    '@context' => 'https://schema.org',
    '@graph' => [
        [
            '@type' => 'WebSite',
            '@id' => $homeUrl . '#website',
            'url' => $homeUrl,
            'name' => $config['brand_name'],
            'inLanguage' => 'pt-BR',
            'about' => ['@id' => $homeUrl . '#webapp'],
        ],
        [
            '@type' => 'WebApplication',
            '@id' => $homeUrl . '#webapp',
            'url' => $homeUrl,
            'name' => $config['brand_name'],
            'description' => $pageDescription,
            'inLanguage' => 'pt-BR',
            'applicationCategory' => 'FinanceApplication',
            'operatingSystem' => 'Qualquer sistema com navegador',
            'featureList' => $featureList,
        ],
    ],
];

// "R$ 300,00" não pode quebrar entre o símbolo e o número: troca o espaço comum por espaço não separável (NBSP).
$nbsp = static fn (string $text): string => str_replace('R$ ', "R\$\u{00A0}", $text);

// Cartão de um exemplo (TASK-957): a mesma marcação para os três cenários e para os dois exemplos de viagem.
// `$level` é o nível do título: 3 nos cenários, 4 nos exemplos dentro de "Viagens". Os valores com "R$ " passam
// por `$nbsp` na hora de imprimir.
$scenarioCard = static function (array $item, int $level) use ($nbsp): void {
    $titleId = $item['id'] . '-titulo';
    ?>
          <article class="scenario" id="<?= e($item['id']) ?>" aria-labelledby="<?= e($titleId) ?>">
            <h<?= $level ?> id="<?= e($titleId) ?>"><?= e($item['title']) ?></h<?= $level ?>>
            <p class="scenario-lede"><?= e($nbsp($item['lede'])) ?></p>
            <p class="example-label"><?= e($item['label']) ?></p>
            <dl class="example-expenses">
              <?php foreach ($item['rows'] as [$term, $value]) : ?>
                <div><dt><?= e($nbsp($term)) ?></dt><dd><?= e($nbsp($value)) ?></dd></div>
              <?php endforeach; ?>
            </dl>
            <?php if (isset($item['total'])) : ?>
              <p class="example-total">
                <?php foreach ($item['total'] as [$amount, $text]) : ?>
                  <strong><?= e($nbsp($amount)) ?></strong><?= e($text) ?>
                <?php endforeach; ?>
              </p>
            <?php endif; ?>
            <div class="example-result">
              <p><strong><?= e($nbsp($item['result'][0])) ?></strong></p>
              <p><?= e($nbsp($item['result'][1])) ?></p>
            </div>
            <?php if (isset($item['link'])) : ?>
              <p class="scenario-link"><a href="<?= e($item['link']['href']) ?>"><?= e($item['link']['label']) ?></a></p>
            <?php endif; ?>
          </article>
<?php
};

require __DIR__ . '/../src/templates/header.php';
require __DIR__ . '/../src/templates/nav.php';
?>
<main>
  <section class="hero">
    <div class="hero-inner">
      <div class="hero-copy">
        <p class="hero-eyebrow"><?= e($config['tagline']) ?></p>
        <h1>Divida as despesas. <span class="accent">Controle seus gastos.</span></h1>
        <p class="hero-lede">Registre quem pagou, escolha quem divide cada despesa e veja quem deve a quem. A parte de cada participante aparece automaticamente em Meus gastos, sem novo lançamento.</p>

        <div class="hero-ctas">
          <a class="btn btn-primary" href="<?= e($config['app_signup_url']) ?>" data-track="signup_click" data-track-value="hero">
            Criar conta grátis <?= icon('arrow-right') ?>
          </a>
          <a class="btn btn-outline" href="#como-funciona">Ver como funciona</a>
        </div>

        <p class="hero-plan">
          Crie até <?= (int) $config['free_groups_limit'] ?> grupos grátis, sem cartão.<br />
          Participe de quantos grupos for convidado, sem custo.<br />
          <a href="#exemplo" data-track="example_click" data-track-value="hero">Ver um exemplo de divisão</a>
        </p>
      </div>

      <section class="settlement-example" id="exemplo" aria-labelledby="example-title" tabindex="-1">
        <p class="example-label">Exemplo fictício, na visão da Ana</p>
        <h2 id="example-title" data-track-view="example_view">Você lança uma vez e acompanha tudo.</h2>
        <p>Ana pagou o supermercado e divide a compra igualmente com Bruno e Carla.</p>
        <dl class="example-expenses">
          <div><dt>Ana pagou o supermercado</dt><dd>R$&nbsp;300</dd></div>
          <div><dt>Parte de cada um dos três participantes</dt><dd>R$&nbsp;100</dd></div>
        </dl>
        <div class="example-result">
          <p><strong>Saldo no grupo: Ana tem R$&nbsp;200 a receber.</strong></p>
          <p>Bruno e Carla devem R$&nbsp;100 cada. O acerto pode ser feito via Pix, pelo aplicativo do banco.</p>
        </div>
        <div class="example-personal">
          <p><strong>Gasto pessoal, em Meus gastos: R$&nbsp;100.</strong></p>
          <p>É a parte da Ana na compra. Entra sozinha, sem novo lançamento, e não muda com o acerto.</p>
        </div>
      </section>
    </div>
  </section>

  <section class="section" id="pilares" aria-labelledby="pillars-title">
    <div class="container">
      <div class="section-head">
        <h2 class="section-title" id="pillars-title">Dois jeitos de usar, <span class="accent">uma só conta</span></h2>
        <p class="section-lede">Divida as despesas com o seu grupo, acompanhe o seu mês sozinho ou faça as duas coisas.</p>
      </div>
      <div class="pillars">
        <?php foreach ($pillars as $pillar) : ?>
          <article class="pillar" id="<?= e($pillar['id']) ?>" aria-labelledby="<?= e($pillar['id']) ?>-titulo">
            <span class="icon-box"><?= icon($pillar['icon']) ?></span>
            <h3 id="<?= e($pillar['id']) ?>-titulo"<?php if (isset($pillar['view'])) : ?> data-track-view="<?= e($pillar['view']) ?>"<?php endif; ?>><?= e($pillar['title']) ?></h3>
            <p class="pillar-lede"><?= e($pillar['lede']) ?></p>
            <ul class="pillar-list">
              <?php foreach ($pillar['items'] as $item) : ?>
                <li><strong><?= e($item['title']) ?></strong> <?= e($item['text']) ?></li>
              <?php endforeach; ?>
            </ul>
            <p class="pillar-links">
              <?php foreach ($pillar['links'] as $link) : ?>
                <a href="<?= e($link['href']) ?>"><?= e($link['label']) ?></a>
              <?php endforeach; ?>
            </p>
          </article>
        <?php endforeach; ?>
      </div>
      <p class="section-more">
        <a href="<?= e($config['app_signup_url']) ?>" data-track="signup_click" data-track-value="pilares">Criar conta grátis <?= icon('arrow-right') ?></a>
      </p>
    </div>
  </section>

  <section class="section section-soft" id="como-funciona" aria-labelledby="journeys-title">
    <div class="container">
      <div class="section-head">
        <h2 class="section-title" id="journeys-title">Comece <span class="accent">do seu jeito</span></h2>
        <p class="section-lede">Como funciona: escolha o caminho que combina com você. Os dois usam a mesma conta, e dá para seguir os dois.</p>
        <nav class="journey-links" aria-label="Escolha um caminho">
          <?php foreach ($journeys as $journey) : ?>
            <a href="#<?= e($journey['id']) ?>"><?= e($journey['title']) ?></a>
          <?php endforeach; ?>
        </nav>
      </div>
      <div class="journeys">
        <?php foreach ($journeys as $journey) : ?>
          <article class="journey" id="<?= e($journey['id']) ?>" aria-labelledby="<?= e($journey['id']) ?>-titulo" tabindex="-1">
            <h3 id="<?= e($journey['id']) ?>-titulo"><?= e($journey['title']) ?></h3>
            <ol class="journey-steps">
              <?php foreach ($journey['steps'] as $step) : ?>
                <li>
                  <div class="journey-step-body">
                    <strong><?= e($step['title']) ?></strong>
                    <p><?= e($step['text']) ?></p>
                  </div>
                </li>
              <?php endforeach; ?>
            </ol>
          </article>
        <?php endforeach; ?>
      </div>
      <p class="section-more">
        <a href="<?= e($config['app_signup_url']) ?>" data-track="signup_click" data-track-value="como-funciona">Criar conta grátis <?= icon('arrow-right') ?></a>
      </p>
    </div>
  </section>

  <section class="section" id="demonstracao" aria-labelledby="preview-title">
    <div class="container">
      <div class="section-head">
        <h2 class="section-title" id="preview-title">Veja as telas <span class="accent">do aplicativo</span></h2>
        <p class="section-lede">Telas reais, com dados fictícios do mesmo mês: o grupo Casa (Ana, Bruno e Carla) e o Meus gastos da Ana. Cada imagem pode ser aberta ampliada, em outra aba.</p>
        <nav class="preview-links" aria-label="Escolha uma tela">
          <?php foreach ($screens as $screen) : ?>
            <a href="#<?= e($screen['id']) ?>" data-track="feature_preview_select" data-track-value="<?= e($screen['id']) ?>"><?= e($screen['nav']) ?></a>
          <?php endforeach; ?>
        </nav>
      </div>
      <div class="screens">
        <?php foreach ($screens as $screen) : ?>
          <figure class="screen<?= $screen['wide'] ? ' screen-wide' : '' ?>" id="<?= e($screen['id']) ?>" tabindex="-1">
            <img
              src="<?= e(asset($screen['file'])) ?>"
              width="<?= (int) $screen['width'] ?>"
              height="<?= (int) $screen['height'] ?>"
              loading="lazy"
              decoding="async"
              alt="<?= e($nbsp($screen['alt'])) ?>"
            />
            <figcaption>
              <p><?= e($nbsp($screen['caption'])) ?></p>
              <p class="screen-zoom"><a href="<?= e(asset($screen['file'])) ?>" target="_blank" rel="noopener"><?= e($screen['zoom']) ?></a></p>
            </figcaption>
          </figure>
        <?php endforeach; ?>
      </div>
    </div>
  </section>

  <section class="section section-soft" id="cenarios" aria-labelledby="scenarios-title">
    <div class="container">
      <div class="section-head">
        <h2 class="section-title" id="scenarios-title">Casais, casas, viagens <span class="accent">e uso individual</span></h2>
        <p class="section-lede">Exemplos fictícios de como o app se encaixa em cada rotina. Em todos eles, o valor de cada despesa é dividido igualmente entre quem participa dela.</p>
      </div>
      <div class="scenarios">
        <?php foreach ($scenarios as $scenario) { $scenarioCard($scenario, 3); } ?>

        <section class="scenario-trips" id="viagem" aria-labelledby="trip-title">
          <div class="scenario-trips-head">
            <h3 id="trip-title">Viagens</h3>
            <p>Cada gasto da viagem tem quem pagou e quem participa. Os dois exemplos abaixo são de grupos diferentes e não se somam.</p>
          </div>
          <div class="trip-examples">
            <?php foreach ($trips as $trip) { $scenarioCard($trip, 4); } ?>
          </div>
        </section>
      </div>
    </div>
  </section>

  <section class="section" id="beneficios">
    <div class="container" id="recursos">
      <h2 class="section-title">Mais recursos <span class="accent">para o dia a dia</span></h2>
      <div class="feature-grid feature-grid-trio">
        <?php foreach ($moreResources as $card) : ?>
          <div class="feature-card">
            <span class="icon-box"><?= icon($card['icon']) ?></span>
            <h3><?= e($card['title']) ?></h3>
            <p><?= e($card['text']) ?></p>
          </div>
        <?php endforeach; ?>
      </div>
      <p class="section-more">
        <a href="/recursos.php">Ver todos os recursos em detalhe <?= icon('arrow-right') ?></a>
      </p>
    </div>
  </section>

  <section class="section section-soft" id="privacidade" aria-labelledby="privacy-title">
    <div class="container">
      <div class="section-head">
        <h2 class="section-title" id="privacy-title">Privacidade: <span class="accent">quem vê o quê</span></h2>
        <p class="section-lede">O que é de um grupo fica com o grupo, e o que é só seu continua só seu.</p>
      </div>
      <div class="privacy-grid">
        <?php foreach ($privacy as $card) : ?>
          <article class="privacy-card" id="<?= e($card['id']) ?>" aria-labelledby="<?= e($card['id']) ?>-titulo">
            <span class="icon-box"><?= icon($card['icon']) ?></span>
            <h3 id="<?= e($card['id']) ?>-titulo"><?= e($card['title']) ?></h3>
            <ul class="privacy-list">
              <?php foreach ($card['items'] as $item) : ?>
                <li><?= e($item) ?></li>
              <?php endforeach; ?>
            </ul>
          </article>
        <?php endforeach; ?>
      </div>
      <p class="privacy-note">A medição de uso do site, feita com o Google Analytics, só começa se você aceitar no aviso de cookies. Enquanto você não aceitar, nenhum cookie de medição é criado e nenhum dado é enviado ao Google. Dá para mudar de ideia depois, em Preferências de cookies, no rodapé.</p>
      <p class="privacy-note">Os detalhes sobre os seus dados estão na <a href="<?= e($policy['href']) ?>"><?= e($policy['label']) ?></a>.</p>
    </div>
  </section>

  <section class="section" id="duvidas" aria-labelledby="faq-title">
    <div class="container">
      <div class="section-head">
        <h2 class="section-title" id="faq-title">Perguntas <span class="accent">frequentes</span></h2>
        <p class="section-lede">Respostas curtas sobre como o aplicativo funciona. Os exemplos com nome são fictícios.</p>
      </div>
      <div class="faq-list">
        <?php foreach ($faq as $entry) : ?>
          <details class="faq-entry" id="<?= e($entry['id']) ?>" data-track="faq_open" data-track-value="<?= e($entry['id']) ?>">
            <summary><?= e($nbsp($entry['question'])) ?></summary>
            <div class="faq-answer">
              <?php foreach ($entry['answer'] as $paragraph) : ?>
                <p><?= e($nbsp($paragraph)) ?></p>
              <?php endforeach; ?>
              <?php if (isset($entry['link'])) : ?>
                <p class="faq-link"><a href="<?= e($entry['link']['href']) ?>"><?= e($entry['link']['label']) ?></a></p>
              <?php endif; ?>
            </div>
          </details>
        <?php endforeach; ?>
      </div>
      <p class="faq-more">Outra dúvida? Veja o <a href="/manual.php">manual de uso</a> ou fale com a gente pelo <a href="/contato.php">Contato</a>.</p>
    </div>
  </section>

  <section class="cta-banner">
    <div class="container cta-banner-inner">
      <div class="cta-banner-heading">
        <?php $logoVariant = 'dark'; include __DIR__ . '/../src/templates/logo.php'; ?>
        <div>
          <h2>Pronto para dividir as despesas e controlar seus gastos?</h2>
          <p>Divida as contas com o seu grupo, acompanhe o seu mês em Meus gastos ou faça as duas coisas com a mesma conta.</p>
        </div>
      </div>
      <div class="cta-banner-actions">
        <a class="btn btn-primary" href="<?= e($config['app_signup_url']) ?>" data-track="signup_click" data-track-value="final">
          Criar conta grátis <?= icon('arrow-right') ?>
        </a>
        <a class="btn btn-on-dark" href="/precos.php">Ver os planos</a>
      </div>
      <div class="cta-banner-badges">
        <span><?= icon('check-circle') ?> Grátis para usar</span>
        <span><?= icon('check-circle') ?> Sem dados de pagamento</span>
        <span><?= icon('check-circle') ?> Cadastro por e-mail</span>
      </div>
    </div>
  </section>
</main>
<?php require __DIR__ . '/../src/templates/footer.php'; ?>
