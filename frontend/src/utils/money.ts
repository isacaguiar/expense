/** `R$ 1.234,56`: valor em reais, sempre com duas casas, no formato pt-BR. */
export const formatMoney = (value: number): string =>
  `R$ ${value.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;

/**
 * `1.234,56`: o mesmo formato de `formatMoney`, sem o `R$`, para preencher o campo "Valor" da
 * edição. `parseMoney` lê o resultado de volta igual, para qualquer valor com 2 casas
 * (docs/feature/20261221-valor-e-data-do-cadastro-de-despesa/plan.md §2).
 */
export const formatMoneyInput = (value: number): string =>
  value.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

/**
 * Frase única do valor que não foi lido (texto ilegível, zero, negativo ou ambíguo como `1.234`).
 * docs/feature/20261221-valor-e-data-do-cadastro-de-despesa/plan.md §3.
 */
export const INVALID_MONEY_MESSAGE = 'Informe um valor maior que zero. Use vírgula para os centavos, como em 1.234,56.';

/** Milhar com ponto (`1.234.567`): 1 a 3 dígitos e depois grupos de exatamente 3. */
const DOT_THOUSANDS = /^\d{1,3}(\.\d{3})*$/;
/** O mesmo com vírgula (`1,234,567`), para o formato `1,234,567.89`. */
const COMMA_THOUSANDS = /^\d{1,3}(,\d{3})*$/;

type AmountParts = { integer: string; fraction: string; hasDecimal: boolean };

/** Separa o texto em parte inteira e centavos, ou devolve `null` se os separadores não fazem sentido. */
const splitAmount = (text: string): AmountParts | null => {
  const hasComma = text.includes(',');
  const hasDot = text.includes('.');

  if (hasComma && hasDot) {
    // Os dois presentes: o último é o decimal e o outro é milhar. O decimal aparece uma vez só.
    const decimal = text.lastIndexOf(',') > text.lastIndexOf('.') ? ',' : '.';
    const thousands = decimal === ',' ? '.' : ',';
    const at = text.lastIndexOf(decimal);
    const head = text.slice(0, at);
    if (head.includes(decimal)) return null;
    if (!(thousands === '.' ? DOT_THOUSANDS : COMMA_THOUSANDS).test(head)) return null;
    return { integer: head.split(thousands).join(''), fraction: text.slice(at + 1), hasDecimal: true };
  }

  if (hasComma) {
    // Só vírgula: uma única, e é o decimal.
    const parts = text.split(',');
    if (parts.length !== 2) return null;
    return { integer: parts[0], fraction: parts[1], hasDecimal: true };
  }

  if (hasDot) {
    const parts = text.split('.');
    // Vários pontos: só podem ser milhar. Um ponto só é o decimal.
    if (parts.length > 2) {
      return DOT_THOUSANDS.test(text) ? { integer: parts.join(''), fraction: '', hasDecimal: false } : null;
    }
    return { integer: parts[0], fraction: parts[1], hasDecimal: true };
  }

  return { integer: text, fraction: '', hasDecimal: false };
};

/**
 * Lê o valor digitado em reais: vírgula ou ponto como decimal, ponto ou vírgula como milhar.
 * Devolve `null` quando o texto não é lido com segurança (quem chama decide o que fazer):
 * vazio, letras ou `R$`, zero ou negativo, separador no fim (`12,`) e o ambíguo `1.234` ou `12,345`,
 * porque a parte decimal tem 1 ou 2 dígitos. `,50` e `.50` valem 0,50.
 * Sem teto: o limite de 99.999.999,99 é do diálogo de Meus gastos.
 * docs/feature/20261221-valor-e-data-do-cadastro-de-despesa/plan.md §1.
 */
export const parseMoney = (raw: string): number | null => {
  const text = raw.trim();
  if (!/^[\d.,]+$/.test(text) || !/\d/.test(text)) return null;

  const parts = splitAmount(text);
  if (!parts) return null;

  const { integer, fraction, hasDecimal } = parts;
  if (hasDecimal ? !/^\d{1,2}$/.test(fraction) : fraction !== '') return null;

  // Número montado sobre os dígitos já separados, sem aritmética de ponto flutuante.
  const value = Number(`${integer || '0'}.${fraction || '0'}`);
  return value > 0 ? value : null;
};
