import { describe, expect, it } from 'vitest';
import {
  PIX_KEY_TYPE_OPTIONS,
  convertPixKeyText,
  displayStoredPixKey,
  hasPixKey,
  inferPixKeyType,
  isCompletePixKey,
  maskPixKey,
  toStoredPixKey,
  type PixKeyType,
} from './pixKey';

const UUID = '123e4567-e89b-12d3-a456-426614174000';

describe('PIX_KEY_TYPE_OPTIONS', () => {
  it('lists the five key types with the labels of the selector', () => {
    expect(PIX_KEY_TYPE_OPTIONS).toEqual([
      { value: 'cpf', label: 'CPF' },
      { value: 'cnpj', label: 'CNPJ' },
      { value: 'phone', label: 'Celular' },
      { value: 'email', label: 'E-mail' },
      { value: 'random', label: 'Chave aleatória' },
    ]);
  });
});

describe('inferPixKeyType', () => {
  it.each<[string, string, PixKeyType]>([
    ['CPF', '52998224725', 'cpf'],
    ['CNPJ', '11222333000181', 'cnpj'],
    ['celular', '+5571999999999', 'phone'],
    ['e-mail', 'ana@example.com', 'email'],
    ['chave aleatória', UUID, 'random'],
    ['chave aleatória em maiúsculas', UUID.toUpperCase(), 'random'],
  ])('recognizes a clean %s by its shape', (_label, stored, type) => {
    expect(inferPixKeyType(stored)).toBe(type);
  });

  it('gives cpf for 11 plain digits: only pix_status says whether they are really a valid CPF', () => {
    // Um celular antigo digitado só com os 11 dígitos tem a forma de um CPF; quem decide é o servidor.
    expect(inferPixKeyType('71999999999')).toBe('cpf');
  });

  it.each([
    ['CPF com pontuação', '123.456.789-09'],
    ['celular com máscara', '(71) 99999-9999'],
    ['texto livre', 'minha chave'],
    ['dígitos de menos', '1234567'],
    ['vazio', ''],
    ['só espaços', '   '],
  ])('returns null for %s', (_label, stored) => {
    expect(inferPixKeyType(stored)).toBeNull();
  });

  it('returns null for null and undefined', () => {
    expect(inferPixKeyType(null)).toBeNull();
    expect(inferPixKeyType(undefined)).toBeNull();
  });
});

describe('maskPixKey', () => {
  it('masks a CPF at every keystroke', () => {
    const steps: Array<[string, string]> = [
      ['5', '5'],
      ['529', '529'],
      ['5299', '529.9'],
      ['529982', '529.982'],
      ['5299822', '529.982.2'],
      ['529982247', '529.982.247'],
      ['5299822472', '529.982.247-2'],
      ['52998224725', '529.982.247-25'],
    ];
    steps.forEach(([typed, shown]) => expect(maskPixKey('cpf', typed)).toBe(shown));
  });

  it('cuts a CPF at 11 digits and ignores letters', () => {
    expect(maskPixKey('cpf', '5299822472599999')).toBe('529.982.247-25');
    expect(maskPixKey('cpf', 'abc529x')).toBe('529');
  });

  it('keeps a pasted CPF that already has its punctuation', () => {
    expect(maskPixKey('cpf', '529.982.247-25')).toBe('529.982.247-25');
  });

  it('masks a CNPJ at every keystroke', () => {
    const steps: Array<[string, string]> = [
      ['1', '1'],
      ['11', '11'],
      ['112', '11.2'],
      ['11222', '11.222'],
      ['112223', '11.222.3'],
      ['11222333', '11.222.333'],
      ['112223330', '11.222.333/0'],
      ['112223330001', '11.222.333/0001'],
      ['1122233300018', '11.222.333/0001-8'],
      ['11222333000181', '11.222.333/0001-81'],
    ];
    steps.forEach(([typed, shown]) => expect(maskPixKey('cnpj', typed)).toBe(shown));
  });

  it('cuts a CNPJ at 14 digits', () => {
    expect(maskPixKey('cnpj', '112223330001819999')).toBe('11.222.333/0001-81');
  });

  it('masks a phone like the WhatsApp field does', () => {
    expect(maskPixKey('phone', '7')).toBe('(7');
    expect(maskPixKey('phone', '71')).toBe('(71');
    expect(maskPixKey('phone', '719')).toBe('(71) 9');
    expect(maskPixKey('phone', '7199999')).toBe('(71) 99999');
    expect(maskPixKey('phone', '71999999999')).toBe('(71) 99999-9999');
  });

  it('takes the +55 of a pasted phone off before masking', () => {
    expect(maskPixKey('phone', '+5571999999999')).toBe('(71) 99999-9999');
    expect(maskPixKey('phone', '+55 (71) 99999-9999')).toBe('(71) 99999-9999');
    expect(maskPixKey('phone', '5571999999999')).toBe('(71) 99999-9999');
  });

  it('does not take 55 off a phone whose DDD is 55', () => {
    expect(maskPixKey('phone', '55')).toBe('(55');
    expect(maskPixKey('phone', '55999999999')).toBe('(55) 99999-9999');
  });

  it('leaves an e-mail and a random key exactly as typed, even with spaces and capitals', () => {
    expect(maskPixKey('email', ' Ana@Example.COM ')).toBe(' Ana@Example.COM ');
    expect(maskPixKey('random', UUID.toUpperCase())).toBe(UUID.toUpperCase());
  });
});

