<?php
/** Integration test for a dedicated local MariaDB schema, with Cake bootstrapped by auto_prepend_file. */
declare(strict_types=1);
use App\Service\CheckoutContact;
use App\Service\CommerceNotifications;
use App\Service\CommercePurchases;
use App\Service\CoursePricing;
use App\Service\DocumentCredits;
use App\Service\SePay;
use App\Service\SePayCheckout;
use Cake\Controller\Controller;

if (PHP_SAPI !== 'cli' || !class_exists(CommercePurchases::class)) exit(1);
$db = CommercePurchases::db();
if (!preg_match('/^meduc_offers_preview_sepay[a-z0-9]*$/D', $db->execute('SELECT DATABASE()')->fetchColumn(0))
    || !in_array($db->config()['host'], ['localhost','127.0.0.1','meduc-release-qa-db'], true)) {
    throw new RuntimeException('Only run on a dedicated local QA database.');
}
putenv('MEDUC_SEPAY_HMAC_KEY=' . bin2hex(random_bytes(32)));
putenv('MEDUC_SEPAY_SCOPE=library');
function checkSettlement($ok, string $label): void {
    if (!$ok) throw new RuntimeException($label);
}
function rejectedCheckout(callable $fn): void {
    try { $fn(); } catch (InvalidArgumentException $e) { return; }
    throw new RuntimeException('Expected invalid checkout');
}
if (!$db->execute('SELECT id FROM customers WHERE id=771')->fetch()) {
    $fixture = <<<'SQL'
INSERT IGNORE INTO customers(id,phone,email,full_name,status,deleted) VALUES (771,'0900000123','test@example.org','Nguyễn Văn Đạt',1,0),(772,'0900000123','other@example.org','Nguyễn Văn Nam',1,0);
INSERT IGNORE INTO course_price_lists(id,course_type,status,name,slug,created,updated) VALUES(1,'quiz',1,'Đề thi','qa-quiz',1,1),(2,'document',1,'Lượt tải','qa-tl',1,1),(3,'knowledge',1,'Khoá học','qa-kh',1,1);
INSERT IGNORE INTO course_price_packages(id,price_list_id,name,course_count,price,sale_price,duration_months,credit_count,created,updated) VALUES(11,1,'1 tháng',1,20000,16000,1,0,1,1),(12,2,'5 lượt tải',0,100000,40000,null,5,1,1),(13,3,'36 tháng',1,4000000,3000000,36,0,1,1);
INSERT IGNORE INTO products(id,course_price_list_id,course_kind,status,draft,deleted) VALUES(101,1,'quiz',1,0,0),(102,2,NULL,0,1,0),(103,3,'knowledge',1,0,0);
INSERT IGNORE INTO products_content(product_id,name,lang) VALUES(101,'Trắc nghiệm Hóa','vi'),(102,'Tài liệu','vi'),(103,'Hóa','vi');
INSERT IGNORE INTO products_item(id,product_id,code,status,deleted) VALUES(201,101,'TESTTN',1,0),(202,102,'MEDUC_DOCUMENT_DOWNLOAD',1,0),(203,103,'TESTKH',1,0);
SQL;
    foreach (explode(';', $fixture) as $statement) {
        if (trim($statement) !== '') $db->execute($statement);
    }
}
$admin = 'admin@example.org';
\Cake\Cache\Cache::write(SETTING . '_all', ['email' => ['email_administrator' => $admin]]);
$mailBase = (int)$db->execute('SELECT MAX(id) FROM commerce_notifications')->fetchColumn(0);
$outbox = static function () use ($db, $mailBase) {
    return $db->execute('SELECT * FROM commerce_notifications WHERE id>? ORDER BY id', [$mailBase])->fetchAll('assoc');
};
$controller = new Controller();
$order = static function ($fields) use ($controller) {
    return $controller->loadComponent('Admin.Order')->saveOrder($fields);
};
$save = static function ($fields, $id = null) use ($controller) {
    return $controller->loadComponent('Admin.Payment')->savePayment($fields, $id);
};
$service = new SePayCheckout($order, $save);
$who = CheckoutContact::customer(771);
$prepare = static function (int $plan, int $amount, string $ref = '', array $add = []) use ($who) {
    $ref = $ref ?: 'ORD' . strtoupper(bin2hex(random_bytes(8)));
    $data = $add + ['source'=>'package','reference'=>$ref,'expected'=>$amount,
        'voucher_expected_amount'=>(string)$amount, 'voucher_codes'=>'[]'];
    $selection = ['customer_id'=>771, 'package_id'=>$plan, 'course_ids'=>$plan===12 ? [] : [$plan===11 ? 101 : 103]];
    return SePayCheckout::prepare($who, $data, ['selection'=>$selection, 'reference'=>$ref]);
};
$event = static function ($qr) {
    return ['id'=>random_int(10000000,99999999),'gateway'=>'VietinBank','accountNumber'=>SePay::ACCOUNT,'transferType'=>'in',
        'content'=>'FT ' . $qr['memo'], 'code'=>$qr['code'], 'transferAmount'=>$qr['amount']];
};
$count = static function (string $table) use ($db) {return (int)$db->execute("SELECT COUNT(*) FROM $table")->fetchColumn(0);};
$oldCount = $count('orders');
$oldPayments = $count('payments');
$credits = DocumentCredits::balance(771);
rejectedCheckout(static function () use ($prepare) { $prepare(13, 3000000); });
rejectedCheckout(static function () use ($prepare) { $prepare(11, 100); });
rejectedCheckout(static function () use ($who) { SePayCheckout::prepare($who, ['source'=>'shop']); });
$q = $prepare(11,16000);
checkSettlement($q === $prepare(11,16000,$q['order_code']), 'same quote should reuse the QR');
rejectedCheckout(static function () use ($q) { SePayCheckout::status($q['code'],772); });
rejectedCheckout(static function () use ($q,$service) { $service->report($q['code'],772); });
$old = $event($q);
$q = $prepare(11,16000,$q['order_code'],['phone'=>'0900000567']);
checkSettlement($service->receive($old)['result'] === 'unknown_code', 'superseded QR');
foreach ([['transferType'=>'out'],['accountNumber'=>'000'],['gateway'=>'Bank'],['id'=>0],['transferAmount'=>0]] as $invalid) {
    checkSettlement($service->receive($invalid + $event($q))['result'] === 'ignored', 'incorrect bank event');
}
checkSettlement($service->receive(['transferAmount'=>15999]+$event($q))['result'] === 'wrong_amount', 'amount');
checkSettlement($service->receive(['content'=>str_replace(' D ',' T ',$q['memo'])]+$event($q))['result'] === 'wrong_kind', 'product tag');
checkSettlement($count('orders') === $oldCount && $count('payments') === $oldPayments, 'no charge on preview or mismatch');
checkSettlement(!$outbox(), 'no notification for rejected transfers');
$ok = $event($q);
$settled = $service->receive($ok);
checkSettlement($settled['result'] === 'settled' && SePayCheckout::status($q['code'],771)['state'] === 'paid', 'payment with browser closed');
checkSettlement($service->receive($ok)['result'] === 'duplicate', 'webhook retry');
checkSettlement($service->receive($event($q))['result'] === 'review', 'second deposit');
checkSettlement($service->report($q['code'],771)['state'] === 'paid', 'manual after paid');
checkSettlement($count('payments') === $oldPayments+1 && $count('orders') === $oldCount+1, 'single receipt');
CommerceNotifications::sepaySettled((int)$settled['order_id']);
$queued = $outbox();
checkSettlement(count($queued) === 1 && $queued[0]['recipient'] === $admin && $queued[0]['status'] === 'pending',
    'exactly one queued admin receipt, including after replay');
