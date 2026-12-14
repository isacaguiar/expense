/** `R$ 1.234,56`: valor em reais, sempre com duas casas, no formato pt-BR. */
export const formatMoney = (value: number): string =>
  `R$ ${value.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
