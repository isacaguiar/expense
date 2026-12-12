# Aceitar o CNPJ alfanumérico como chave Pix

ID: 176
Origem: feature `docs/feature/concluidas/202612/20261211-chave-pix-tipada-e-crc/` (o specify trata CNPJ como 14 dígitos); levantado na conversa de 2026-12-11, antes da TASK-756.
Criado em: 2026-12-11
Prioridade: MEDIA
Status: Aberto

## Descrição
A Receita Federal passou a emitir CNPJ alfanumérico (a partir de julho de 2026, a confirmar na norma): os 12 primeiros caracteres podem ter letras e os 2 dígitos verificadores seguem numéricos. `PixKey::type` (backend) e `frontend/src/utils/pixKey.ts` só reconhecem 14 **dígitos**, então a chave Pix de um CNPJ novo é recusada com `422`. Antes da feature `chave-pix-tipada-e-crc` a chave era texto livre e passava; a validação nova passa a barrar essa pessoa.

Este item faz o tipo CNPJ aceitar letras, na máscara, no tamanho, no dígito verificador e na forma guardada.

## Regras já adotadas
- A feature `chave-pix-tipada-e-crc` ficou com CNPJ de 14 dígitos, de propósito, e registrou este item como pendência (ele não objetou).
- Nenhuma outra decisão ainda.

## O que conferir na fonte antes de promover (não verifiquei)
- A norma da Receita (a Instrução Normativa que instituiu o CNPJ alfanumérico, que lembro como IN RFB 2.229/2024) e a data de início.
- A regra do dígito verificador: lembro que cada caractere vale o código ASCII menos 48 (dígitos de 0 a 9, letras de 17 em diante) com os mesmos pesos do módulo 11; confirmar.
- Se o Pix (DICT) aceita a chave CNPJ alfanumérica e em que caixa (maiúsculas, presumivelmente).

## Decisões em aberto
A fechar no specify, se o item for promovido.

| # | Decisão | Opções | Recomendação | Por quê |
|---|---|---|---|---|
| D1 | Caixa da forma guardada | A) maiúsculas, sem pontuação<br>B) como digitado | **A** | O CNPJ alfanumérico é emitido em maiúsculas; guardar uma forma só evita duas chaves iguais com caixas diferentes, como já se faz com e-mail e chave aleatória (minúsculas). |
| D2 | Teclado do celular no campo CNPJ | A) texto (precisa de letras)<br>B) numérico como hoje | **A** | Com letras possíveis, o teclado numérico impediria digitar. |

## Por que importa
Quem abrir empresa ou MEI depois da mudança pode ter um CNPJ com letras e não conseguir cadastrar a própria chave Pix no app, sem alternativa de campo livre.

## Riscos a vigiar
- **Ambiguidade:** 14 caracteres alfanuméricos não conflitam com e-mail (`@`), chave aleatória (hífens) nem celular (`+`), mas o CNPJ só de dígitos continua indistinguível pela forma de outras sequências; `pix_status` segue sendo quem decide.
- **Pontos a mudar:** `PixKey::type` e `isValidCnpj` (regex `^\d{14}$` e os pesos), `normalize` (maiúsculas), `inferPixKeyType`, `maskCnpj`, `toStoredPixKey`, `isCompletePixKey` e o `inputMode` do campo; os testes de CPF e CNPJ de `PixKeyTest` e `pixKey.test.ts`.
- **Chave antiga:** quem já tem 14 caracteres com letras gravados como texto livre hoje aparece como `invalid` e é corrigido pelo mesmo fluxo do perfil.

## Fora deste item
- CPF (continua só dígitos).
- Validar o CNPJ contra a base da Receita (só o formato e os dígitos verificadores).

Tipo sugerido: backend + frontend
