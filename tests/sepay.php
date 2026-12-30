<?php
/** Offline. Run with PHP 7.4+ and intl. */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit(1);
use App\Service\SePay;
require dirname(__DIR__) . '/coredaca/src/Service/SePay.php';
function expectSePay(bool $value, string $what): void {
    if (!$value) throw new RuntimeException($what);
}
$secret = bin2hex(random_bytes(32));
putenv('MEDUC_SEPAY_HMAC_KEY=' . $secret);
putenv('MEDUC_SEPAY_SCOPE=library');
$body = '{"id":123,"transferAmount":16000}';
$sign = static function ($t) use ($secret, $body) { return 'sha256=' . hash_hmac('sha256', $t . '.' . $body, $secret); };
$now = (string)time();
expectSePay(SePay::verify($body, $now, $sign($now), $secret), 'signed request');
expectSePay(!SePay::verify($body . ' ', $now, $sign($now), $secret), 'modified raw body');
expectSePay(!SePay::verify($body, $now, $sign($now), ''), 'missing key');
foreach ([-400, 400] as $offset) {
    $stale = (string)(time() + $offset);
    expectSePay(!SePay::verify($body, $stale, $sign($stale), $secret), 'timestamp');
}
foreach (['knowledge','exam_solution','book','shop','equipment','blouse','course','other','document_legacy'] as $kind) {
    expectSePay(!SePay::enabled($kind), 'incorrectly enabled: ' . $kind);
}
$contact = ['full_name'=>'Nguyễn Văn Đạt','phone'=>'+84 900 000 123'];
$code = 'DH2345678901';
foreach (['document'=>'T','quiz'=>'D'] as $kind=>$tag) {
    expectSePay(SePay::enabled($kind), 'scope: ' . $kind);
    $memo = SePay::memo($code,$kind,$contact);
    expectSePay($memo === "SEVQR $code $tag 0900000123 NGUYEN VAN DAT", 'transliteration and tag');
    $qr = SePay::vietQr(16000,$memo);
    expectSePay(strpos($qr, '00020101021238560010A0000007270126000697041501121098865290800208QRIBFTTA53037045405160005802VN') === 0, 'VietQR bank and amount');
    expectSePay(substr($qr,-strlen($memo)-8,-8) === $memo, 'VietQR purpose');
    foreach ([$memo, 'NAPAS.' . strtolower(str_replace(' ','',$memo)) . '.VND'] as $content) {
        expectSePay(SePay::reference(compact('content','code')) === compact('code','kind'), 'bank reference');
    }
    foreach ([$memo.' DH1234567890', str_replace(" $tag "," XX ",$memo),str_replace('SEVQR','',$memo),str_replace($code,$code.'1',$memo)] as $bad) {
        expectSePay(SePay::reference(['content'=>$bad]) === null, 'invalid or ambiguous code');
    }
    expectSePay(!SePay::reference(['content'=>$memo,'code'=>'DH1000000000']), 'different provider code');
}
$long = SePay::memo($code,'quiz',['phone'=>'0900000123','full_name'=>'Nguyễn Lê Hoàng Thị Thanh Trúc']);
expectSePay(strlen($long) <= 50 && substr($long,-10) === 'THANH TRUC','long student name');
echo "SePay scope, signatures, VietQR, transfer references OK\n";
