<?php
declare(strict_types=1);
namespace App\Service;

/** Configuration, VietQR payload and signed SePay JSON. No client supplies bank details. */
final class SePay
{
    public const ACCOUNT = '109886529080';
    public const HOLDER = 'HO KINH DOANH NHA SACH MEDUCBOOK';
    private const TAGS = ['document'=>'T', 'quiz'=>'D'];
    public const CODE = '/^DH[1-9][0-9]{9}$/D';

    public static function config(): array
    {
        static $config;
        if ($config !== null) return $config;
        $file = defined('SOURCE_DOMAIN') ? dirname(rtrim(SOURCE_DOMAIN, '/')) . '/meduc-private/sepay.json' : '';
        $options = is_file($file) ? json_decode((string)file_get_contents($file), true) : [];
        $key = (string)(getenv('MEDUC_SEPAY_HMAC_KEY') ?: ($options['hmac_key'] ?? ''));
        $scope = getenv('MEDUC_SEPAY_SCOPE') ?: ($options['scope'] ?? '');
        return $config = [
            'key' => strlen($key) >= 32 ? $key : '',
            'scope' => strlen($key) >= 32 ? $scope : '',
        ];
    }

    public static function enabled(string $kind): bool
    {
        return isset(self::TAGS[$kind]) && self::config()['scope'] === 'library';
    }

    public static function verify(string $body, string $timestamp, string $signature, string $secret): bool
    {
        if (strlen($secret) < 32 || !preg_match('/^[0-9]{10}$/D', $timestamp) || abs(time() - (int)$timestamp) > 300) return false;
        $expected = 'sha256=' . hash_hmac('sha256', $timestamp . '.' . $body, $secret);
        return hash_equals($expected, $signature);
    }

    public static function memo(string $code, string $kind, array $contact): string
    {
        if (!isset(self::TAGS[$kind]) || !preg_match(self::CODE, $code)) throw new \InvalidArgumentException('Mã thanh toán không hợp lệ.');
        $phone = preg_replace('/\D/', '', (string)($contact['phone'] ?? ''));
        $phone = preg_replace('/^84(?=\d{9,10}$)/', '0', $phone);
        $name = strtr((string)($contact['full_name'] ?? ''), ['Đ'=>'D', 'đ'=>'d']);
        $name = \Normalizer::normalize($name, \Normalizer::FORM_D);
        $name = preg_replace('/\p{Mn}+/u', '', (string)$name);
        $name = trim(preg_replace('/[^A-Z]+/', ' ', strtoupper($name)));
        // The tag separates the 10-digit reference from the phone even if the bank strips spaces.
        $prefix = 'SEVQR ' . $code . ' ' . self::TAGS[$kind];
        if (preg_match('/^\d{8,15}$/D', $phone)) $prefix .= ' ' . $phone;
        $limit = 49 - strlen($prefix);
        while (strlen($name) > $limit && strpos($name, ' ') !== false) {
            $name = substr($name, strpos($name, ' ') + 1);
        }
        return rtrim($prefix . ' ' . substr($name, 0, $limit));
    }

    /** NAPAS QRIBFTTA transfer to the same VietinBank account as the supplied static QR. */
    public static function vietQr(int $amount, string $memo): string
    {
        if ($amount < 1 || $amount > 999999999999 || !preg_match('/^[A-Z0-9 ]{1,50}$/D', $memo)) {
            throw new \InvalidArgumentException('Số tiền hoặc nội dung QR không hợp lệ.');
        }
        $tag = static function (string $id, string $value): string {
            return $id . sprintf('%02d', strlen($value)) . $value;
        };
        $bank = $tag('00', '970415') . $tag('01', self::ACCOUNT);
        $merchant = $tag('00', 'A000000727') . $tag('01', $bank) . $tag('02', 'QRIBFTTA');
        $payload = '000201010212' . $tag('38', $merchant) . '5303704' . $tag('54', (string)$amount)
            . '5802VN' . $tag('62', $tag('08', $memo)) . '6304';
        $crc = 0xffff;
        foreach (str_split($payload) as $char) {
            $crc ^= ord($char) << 8;
            for ($i = 0; $i < 8; ++$i) {
                $crc = (($crc << 1) ^ (($crc & 0x8000) ? 0x1021 : 0)) & 0xffff;
            }
        }
        return $payload . sprintf('%04X', $crc);
    }

    /** Banks may add narrative text or strip spaces. A second reference makes a transfer ambiguous. */
    public static function reference(array $event): ?array
    {
        if (!is_string($event['content'] ?? null)) return null;
        $text = strtoupper($event['content']);
        if (preg_match_all('/DH\s*[0-9]+/', $text) !== 1
            || !preg_match('/SEVQR\s*(DH[1-9][0-9]{9})\s*([TD])(?![A-Z])/', $text, $match)) return null;
        $code = $match[1];
        if (isset($event['code']) && $event['code'] !== '' && $event['code'] !== $code) return null;
        return ['code'=>$code, 'kind'=>array_search($match[2], self::TAGS, true)];
    }
}
