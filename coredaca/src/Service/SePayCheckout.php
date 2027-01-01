<?php
declare(strict_types=1);
namespace App\Service;

use InvalidArgumentException;
use RuntimeException;

/**
 * Persist only the selection needed to rebuild a checkout. Opening a QR must
 * not place an order, reserve stock, grant access or consume a personal code.
 */
final class SePayCheckout
{
    private const DRAFT_LIFETIME = 7 * 86400;
    private $saveOrder;
    private $savePayment;

    public function __construct(callable $saveOrder, callable $savePayment)
    {
        $this->saveOrder = $saveOrder;
        $this->savePayment = $savePayment;
    }

    private static function requireValid(bool $ok): void
    {
        if (!$ok) throw new InvalidArgumentException('Đơn đã thay đổi hoặc không còn chờ chuyển khoản. Vui lòng kiểm tra lại.');
    }

    private static function eligible(array $purchase, int $owner): bool
    {
        return (int)$purchase['customer_id'] === $owner && (int)$purchase['order_customer'] === $owner
            && empty($purchase['order_deleted']) && (float)$purchase['amount'] === (float)$purchase['order_total']
            && SePay::enabled($purchase['kind'])
            && in_array($purchase['order_status'], [DRAFT, NEW_ORDER], true);
    }

    /** Reloading a paid or reported checkout must not quote a fresh charge after the voucher was consumed. */
    public static function invoiceUrl(string $reference, int $customer, int $package): ?string
    {
        if (!preg_match('/^ORD[A-F0-9]{16}$/D', $reference)) return null;
        $row = CommercePurchases::db()->execute(
            'SELECT order_id FROM sepay_checkouts WHERE order_code=? AND current_code=1 AND customer_id=?',
            [$reference, $customer]
        )->fetch('assoc');
        if (empty($row['order_id'])) return null;
        $order = CommercePurchases::get((int)$row['order_id']);
        if (!$order || !self::eligible($order, $customer) || $order['order_code'] !== $reference
            || (int)$order['package_id'] !== $package || (!$order['reported_at'] && !self::paid($order))) return null;
        return $order['kind'] === 'document' ? '/document-download/payment/' . $order['public_code']
            : '/order/checkout?code=' . rawurlencode($reference);
    }

