import { describe, expect, it } from 'vitest';
import { INVALID_MONEY_MESSAGE, parseMoney } from './money';

// docs/feature/20261221-valor-e-data-do-cadastro-de-despesa/plan.md §1 e §3.
// Os vetores vêm do protótipo validado no Plan: 19 textos aceitos e 27 recusados.
describe('parseMoney', () => {
  describe('lê o valor em reais', () => {
    it.each<[string, number]>([
      ['100,50', 100.5],
      ['100.50', 100.5],
      ['1200', 1200],
      ['1200,00', 1200],
      ['1.200,00', 1200],
      ['1,200.50', 1200.5],
      ['1.234.567,89', 1234567.89],
      ['1.234.567', 1234567],
      ['12.5', 12.5],
      ['12,5', 12.5],
      [',50', 0.5],
      ['.50', 0.5],
      ['0,50', 0.5],
      [' 100 ', 100],
      ['0,01', 0.01],
      ['99999999.99', 99999999.99],
      ['1,234,567.89', 1234567.89],
      ['1.234,56', 1234.56],
      ['150,00', 150]
    ])('%j vale %d', (raw, expected) => {
      expect(parseMoney(raw)).toBe(expected);
    });
  });

  describe('recusa o que não lê com segurança (devolve null)', () => {
    it.each([
      ['vazio', ''],
      ['só espaço', ' '],
      ['zero', '0'],
      ['zero com centavos, vírgula', '0,00'],
      ['zero com centavos, ponto', '0.00'],
      ['negativo', '-5'],
      ['letras', 'abc'],
      ['com símbolo da moeda', 'R$ 10'],
      ['com espaço no meio', '1 200'],
      ['ponto único e 3 dígitos (milhar ou decimal?)', '1.234'],
      ['vírgula única e 3 dígitos', '12,345'],
      ['vírgula única e 3 dígitos, de novo', '1,234'],
      ['ponto único e 4 dígitos', '1.2345'],
      ['decimal com 3 dígitos depois do milhar', '1.234,567'],
      ['decimal com 3 dígitos depois do milhar, invertido', '1,234.567'],
      ['vírgula no fim', '12,'],
      ['ponto no fim', '12.'],
      ['só vírgula', ','],
      ['só ponto', '.'],
      ['grupo de milhar fora do padrão', '1.23.4'],
      ['duas vírgulas e um ponto', '1,2,3.4'],
      ['dois pontos seguidos', '1..2'],
      ['mais de uma vírgula', '12,3,4'],
      ['vírgulas sem ponto', '1,234,567'],
      ['separadores colados no começo', '.,50'],
      ['milhar seguido de vírgula e nada', '1.,50'],
      ['decimal repetido', '1.234,5.6']
    ])('%s: %j', (_description, raw) => {
      expect(parseMoney(raw)).toBeNull();
    });
  });
});

describe('INVALID_MONEY_MESSAGE', () => {
  it('é a frase única do valor que não foi lido', () => {
    expect(INVALID_MONEY_MESSAGE).toBe('Informe um valor maior que zero. Use vírgula para os centavos, como em 1.234,56.');
  });
});
