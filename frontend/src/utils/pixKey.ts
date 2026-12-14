import { formatWhatsapp } from './phone';

/**
 * Chave Pix com tipo e máscara. A tela mostra a chave com máscara (`529.982.247-25`, `(71) 99999-9999`), mas a API
 * recebe e guarda só a forma limpa: CPF e CNPJ só dígitos, celular `+55` + DDD + 9 dígitos, e-mail e chave aleatória
 * em minúsculas. O tipo não é guardado: a própria forma o identifica (`inferPixKeyType`).
 *
 * O cliente não repete os dígitos verificadores de CPF e CNPJ: só máscara, comprimento e a forma limpa. O erro de
 * dígito verificador volta do servidor em `errors.pix`.
 */
export type PixKeyType = 'cpf' | 'cnpj' | 'phone' | 'email' | 'random';

/** Situação da chave gravada, calculada pelo servidor (`pix_status` de `GET /api/me`): sem chave, válida ou inválida. */
export type PixStatus = 'none' | 'ok' | 'invalid';

/** Opções do seletor "Tipo da chave", na ordem em que aparecem. */
export const PIX_KEY_TYPE_OPTIONS: ReadonlyArray<{ value: PixKeyType; label: string }> = [
  { value: 'cpf', label: 'CPF' },
  { value: 'cnpj', label: 'CNPJ' },
  { value: 'phone', label: 'Celular' },
  { value: 'email', label: 'E-mail' },
  { value: 'random', label: 'Chave aleatória' },
];

const UUID_PATTERN = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i;

const digitsOf = (value: string): string => value.replace(/\D/g, '');

/**
 * Tipo de uma chave já guardada, **pela forma**, sem conferir dígito verificador: começa com `+` é celular, tem `@`
 * é e-mail, 11 dígitos é CPF, 14 é CNPJ, forma de UUID é aleatória; o resto devolve `null`.
 *
 * Só serve para uma chave que o servidor já declarou válida (`pix_status` `ok`): 11 dígitos puros têm a forma de um
 * CPF mesmo quando são um celular antigo, e só o servidor sabe que os dígitos verificadores não fecham.
 */
export function inferPixKeyType(stored: string | null | undefined): PixKeyType | null {
  const key = stored?.trim() ?? '';

  if (key === '') return null;
  if (key.startsWith('+')) return 'phone';
  if (key.includes('@')) return 'email';
  if (/^\d{11}$/.test(key)) return 'cpf';
  if (/^\d{14}$/.test(key)) return 'cnpj';
  if (UUID_PATTERN.test(key)) return 'random';

  return null;
}

/** `000.000.000-00`, montado por faixa de dígitos porque roda a cada tecla, com o texto parcial. */
function maskCpf(raw: string): string {
  const d = digitsOf(raw).slice(0, 11);

  if (d.length <= 3) return d;
  if (d.length <= 6) return `${d.slice(0, 3)}.${d.slice(3)}`;
  if (d.length <= 9) return `${d.slice(0, 3)}.${d.slice(3, 6)}.${d.slice(6)}`;

  return `${d.slice(0, 3)}.${d.slice(3, 6)}.${d.slice(6, 9)}-${d.slice(9)}`;
}

/** `00.000.000/0000-00`, pelo mesmo motivo. */
function maskCnpj(raw: string): string {
  const d = digitsOf(raw).slice(0, 14);

  if (d.length <= 2) return d;
  if (d.length <= 5) return `${d.slice(0, 2)}.${d.slice(2)}`;
  if (d.length <= 8) return `${d.slice(0, 2)}.${d.slice(2, 5)}.${d.slice(5)}`;
  if (d.length <= 12) return `${d.slice(0, 2)}.${d.slice(2, 5)}.${d.slice(5, 8)}/${d.slice(8)}`;

  return `${d.slice(0, 2)}.${d.slice(2, 5)}.${d.slice(5, 8)}/${d.slice(8, 12)}-${d.slice(12)}`;
}

