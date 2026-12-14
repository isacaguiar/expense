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

    /**
     * Percorre o código como EMV TLV (`id` de 2 caracteres + tamanho de 2 dígitos + valor) do começo ao fim e devolve
     * `[id => valor]`. Falha o teste se um tamanho não bater com o que sobra do código ou se o último campo não for o
     * `63` de 4 caracteres: é o que o banco confere antes de aceitar o código.
     *
     * @return array<string, string>
     */
    private function parseTlv(string $code): array
    {
        $fields = [];
        $pos = 0;
        $total = strlen($code);

        while ($pos < $total) {
            $this->assertLessThanOrEqual($total, $pos + 4, "campo cortado na posição {$pos}");

            $id = substr($code, $pos, 2);
            $lengthText = substr($code, $pos + 2, 2);
            $this->assertMatchesRegularExpression('/^\d{2}$/', $lengthText, "tamanho do campo {$id} não numérico");

            $length = (int) $lengthText;
            $this->assertLessThanOrEqual($total, $pos + 4 + $length, "o campo {$id} passa do fim do código");

            $fields[$id] = substr($code, $pos + 4, $length);
            $pos += 4 + $length;
        }

        // O PHP converte a chave `'63'` em inteiro, então o `array_key_last` precisa do cast.
        $this->assertSame('63', (string) array_key_last($fields), 'o último campo deve ser o 63 (CRC)');
        $this->assertMatchesRegularExpression('/^[0-9A-F]{4}$/', $fields['63']);

        return $fields;
    }

    private function payloadForKey(string $key): string
    {
        return (new PixPayload)
            ->setPixKey($key)
            ->setDescription('Pagamento via Pix')
            ->setMerchantName('Novemax')
            ->setMerchantCity('SAO PAULO')
            ->setAmount('10.00')
            ->setTxid('NOVEMAXC4CA42')
            ->getPayload();
    }

    /** @return array<string, array{int}> */
    public static function keysThatFitWithDescription(): array
    {
        return ['36 caracteres (UUID)' => [36], '56 caracteres (o limite)' => [56]];
    }

    /** @dataProvider keysThatFitWithDescription */
    public function test_key_that_fits_keeps_the_description_in_a_valid_code(int $length): void
    {
        $key = str_repeat('a', $length - 12).'@example.com';
        $this->assertSame($length, strlen($key));

        $merchant = $this->parseTlv($this->payloadForKey($key))['26'];

        // Dentro do 26: `00` (gui), `01` (chave) e `02` (descrição), nessa ordem e inteiros.
        $this->assertSame('0014br.gov.bcb.pix'.sprintf('01%02d', $length).$key.'0217Pagamento via Pix', $merchant);
        $this->assertLessThanOrEqual(99, strlen($merchant));
    }

    /** @return array<string, array{int}> */
    public static function keysThatOnlyFitWithoutDescription(): array
    {
        return ['57 caracteres' => [57], '70 caracteres' => [70], '77 caracteres (o limite)' => [77]];
    }

    /** @dataProvider keysThatOnlyFitWithoutDescription */
    public function test_key_that_does_not_fit_drops_the_description_and_the_code_stays_valid(int $length): void
    {
        $key = str_repeat('a', $length - 12).'@example.com';
        $this->assertSame($length, strlen($key));

        $merchant = $this->parseTlv($this->payloadForKey($key))['26'];

        $this->assertSame('0014br.gov.bcb.pix'.sprintf('01%02d', $length).$key, $merchant);
        $this->assertLessThanOrEqual(99, strlen($merchant));
    }

    public function test_key_above_the_field_limit_throws_instead_of_building_a_malformed_code(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->payloadForKey(str_repeat('a', 66).'@example.com'); // 78 caracteres
    }

    public function test_short_key_code_is_unchanged(): void
    {
        // Valor fixo: chave curta, com descrição, `txid` NOVEMAXC4CA42. Garante que a omissão só vale para chave grande.
        $this->assertSame(
            '00020101021226640014br.gov.bcb.pix0121chave-pix@example.com0217Pagamento via Pix520400005303986540510.005802BR5907NOVEMAX6009SAO PAULO62170513NOVEMAXC4CA42630405FB',
            $this->payload('NOVEMAXC4CA42')
        );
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
