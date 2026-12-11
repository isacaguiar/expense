<?php

namespace Tests\Unit;

use App\Helpers\PixPayload;
use PHPUnit\Framework\TestCase;

/**
 * O campo `63` (CRC) do código Pix tem sempre 4 caracteres hexadecimais. `dechex` não completa com zeros, então um
 * CRC abaixo de `0x1000` saía com 3 caracteres ou menos (`6303` + `5FB` em vez de `6304` + `05FB`) e o banco recusava
 * o código: 1 em cada 16 (feature 20261211-chave-pix-tipada-e-crc, TASK-750).
 */
class PixPayloadTest extends TestCase
{
    private function payload(string $txid): string
    {
        return (new PixPayload)
            ->setPixKey('chave-pix@example.com')
            ->setDescription('Pagamento via Pix')
            ->setMerchantName('Novemax')
            ->setMerchantCity('SAO PAULO')
            ->setAmount('10.00')
            ->setTxid($txid)
            ->getPayload();
    }

    public function test_crc_below_0x1000_is_padded_with_a_leading_zero_to_four_characters(): void
    {
        // Com o `crc16` de antes, este `txid` dava o CRC `5FB` (3 caracteres) e o código terminava em `63035FB`.
        // `05FB` é o valor certo: conferido à parte com um CRC-16/CCITT-FALSE independente (poly 0x1021, init 0xFFFF).
        $code = $this->payload('NOVEMAXC4CA42');

        $this->assertSame('630405FB', substr($code, -8));
    }

    public function test_every_generated_code_ends_with_a_four_character_crc(): void
    {
        $invalid = [];

        // `txid` derivado do índice (e não de `uniqid`) para o teste ser determinístico: cerca de 1 em 16 cairia no
        // caso do CRC curto, então 2.000 códigos garantem dezenas deles.
        for ($i = 0; $i < 2000; $i++) {
            $code = $this->payload('NOVEMAX'.strtoupper(substr(md5((string) $i), 0, 6)));

            if (preg_match('/6304[0-9A-F]{4}$/', $code) !== 1) {
                $invalid[] = $i;
            }
        }

        $this->assertSame([], $invalid, 'índices cujo código não termina em 6304 + 4 caracteres hexadecimais');
    }
}