/**
 * DDD + 9 dígitos, sem o `+55`. Um celular colado com o país (`+55 (71) 99999-9999` ou `5571999999999`) perde o `55`
 * antes da máscara; já um `55` digitado sozinho, ou num número de 11 dígitos, é o DDD 55 e fica.
 */
function phoneDigitsWithoutCountry(raw: string): string {
  const digits = digitsOf(raw);
  const typedWithPlus55 = /^\s*\+\s*55/.test(raw);

  if (typedWithPlus55 || (digits.length > 11 && digits.startsWith('55'))) return digits.slice(2);

  return digits;
}

/** Máscara a cada tecla. E-mail e chave aleatória não têm: o texto fica como foi digitado (o `trim` é só na saída). */
export function maskPixKey(type: PixKeyType, typed: string): string {
  switch (type) {
    case 'cpf':
      return maskCpf(typed);
    case 'cnpj':
      return maskCnpj(typed);
    case 'phone':
      return formatWhatsapp(phoneDigitsWithoutCountry(typed));
    default:
      return typed;
  }
}

const DIGIT_TYPES: ReadonlySet<PixKeyType> = new Set<PixKeyType>(['cpf', 'cnpj', 'phone']);

/**
 * O texto do campo depois de trocar o tipo no seletor. CPF, CNPJ e celular são só dígitos: trocar entre eles mantém os
 * dígitos, com a máscara do tipo novo (o que não cabe é cortado). De ou para e-mail ou chave aleatória não há o que
 * aproveitar, e o campo fica vazio.
 *
 * `from` nulo é o primeiro tipo escolhido, quando ainda não havia tipo (chave vazia ou chave antiga que não serve): o
 * `text` é então o texto antigo, que passa pela máscara do tipo escolhido, e corrigir a chave é um clique.
 */
export function convertPixKeyText(from: PixKeyType | null, to: PixKeyType, text: string): string {
  if (from === null || (DIGIT_TYPES.has(from) && DIGIT_TYPES.has(to))) return maskPixKey(to, text);

  return '';
}

/** A forma limpa que vai à API. Campo vazio dá `''` (o perfil manda `null`). */
export function toStoredPixKey(type: PixKeyType, display: string): string {
  switch (type) {
    case 'cpf':
    case 'cnpj':
      return digitsOf(display);
    case 'phone': {
      const digits = phoneDigitsWithoutCountry(display);
      return digits === '' ? '' : `+55${digits}`;
    }
    default:
      return display.trim().toLowerCase();
  }
}

/** O inverso de `toStoredPixKey`: a chave guardada como aparece no campo, com a máscara do tipo. */
export function displayStoredPixKey(type: PixKeyType, stored: string): string {
  return maskPixKey(type, stored);
}

/**
 * Se o campo está completo, só pelo **comprimento**: 11 dígitos de CPF, 14 de CNPJ, 11 de celular, um `@` no e-mail
 * e 36 caracteres na chave aleatória. Os dígitos verificadores ficam com o servidor.
 */
export function isCompletePixKey(type: PixKeyType, display: string): boolean {
  switch (type) {
    case 'cpf':
      return digitsOf(display).length === 11;
    case 'cnpj':
      return digitsOf(display).length === 14;
    case 'phone':
      return phoneDigitsWithoutCountry(display).length === 11;
    case 'email':
      return display.trim().includes('@');
    case 'random':
      return display.trim().length === 36;
  }
}

/**
 * Se a pessoa tem chave Pix cadastrada, para habilitar o botão "Pagar via Pix". A API de membros, de saldos e do
 * Painel manda `has_pix` e **omite** a chave de quem escolheu esconder o contato, então o booleano manda quando
 * existe. Sem ele (API antiga, resposta em cache, fixture que só tem a chave), vale a própria chave. Serve só para
 * saber se há chave: nunca para mostrá-la, porque `pix` pode não vir.
 */
export function hasPixKey(person: { has_pix?: boolean; pix?: string | null } | null | undefined): boolean {
  if (!person) return false;
  return person.has_pix ?? Boolean(person.pix);
}