foreach ([$q['code'], $q['order_code'], (string)$ok['id'], 'Trắc nghiệm Hóa', '16.000đ'] as $needle) {
    checkSettlement(strpos($queued[0]['html'], $needle) !== false, 'missing payment detail ' . $needle);
}
checkSettlement(strpos($queued[0]['html'], '/duyet-thanh-toan/') === false, 'no manual approval link in a receipt');
checkSettlement(SePayCheckout::invoiceUrl($q['order_code'],771,11) === '/order/checkout?code='.$q['order_code'], 'reload paid');
checkSettlement(!SePayCheckout::invoiceUrl($q['order_code'],772,11), 'invoice owner');
checkSettlement($db->execute('SELECT expires_at FROM course_enrollments WHERE customer_id=771 AND product_id=101 AND status=1')->fetchColumn(0)>time(), 'exam access');

$doc = $prepare(12,40000);
$receipt = $service->report($doc['code'],771);
checkSettlement($receipt['state'] === 'reported' && DocumentCredits::balance(771)===$credits, 'manual report grants nothing');
CommerceNotifications::sepaySettled((int)$receipt['order_id']);
checkSettlement(count($outbox()) === 1, 'a manual report is not a SePay settlement');
checkSettlement($prepare(12,40000,$doc['order_code'])['code']===$doc['code'], 'reload pending');
checkSettlement($service->receive($event($doc))['result'] === 'settled', 'manual before webhook');
checkSettlement(DocumentCredits::balance(771)===$credits+5 && $count('payments')===$oldPayments+2, 'five credits, pending receipt reused');
checkSettlement(count($outbox()) === 2 && strpos($outbox()[1]['html'], '5 lượt') !== false, 'credit package receipt');
checkSettlement(strpos(SePayCheckout::invoiceUrl($doc['order_code'],771,12),'/document-download/payment/')===0, 'reload credit invoice');