    /** A package's reference and item ids come from the authenticated session only. */
    public static function prepare(array $customer, array $data, ?array $registration = null): array
    {
        $owner = (int)$customer['id'];
        self::requireValid($owner > 0 && (int)$customer['status'] === 1);
        $source = $data['source'] ?? '';
        $fields = Vouchers::checkoutInput($data);
        foreach ($fields as $value) self::requireValid(is_string($value) && strlen($value) <= 512);
        foreach (['full_name', 'phone', 'code'] as $field) {
            if (isset($data[$field])) self::requireValid(is_string($data[$field]));
        }
        $orderId = null;
        if ($source === 'package') {
            $selection = $registration['selection'] ?? [];
            self::requireValid(($selection['customer_id'] ?? 0) === $owner);
            $ref = $registration['reference'];
            $quote = CoursePricing::quote($selection['package_id'], $selection['course_ids']);
            $kind = $quote['package']['course_type'];
            self::requireValid(SePay::enabled($kind) && ($data['reference'] ?? '') === $ref && isset($fields['voucher_expected_amount']));
            $contact = CheckoutContact::validate($data, $customer);
            $amount = Vouchers::confirm($customer, $kind, (int)$quote['amount'], $fields, ProductOffers::packageLines($quote))['total'];
            $fields += ['package_id'=>$selection['package_id'], 'course_ids'=>$selection['course_ids']];
        } elseif ($source === 'order') {
            $ref = $data['code'] ?? '';
            $orderId = self::existingId($ref);
            $purchase = $orderId ? CommercePurchases::get($orderId) : null;
            self::requireValid($purchase && $purchase['order_code'] === $ref && self::eligible($purchase, $owner));
            if (self::paid($purchase)) return self::state($purchase);
            $kind = $purchase['kind'];
            $amount = (int)$purchase['order_total'];
            self::requireValid(!$purchase['approved_at'] && (float)$purchase['confirmed'] === 0.0
                && (float)$purchase['order_total'] === (float)$amount);
            $contact = CheckoutContact::validate($purchase['reported_at'] ? $purchase : $data, $customer);
            $fields = [];
        } else {
            throw new InvalidArgumentException('Phiên thanh toán không hợp lệ.');
        }
        self::requireValid(SePay::enabled($kind) && $amount > 0 && $amount === filter_var($data['expected'] ?? null, FILTER_VALIDATE_INT));
        unset($contact['email']);
        $fields = ['contact'=>$contact] + $fields;
        $json = json_encode($fields, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        self::requireValid(strlen($json) < 60000);
        $db = CommercePurchases::db();
        // Retire abandoned drafts in small batches and discard the temporary contact data.
        $db->execute('UPDATE sepay_checkouts SET current_code=NULL,selection_json=NULL
            WHERE created_at<? AND selection_json IS NOT NULL ORDER BY created_at LIMIT 25', [time()-self::DRAFT_LIFETIME]);
        return $db->transactional(static function () use ($db, $ref, $owner, $amount, $kind, $orderId, $json, $contact) {
            $current = $db->execute('SELECT * FROM sepay_checkouts WHERE order_code=? AND current_code=1 FOR UPDATE', [$ref])->fetch('assoc');
            if ($current) self::requireValid((int)$current['customer_id'] === $owner);
            $existing = self::existingId($ref);
            if ($existing) {
                self::requireValid($existing === $orderId || $existing === (int)($current['order_id'] ?? 0));
                $purchase = CommercePurchases::get($existing);
                self::requireValid($purchase && self::eligible($purchase, $owner));
                if (self::paid($purchase)) return self::state($purchase);
                if ($purchase['reported_at']) return self::state($purchase) + ['code'=>$current['code'] ?? null];
            }
            $same = $current && (int)$current['created_at'] >= time()-self::DRAFT_LIFETIME
                && $current['selection_json'] === $json && (int)$current['amount'] === $amount
                && $current['kind'] === $kind && (int)$current['order_id'] === (int)$orderId;
            if ($same) {
                $code = $current['code'];
            } else {
                // Never let an obsolete QR confirm a changed cart, including two carts of equal value.
                if ($current) $db->update('sepay_checkouts', ['current_code'=>null, 'selection_json'=>null], ['code'=>$current['code']]);
                $code = 'DH' . random_int(1000000000, 9999999999);
                $db->insert('sepay_checkouts', [
                    'code'=>$code, 'order_code'=>$ref, 'customer_id'=>$owner, 'amount'=>$amount, 'kind'=>$kind,
                    'order_id'=>$orderId, 'selection_json'=>$json, 'created_at'=>time(),
                ]);
            }
            $memo = SePay::memo($code, $kind, $contact);
            return ['state'=>'waiting', 'code'=>$code, 'order_code'=>$ref, 'memo'=>$memo, 'amount'=>$amount, 'qr'=>SePay::vietQr($amount, $memo)];
        });
    }

    private static function existingId(string $ref): ?int
    {
        self::requireValid(preg_match('/^[A-Za-z0-9]{4,50}$/D', $ref) === 1);
        $rows = CommercePurchases::db()->execute('SELECT id FROM orders WHERE code=? LIMIT 2', [$ref])->fetchAll('assoc');
        self::requireValid(count($rows) <= 1);
        return $rows ? (int)$rows[0]['id'] : null;
    }

    private static function paid(array $purchase): bool
    {
        return !empty($purchase['approved_at']) && CommercePurchases::paid($purchase);
    }

    private static function state(array $purchase): array
    {
        return ['state'=>self::paid($purchase) ? 'paid' : ($purchase['reported_at'] ? 'reported' : 'waiting'),
            'order_code'=>$purchase['order_code'], 'kind'=>$purchase['kind']];
    }

    public static function status(string $code, int $owner): array
    {
        self::requireValid($owner > 0 && preg_match(SePay::CODE, $code) === 1);
        $row = CommercePurchases::db()->execute('SELECT * FROM sepay_checkouts WHERE code=? AND customer_id=? AND current_code=1',
            [$code, $owner])->fetch('assoc');
        self::requireValid($row && SePay::enabled($row['kind']) &&
            ($row['selection_json'] === null || (int)$row['created_at'] >= time()-self::DRAFT_LIFETIME));
        if (!$row['order_id']) return ['state'=>'waiting'];
        $purchase = CommercePurchases::get((int)$row['order_id']);
        self::requireValid($purchase && self::eligible($purchase, $owner) && $purchase['order_code'] === $row['order_code']);
        return self::state($purchase);
    }

    /** Called with the checkout row locked, shared by the bank callback and the manual report. */
    private function invoice(array $row): array
    {
        $db = CommercePurchases::db();
        $owner = (int)$row['customer_id'];
        $ref = $row['order_code'];
        $id = (int)$row['order_id'];
        self::requireValid($row['selection_json'] === null || (int)$row['created_at'] >= time()-self::DRAFT_LIFETIME);
        $data = json_decode((string)$row['selection_json'], true) ?: [];
        // Acquire the invoice lock before the first consistent read (including customer lookup).
        if ($id) $db->execute('SELECT id FROM orders WHERE id=? FOR UPDATE', [$id])->fetch();
        $customer = CheckoutContact::customer($owner);
        self::requireValid($customer && (int)$customer['status'] === 1 && $row['current_code'] && SePay::enabled($row['kind']));
        if (!$id) {
            self::requireValid($data && !self::existingId($ref));
            $quote = CoursePricing::quote($data['package_id'], $data['course_ids']);
            self::requireValid($quote['package']['course_type'] === $row['kind']);
            $new = CommercePurchases::create(array_replace($customer, $data['contact']), $quote, $this->saveOrder,
                [], Vouchers::checkoutInput($data), $ref);
            $id = (int)$new['order_id'];
        }
        $purchase = CommercePurchases::get($id, true);
        self::requireValid($purchase && self::eligible($purchase, $owner) && $purchase['kind'] === $row['kind']
            && $purchase['order_code'] === $ref && (float)$purchase['order_total'] === (float)$row['amount']);
        if (!empty($row['order_id']) && !$purchase['reported_at'] && !$purchase['approved_at'] && $data) {
            CheckoutContact::save($id, $customer, $data['contact']);
        }
        $db->update('sepay_checkouts', ['order_id'=>$id, 'selection_json'=>null], ['code'=>$row['code']]);
        return $purchase;
    }

    /** The student can report a transfer for manual review but can never mark it as paid. */
    public function report(string $code, int $owner): array
    {
        self::requireValid($owner > 0 && preg_match(SePay::CODE, $code) === 1);
        $db = CommercePurchases::db();
        return $db->transactional(function () use ($db, $code, $owner) {
            $row = $db->execute('SELECT * FROM sepay_checkouts WHERE code=? AND customer_id=? AND current_code=1 FOR UPDATE', [$code, $owner])->fetch('assoc');
            self::requireValid($row && SePay::enabled($row['kind']));
            $purchase = $this->invoice($row);
            $id = (int)$purchase['order_id'];
            if (!$purchase['reported_at'] && !self::paid($purchase)) {
                self::requireValid($purchase['order_status'] === DRAFT && (float)$purchase['confirmed'] === 0.0 && !$purchase['approved_at']);
                $result = ($this->savePayment)([
                    'foreign_id'=>$id, 'foreign_type'=>ORDER, 'type'=>1, 'object_type'=>CUSTOMER, 'object_id'=>$owner,
                    'amount'=>$row['amount'], 'payment_method'=>BANK, 'reference'=>$row['order_code'], 'status'=>2
                ]);
                if (($result[CODE] ?? '') !== SUCCESS) throw new RuntimeException('Chưa ghi nhận chuyển khoản.');
                $db->update('orders', ['status'=>NEW_ORDER, 'updated'=>time()], ['id'=>$id]);
                CommercePurchases::report($id);
                $purchase = CommercePurchases::get($id);
            }
            return self::state($purchase) + ['order_id'=>$id];
        });
    }

    /** Accept authenticated payloads only. Idempotency and the receipt commit together. */
    public function receive(array $event): array
    {
        $id = $event['id'] ?? null;
        $amount = $event['transferAmount'] ?? null;
        if (!is_int($id) || $id <= 0 || !is_int($amount) || $amount < 1
            || ($event['accountNumber'] ?? null) !== SePay::ACCOUNT || ($event['transferType'] ?? null) !== 'in'
            || !is_string($event['gateway'] ?? null) || strcasecmp($event['gateway'], 'VietinBank') !== 0) {
            return ['result'=>'ignored'];
        }
        $reference = SePay::reference($event);
        $code = $reference['code'] ?? null;
        $db = CommercePurchases::db();
        // Keep a durable, minimal record even if fulfillment later fails. Allow a retry after a transient error.
        $db->execute("INSERT INTO sepay_transfers (transaction_id,code,amount,result,received_at)
            VALUES (?,?,?,'pending',?) ON DUPLICATE KEY UPDATE transaction_id=transaction_id", [$id, $code, $amount, time()]);
        try {
            $result = $db->transactional(function () use ($db, $id, $code, $amount, $reference) {
                $transfer = $db->execute('SELECT * FROM sepay_transfers WHERE transaction_id=? FOR UPDATE', [$id])->fetch('assoc');
                if ($transfer['result'] !== 'pending') return ['result'=>'duplicate'];
                $reason = null;
                $row = $code ? $db->execute('SELECT * FROM sepay_checkouts WHERE code=? FOR UPDATE', [$code])->fetch('assoc') : null;
                if ($transfer['code'] !== $code || (int)$transfer['amount'] !== $amount) $reason = 'conflict';
                elseif (!$row || !$row['current_code']) $reason = 'unknown_code';
                elseif ($row['kind'] !== $reference['kind']) $reason = 'wrong_kind';
                elseif ((int)$row['amount'] !== $amount) $reason = 'wrong_amount';
                elseif (!SePay::enabled($row['kind'])) $reason = 'manual';
                if ($reason) {
                    $db->update('sepay_transfers', ['result'=>$reason], ['transaction_id'=>$id]);
                    return ['result'=>$reason];
                }
                $purchase = $this->invoice($row);
                $orderId = (int)$purchase['order_id'];
                self::requireValid(!$purchase['approved_at'] && (float)$purchase['confirmed'] === 0.0);
                $save = $this->savePayment;
                $recorded = false;
                OrderPayments::approve($orderId, static function ($data, $receipt) use ($save, $id, $code, &$recorded) {
                    $recorded = true;
                    $data['description'] = 'SePay ' . $id . ' · ' . $code;
                    $data['payment_gateway_code'] = 'sepay';
                    return $save($data, $receipt);
                }, 0, (float)$amount);
                self::requireValid($recorded);
                $db->update('sepay_transfers', ['result'=>'settled', 'settled_order_id'=>$orderId], ['transaction_id'=>$id]);
                // Persist the admin receipt with the payment. Only the CLI worker contacts Resend for it.
                try {
                    CommerceNotifications::sepaySettled($orderId);
                } catch (\Throwable $error) {
                    \Cake\Log\Log::error('SePay admin mail queue failed for order ' . $orderId . ' ' . get_class($error));
                }
                return ['result'=>'settled', 'order_id'=>$orderId, 'kind'=>$row['kind']];
            });
        } catch (InvalidArgumentException $error) {
            // A stale price, used voucher, cancelled invoice or second deposit requires human reconciliation.
            $db->update('sepay_transfers', ['result'=>'review'], ['transaction_id'=>$id, 'result'=>'pending']);
            return ['result'=>'review'];
        }
        if (isset($result['order_id'])) Vouchers::awardAfterPayment($result['order_id']);
        return $result;
    }
}
