# Exportar os dados da conta ("Baixar meus dados") antes de excluir

ID: 186
Origem: feature `docs/feature/concluidas/202611/20261116-exclusao-de-conta/` (sugestão S7 da conversa de 2026-11-16, fora do escopo); item 072
Criado em: 2026-11-16
Prioridade: MEDIA
Status: Aberto

## Descrição
Hoje a pessoa não consegue obter uma cópia dos próprios dados. A LGPD (art. 18) prevê o acesso e a portabilidade, além da eliminação que o item 072 cobre. Proposta: um endpoint autenticado (`GET /api/user/export`, com limiter próprio, no padrão do `account` da 072) que devolve o que é **dela**: perfil (nome, e-mail, Pix, WhatsApp, preferência de aviso), os grupos de que participa, as despesas e parcelas em que é credora ou participante, os acertos e comprovantes dela e as notificações. Um botão "Baixar meus dados" no perfil, ao lado de "Excluir conta definitivamente", e uma frase na política de privacidade.

Decidir no specify:

- **O que entra de terceiros:** o nome dos outros participantes sim; e-mail, Pix e WhatsApp deles **nunca** (a regra do 086, de que só o `id` e o `name` de quem saiu aparecem, vale também aqui).
- **Formato:** JSON, CSV ou os dois; links dos comprovantes por URL assinada de curta duração (ADR-005).
- **Síncrono ou em fila:** a hospedagem não tem worker persistente (ADR-006), então o arquivo precisa caber em uma requisição; definir o teto de tamanho.
- Se a exportação deve ser **oferecida** na tela de exclusão (recomendado, para quem vai embora levar os dados).

## Por que importa
É um direito de privacidade que o produto ainda não atende, e reduz a fricção de quem quer excluir a conta: leva os dados antes. Não depende da 072, mas o botão mora no mesmo bloco do perfil, então a ordem natural é **depois** dela.

Tipo sugerido: backend (com frontend)
