import { afterEach, describe, expect, it, vi } from 'vitest';
import { formatDayMonth, formatShortDate, today } from './dates';

// O fuso da suíte é America/Sao_Paulo (vite.config.js, guarda em
// suiteTimezone.test.ts): negativo, que é a condição do bug de data que este
// helper evita. `new Date('2026-10-03')` é meia-noite UTC e viraria 02/10 aqui.
describe('formatShortDate', () => {
  it('mostra o dia com dois dígitos e o mês abreviado em pt-BR', () => {
    expect(formatShortDate('2026-10-03')).toMatch(/^03\b.*out/i);
  });

  it('mantém o dia da data recebida em fuso negativo, sem recuar para o dia anterior', () => {
    expect(formatShortDate('2026-10-03')).toMatch(/^03\b/);
    expect(formatShortDate('2026-01-01')).toMatch(/^01\b.*jan/i);
    expect(formatShortDate('2026-09-30')).toMatch(/^30\b.*set/i);
  });
});

describe('formatDayMonth', () => {
  it('mostra dia e mês com dois dígitos, separados por barra', () => {
    expect(formatDayMonth('2026-12-05')).toBe('05/12');
    expect(formatDayMonth('2026-10-31')).toBe('31/10');
  });

  it('mantém o dia da data recebida em fuso negativo, sem passar por Date', () => {
    // `new Date('2026-01-01')` é meia-noite UTC e viraria 31/12 neste fuso.
    expect(formatDayMonth('2026-01-01')).toBe('01/01');
    expect(formatDayMonth('2026-12-05')).not.toBe('04/12');
  });
});

// `today()` é a data de hoje no relógio do usuário. A versão em UTC
// (`new Date().toISOString().slice(0, 10)`) adianta um dia entre 21h e 23h59 em
// Brasília, o que fazia o cadastro de despesa abrir com a data de amanhã e, no
// último dia do mês, cair na competência seguinte (backlog 198). Só `Date` é
// falsificado: o fuso da suíte já é America/Sao_Paulo (vite.config.js, guarda em
// suiteTimezone.test.ts), e é ele que faz o UTC divergir do relógio local nestes casos.
describe('today', () => {
  afterEach(() => {
    vi.useRealTimers();
  });

  const at = (year: number, monthIndex: number, day: number, hour: number, minute: number) => {
    vi.useFakeTimers({ toFake: ['Date'] });
    vi.setSystemTime(new Date(year, monthIndex, day, hour, minute));
  };

  it('devolve o dia local às 20h59, antes de o UTC virar o dia', () => {
    at(2026, 11, 17, 20, 59);
    expect(today()).toBe('2026-12-17');
  });

  it('mantém o dia local às 22h00, quando o UTC já está no dia seguinte', () => {
    at(2026, 11, 17, 22, 0);
    expect(today()).toBe('2026-12-17');
  });

  it('mantém o mês e o ano locais às 22h30 do último dia do ano', () => {
    at(2026, 11, 31, 22, 30);
    expect(today()).toBe('2026-12-31');
  });

  it('completa mês e dia de um dígito com zero à esquerda', () => {
    at(2027, 2, 5, 9, 0);
    expect(today()).toBe('2027-03-05');
  });
});
