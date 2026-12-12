<?php

namespace App\Helpers;

class PixPayload
{
    /** Maior valor do campo `26` (Merchant Account Information): o tamanho de um campo EMV tem 2 dígitos. */
    private const MAX_MERCHANT_ACCOUNT_INFO_LENGTH = 99;

    private string $pixKey;

    private ?string $description = null;

    private string $merchantName = 'NOVEMAX';

    private string $merchantCity = 'SAO PAULO';

    private ?string $amount = null;

    private string $txid = 'NOVEMAX123';

    public function setPixKey(string $key): self
    {
        $this->pixKey = $key;

        return $this;
    }

    public function setDescription(?string $desc): self
    {
        $this->description = $desc;

        return $this;
    }

    public function setMerchantName(string $name): self
    {
        $this->merchantName = strtoupper($name);

        return $this;
    }

    public function setMerchantCity(string $city): self
    {
        $this->merchantCity = strtoupper($city);

        return $this;
    }

    public function setAmount(string $amount): self
    {
        $this->amount = number_format($amount, 2, '.', '');

        return $this;
    }

    public function setTxid(string $txid): self
    {
        $this->txid = $txid;

        return $this;
    }

    private function formatField(string $id, string $value): string
    {
        $len = str_pad(strlen($value), 2, '0', STR_PAD_LEFT);

        return $id.$len.$value;
    }

    public function getPayload(): string
    {
        $gui = $this->formatField('00', 'br.gov.bcb.pix');
        $key = $this->formatField('01', $this->pixKey);
        $desc = $this->description ? $this->formatField('02', $this->description) : '';

        // O tamanho de um campo EMV tem 2 dígitos, então o 26 (gui + chave + descrição) cabe no máximo 99. Chave de
        // até 56 caracteres leva a descrição; de 57 a 77 só cabe sem ela (a descrição é opcional); acima disso não há
        // código válido. A mensagem não cita a chave, que é dado pessoal.
        if (strlen($gui.$key.$desc) > self::MAX_MERCHANT_ACCOUNT_INFO_LENGTH) {
            $desc = '';
        }
        if (strlen($gui.$key) > self::MAX_MERCHANT_ACCOUNT_INFO_LENGTH) {
            throw new \InvalidArgumentException('A chave Pix não cabe no campo 26 do código Pix.');
        }

        $merchantAccountInfo = $this->formatField('26', $gui.$key.$desc);

        $payload = [
            $this->formatField('00', '01'),                  // Payload Format Indicator
            $this->formatField('01', '12'),                  // Point of Initiation Method (static)
            $merchantAccountInfo,
            $this->formatField('52', '0000'),                // Merchant category code
            $this->formatField('53', '986'),                 // Currency (BRL)
            $this->amount ? $this->formatField('54', $this->amount) : '',
            $this->formatField('58', 'BR'),                  // Country
            $this->formatField('59', $this->merchantName),   // Merchant name
            $this->formatField('60', $this->merchantCity),   // Merchant city
            $this->formatField('62', $this->formatField('05', $this->txid)), // TXID
        ];

        $fullPayload = implode('', $payload);
        $crc = $this->formatField('63', strtoupper($this->crc16($fullPayload.'6304')));

        return $fullPayload.$crc;
    }

    private function crc16(string $payload): string
    {
        $polynomial = 0x1021;
        $result = 0xFFFF;

        for ($i = 0; $i < strlen($payload); $i++) {
            $result ^= (ord($payload[$i]) << 8);
            for ($j = 0; $j < 8; $j++) {
                if (($result << 1) & 0x10000) {
                    $result = (($result << 1) ^ $polynomial) & 0xFFFF;
                } else {
                    $result = ($result << 1) & 0xFFFF;
                }
            }
        }

        // Sempre 4 caracteres: `dechex` não completa com zeros, e um CRC abaixo de 0x1000 saía com 3 ou menos
        // (`6303` + `5FB`), código que o banco recusa (feature 20261211-chave-pix-tipada-e-crc, TASK-750).
        return str_pad(strtoupper(dechex($result)), 4, '0', STR_PAD_LEFT);
    }
}