describe('toStoredPixKey', () => {
  it('keeps only the digits of a CPF and of a CNPJ', () => {
    expect(toStoredPixKey('cpf', '529.982.247-25')).toBe('52998224725');
    expect(toStoredPixKey('cnpj', '11.222.333/0001-81')).toBe('11222333000181');
  });

  it('puts +55 in front of the digits of a phone', () => {
    expect(toStoredPixKey('phone', '(71) 99999-9999')).toBe('+5571999999999');
  });

  it('lowercases and trims an e-mail and a random key', () => {
    expect(toStoredPixKey('email', '  Ana@Example.COM ')).toBe('ana@example.com');
    expect(toStoredPixKey('random', ` ${UUID.toUpperCase()} `)).toBe(UUID);
  });

  it('gives an empty string for an empty field, whatever the type', () => {
    (['cpf', 'cnpj', 'phone', 'email', 'random'] as PixKeyType[]).forEach((type) => {
      expect(toStoredPixKey(type, '')).toBe('');
      expect(toStoredPixKey(type, '   ')).toBe('');
    });
  });
});

describe('displayStoredPixKey', () => {
  it('masks a stored CPF and CNPJ', () => {
    expect(displayStoredPixKey('cpf', '52998224725')).toBe('529.982.247-25');
    expect(displayStoredPixKey('cnpj', '11222333000181')).toBe('11.222.333/0001-81');
  });

  it('takes the +55 off a stored phone before masking', () => {
    expect(displayStoredPixKey('phone', '+5571999999999')).toBe('(71) 99999-9999');
  });

  it('shows an e-mail and a random key as stored', () => {
    expect(displayStoredPixKey('email', 'ana@example.com')).toBe('ana@example.com');
    expect(displayStoredPixKey('random', UUID)).toBe(UUID);
  });
});

describe('round trip between the screen and the API', () => {
  const stored: Array<[PixKeyType, string]> = [
    ['cpf', '52998224725'],
    ['cnpj', '11222333000181'],
    ['phone', '+5571999999999'],
    ['email', 'ana@example.com'],
    ['random', UUID],
  ];

  it.each(stored)('stored → display → stored gives the same %s back', (type, key) => {
    expect(toStoredPixKey(type, displayStoredPixKey(type, key))).toBe(key);
  });

  it.each(stored)('the key the screen stores is recognized as the same type (%s)', (type, key) => {
    expect(inferPixKeyType(toStoredPixKey(type, displayStoredPixKey(type, key)))).toBe(type);
  });

  it('display → stored → display is stable for the masked forms', () => {
    const shown: Array<[PixKeyType, string]> = [
      ['cpf', '529.982.247-25'],
      ['cnpj', '11.222.333/0001-81'],
      ['phone', '(71) 99999-9999'],
    ];
    shown.forEach(([type, display]) => {
      expect(displayStoredPixKey(type, toStoredPixKey(type, display))).toBe(display);
    });
  });
});