$draft = CommercePurchases::create($who,CoursePricing::quote(12,[]),$order);
$fields = ['source'=>'order','code'=>$draft['order_code'],'expected'=>40000];
$direct = SePayCheckout::prepare($who,$fields);
$retry = $event($direct);
$fail = new SePayCheckout($order,static function () { throw new RuntimeException('QA transient failure'); });
try { $fail->receive($retry); throw new RuntimeException('Expected payment failure'); }
catch (RuntimeException $e) { if ($e->getMessage() !== 'QA transient failure') throw $e; }
checkSettlement(DocumentCredits::balance(771)===$credits+5, 'failed approval rolls back');
checkSettlement(count($outbox()) === 2, 'no admin receipt on rollback');
checkSettlement($service->receive($retry)['result']==='settled' && DocumentCredits::balance(771)===$credits+10,'existing invoice and safe retry');
$cancelled = $prepare(11,16000);
$id = $service->report($cancelled['code'],771)['order_id'];
$db->update('orders',['status'=>CANCEL],['id'=>$id]);
checkSettlement($service->receive($event($cancelled))['result']==='review','cancelled order');
$db->execute("INSERT IGNORE INTO voucher_campaigns(kind,name,code,scope,discount_type,discount_value,starts_at,active)
    VALUES ('common','QA','TNQA','quiz','fixed',1000,1,1)");
$uses = $count('voucher_uses');
$before = $prepare(11,16000);
$after = $prepare(11,15000,$before['order_code'],['voucher_codes'=>'["TNQA"]']);
checkSettlement($after['code'] !== $before['code'] && $after['amount'] === 15000, 'voucher changes QR');
checkSettlement($service->receive($event($before))['result'] === 'unknown_code' && $count('voucher_uses') === $uses, 'stale voucher quote');
$deposit = $event($after);
checkSettlement($service->receive($deposit)['result'] === 'settled' && $service->receive($deposit)['result'] === 'duplicate'
    && $count('voucher_uses') === $uses+1, 'discounted charge uses the voucher once');
checkSettlement(count($outbox()) === 4, 'one receipt per settlement only');

// No external delivery. Exercise buyer mail, first-use deduplication and recovery of a failed send.
$messages = [];
$send = static function ($mail) use (&$messages) {
    $messages[] = $mail;
    return [CODE => SUCCESS, DATA => ['provider_id' => 'qa-' . count($messages)]];
};
CommerceNotifications::purchase((int)$settled['order_id'], 'approved', $send);
CommerceNotifications::purchase((int)$settled['order_id'], 'approved', $send);
checkSettlement(count($messages) === 1 && $messages[0]['to_email'] === $who['email'], 'buyer receipt still sent once');
$use = ['id' => $ok['id'], 'credit_use' => true, 'document_title' => 'QA Doc', 'file_name' => 'qa.pdf'];
CommerceNotifications::download($use, $who + ['code' => 'QA']);
CommerceNotifications::download($use, $who + ['code' => 'QA']);
checkSettlement(count($outbox()) === 6, 'one download notice per use');
$download = $outbox()[5];
$past = time() - 30 * 86400;
$db->insert('commerce_notifications', [
    'dedupe_key' => hash('sha256', 'expired-' . $ok['id']), 'recipient' => $admin,
    'subject' => 'Expired approval', 'html' => 'expired', 'status' => 'failed', 'attempts' => 1,
    'created_at' => $past, 'updated_at' => $past,
]);
$failOnce = static function ($mail) use ($send) {
    if (strpos($mail['content'], 'qa.pdf') !== false) throw new RuntimeException('offline');
    return $send($mail);
};
CommerceNotifications::retry($failOnce);
checkSettlement($outbox()[5]['status'] === 'failed' && (int)$outbox()[5]['attempts'] === 1, 'failed download mail recorded');
CommerceNotifications::retry($send);
checkSettlement($outbox()[5]['status'] === 'failed', 'no instant retry');
$db->update('commerce_notifications', ['updated_at' => time() - 125], ['id' => $download['id']]);
CommerceNotifications::retry($send);
CommerceNotifications::retry($send);
checkSettlement($outbox()[5]['status'] === 'sent' && (int)$outbox()[5]['attempts'] === 2, 'download recovered exactly once');
checkSettlement($outbox()[6]['status'] === 'failed' && (int)$outbox()[6]['attempts'] === 1, 'expired approval left untouched');
foreach (array_slice($outbox(), 0, 6) as $index => $mail) {
    checkSettlement($mail['status'] === 'sent' && $mail['provider_id'] && $mail['recipient'] === ($index === 4 ? $who['email'] : $admin),
        'correct recipient and provider id');
}
echo "SePay QA passed: scope, checkout, retries, credits, admin and buyer receipts, download outbox\n";
