<?php

namespace App\Support;

/**
 * Builds a KHQR (Bakong, EMVCo merchant-presented QR) payload string for a dynamic payment.
 * The browser turns the string into a QR image. Confirming that money arrived needs the Bakong / bank API
 * (merchant credentials), so until that is connected staff confirm the payment by hand.
 */
class Khqr
{
    private static function tlv(string $tag, string $value): string
    {
        return $tag.str_pad((string) strlen($value), 2, '0', STR_PAD_LEFT).$value;
    }

    public static function payload(float $amount, string $billNo, string $currency = 'USD'): string
    {
        $account = (string) Settings::get('khqr_account_id', 'shop@bank');
        $s = self::tlv('00', '01')
            .self::tlv('01', '12')                                                   // dynamic QR (has an amount)
            .self::tlv('29', self::tlv('00', mb_strimwidth($account, 0, 32)))         // individual Bakong account
            .self::tlv('52', '5999')                                                 // merchant category: misc. retail
            .self::tlv('53', $currency === 'KHR' ? '116' : '840')
            .self::tlv('54', $currency === 'KHR' ? (string) (int) round($amount) : number_format($amount, 2, '.', ''))
            .self::tlv('58', 'KH')
            .self::tlv('59', mb_strimwidth(preg_replace('/[^A-Za-z0-9 .&-]/', '', (string) Settings::get('khqr_merchant_name', 'Shop')), 0, 25))
            .self::tlv('60', mb_strimwidth((string) Settings::get('khqr_city', 'Phnom Penh'), 0, 15))
            .self::tlv('62', self::tlv('01', mb_strimwidth($billNo, 0, 25)))
            .self::tlv('99', self::tlv('00', (string) (now()->getTimestamp() * 1000)))
            .'6304';

        return $s.self::crc16($s);
    }

    /** CRC-16/CCITT-FALSE, as required by EMVCo */
    public static function crc16(string $data): string
    {
        $crc = 0xFFFF;
        for ($i = 0, $n = strlen($data); $i < $n; $i++) {
            $crc ^= ord($data[$i]) << 8;
            for ($b = 0; $b < 8; $b++) {
                $crc = ($crc & 0x8000) ? (($crc << 1) ^ 0x1021) & 0xFFFF : ($crc << 1) & 0xFFFF;
            }
        }

        return strtoupper(str_pad(dechex($crc), 4, '0', STR_PAD_LEFT));
    }
}