describe('isCompletePixKey', () => {
  it('checks only the length of a CPF, with or without the mask', () => {
    expect(isCompletePixKey('cpf', '529.982.247-2')).toBe(false);
    expect(isCompletePixKey('cpf', '529.982.247-25')).toBe(true);
    expect(isCompletePixKey('cpf', '52998224725')).toBe(true);
    // Dígito verificador errado ainda é "completo": quem confere é o servidor.
    expect(isCompletePixKey('cpf', '529.982.247-26')).toBe(true);
  });

  it('checks only the length of a CNPJ', () => {
    expect(isCompletePixKey('cnpj', '11.222.333/0001-8')).toBe(false);
    expect(isCompletePixKey('cnpj', '11.222.333/0001-81')).toBe(true);
  });

  it('wants the 11 digits of a phone', () => {
    expect(isCompletePixKey('phone', '(71) 99999-999')).toBe(false);
    expect(isCompletePixKey('phone', '(71) 99999-9999')).toBe(true);
  });

  it('wants an @ in an e-mail', () => {
    expect(isCompletePixKey('email', 'ana')).toBe(false);
    expect(isCompletePixKey('email', 'ana@')).toBe(true);
    expect(isCompletePixKey('email', 'ana@example.com')).toBe(true);
  });

  it('wants the 36 characters of a random key', () => {
    expect(isCompletePixKey('random', UUID.slice(0, 35))).toBe(false);
    expect(isCompletePixKey('random', UUID)).toBe(true);
  });

  it('treats an empty field as not complete, whatever the type', () => {
    (['cpf', 'cnpj', 'phone', 'email', 'random'] as PixKeyType[]).forEach((type) => {
      expect(isCompletePixKey(type, '')).toBe(false);
    });
  });
});

describe("convertPixKeyText", () => {
  it.each([
    ["cpf", "cnpj", "529.982.247-25", "52.998.224/725"],
    ["cnpj", "phone", "52.998.224/725", "(52) 99822-4725"],
    ["phone", "cpf", "(71) 99999-9999", "719.999.999-99"],
    ["cpf", "phone", "529.982.247-25", "(52) 99822-4725"],
  ] as [PixKeyType, PixKeyType, string, string][])("keeps the digits when switching from %s to %s", (from, to, text, expected) => {
    expect(convertPixKeyText(from, to, text)).toBe(expected);
  });

  it("drops the digits that do not fit the new type", () => {
    expect(convertPixKeyText("cnpj", "cpf", "11.222.333/0001-81")).toBe("112.223.330-00");
  });

  it.each([
    ["cpf", "email"],
    ["phone", "random"],
    ["email", "cpf"],
    ["email", "random"],
    ["random", "email"],
    ["random", "cnpj"],
  ] as [PixKeyType, PixKeyType][])("clears the text when switching from %s to %s", (from, to) => {
    expect(convertPixKeyText(from, to, "529.982.247-25")).toBe("");
    expect(convertPixKeyText(from, to, "ana@pix.com")).toBe("");
  });

  it.each([
    ["71999999999", "phone", "(71) 99999-9999"],
    ["71999999999", "cpf", "719.999.999-99"],
    ["529.982.247-25", "cpf", "529.982.247-25"],
    ["+55 71 99999-9999", "phone", "(71) 99999-9999"],
    ["Ana@Pix.com", "email", "Ana@Pix.com"],
    ["minha chave", "cpf", ""],
  ] as [string, PixKeyType, string][])("masks the old text %j with the first type chosen (%s)", (text, to, expected) => {
    expect(convertPixKeyText(null, to, text)).toBe(expected);
  });

  it("gives an empty text for an empty text, whatever the types", () => {
    expect(convertPixKeyText(null, "cpf", "")).toBe("");
    expect(convertPixKeyText("cpf", "phone", "")).toBe("");
  });
});

describe("hasPixKey", () => {
  it("lets the flag from the API win, whatever the key says", () => {
    // A API omite a chave de quem escolheu esconder o contato, mas diz que ela existe.
    expect(hasPixKey({ has_pix: true, pix: null })).toBe(true);
    expect(hasPixKey({ has_pix: true })).toBe(true);
    expect(hasPixKey({ has_pix: true, pix: "" })).toBe(true);
    expect(hasPixKey({ has_pix: false, pix: "ana@pix.com" })).toBe(false);
    expect(hasPixKey({ has_pix: false })).toBe(false);
  });

  it("falls back to the key itself when the flag does not come", () => {
    // API antiga, resposta em cache e fixtures que só têm a chave continuam valendo.
    expect(hasPixKey({ pix: "ana@pix.com" })).toBe(true);
    expect(hasPixKey({ pix: null })).toBe(false);
    expect(hasPixKey({ pix: "" })).toBe(false);
    expect(hasPixKey({})).toBe(false);
  });

  it("is false when there is nobody to ask", () => {
    expect(hasPixKey(null)).toBe(false);
    expect(hasPixKey(undefined)).toBe(false);
  });

  it("accepts a whole API object, not only the two fields", () => {
    const creditor = { id: 7, name: "Ana", pix: null, has_pix: true };
    expect(hasPixKey(creditor)).toBe(true);
  });
});
