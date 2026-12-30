<?php
declare(strict_types=1);
namespace App\View\Helper;
use Cake\View\Helper;
use Cake\ORM\TableRegistry;
use App\Lib\BookCheckout;
use App\Service\CoursePricing;
use App\Service\OrderDiscounts;
use App\Service\ShopOrders;
use App\Service\CommercePurchases;
use App\Service\SePay;

class CheckoutHelper extends Helper
{
    public function catalog(): array { return BookCheckout::catalog(); }
    public function prices(array $order, int $customer = 0): array
    {
        $amount = (float)($order['total'] ?? 0);
        $row = empty($order['id']) ? [] : TableRegistry::get('Orders')->find()->select(['course_price_snapshot'])
            ->where(['id'=>(int)$order['id']])->enableHydration(false)->first();
        $raw = $row['course_price_snapshot'] ?? null;
        $snapshot = json_decode((string)$raw, true) ?: [];
        $original = (float)($snapshot['package']['price'] ?? $order['total_origin'] ?? $amount);
        $discounts = OrderDiscounts::forMember($order, $customer, $raw);
        // Only display an itemized total when the stored entries reconcile to the invoice.
        return ['amount'=>$amount, 'original'=>$discounts['subtotal'] ?? max($original, $amount),
            'package'=>$snapshot['package']??[], 'discounts'=>$customer <= 0 ? ($snapshot['vouchers']['discounts'] ?? [])
                : ($discounts['subtotal'] === null ? [] : $discounts['lines']),
            'savings'=>$discounts['subtotal'] === null ? 0 : $discounts['total'],
            'shipping'=>(float)($order['shipping_fee_customer'] ?? 0), 'tax'=>(float)($order['total_vat'] ?? 0),
            'gifts'=>$snapshot['purchase_gifts']??[]];
    }
    public function paymentCatalog(array $order): string
    {
        if (empty($order['id'])) return '/khoa-hoc';
        $kind = CoursePricing::db()->execute('SELECT '.\App\Service\OrderPayments::kindSql().' AS kind FROM orders Orders WHERE Orders.id=?', [(int)$order['id']])->fetchColumn(0);
        return CoursePricing::CATALOGS[CoursePricing::normalizeKind((string)$kind)] ?? '/khoa-hoc';
    }
    public function confirmation(): array
    {
        $request = $this->getView()->getRequest();
        $session = $request->getSession();
        $member = $session->read(MEMBER) ?: [];
        $buyer = (int)($member['id'] ?? 0);
        $code = $request->getQuery('cartId');
        if (!$buyer || !is_string($code)) return [];
        $receipt = ShopOrders::byReference($code, $buyer);
        if ($receipt) return $receipt;

        $order = $session->read('MeducBookOrder');
        return is_array($order) && (int)($order['customer_id'] ?? 0) === $buyer
            && ($order['cartId'] ?? '') === $code ? $order : [];
    }
    public function bank(string $purpose = 'course', array $order = []): array
    {
        $kind = $purpose;
        if ($purpose === 'order' && !empty($order['id']) && SePay::config()['scope']) {
            $purchase = CommercePurchases::get((int)$order['id']);
            $kind = $purchase['kind'] ?? '';
        }
        if (SePay::enabled($kind)) {
            return [
                'sepay'=>true, 'bank_name'=>'VietinBank', 'account_number'=>SePay::ACCOUNT,
                'account_holder'=>SePay::HOLDER, 'qr_compact'=>true, 'qr_download'=>'MedUC-VietQR.png',
                'show_momo'=>false
            ];
        }
        if (in_array($purpose, ['book', 'document', 'document_legacy', 'quiz'], true) ||
            ($purpose === 'order' && $this->isBookstoreOrder($order))) {
            return [
                'bank_name' => 'VietinBank',
                'bank_branch' => 'CN NAM HUE - PGD AN VAN DUONG',
                'account_holder' => 'HO KINH DOANH NHA SACH MEDUCBO',
                'account_number' => '109886529080',
                'qr_file' => 'bank-qr-meducbo-vietqr.png',
                'qr_width' => 540, 'qr_height' => 660, 'qr_compact' => true,
                'qr_download' => 'MedUCBO-VietQR.png', 'show_momo' => false
            ];
        }
        $gateways = TableRegistry::get('PaymentsGateway')->getList(LANGUAGE);
        return array_merge($gateways['bank']['config'][0] ?? [], [
            'qr_file' => 'bank-qr.jpg', 'qr_width' => 893, 'qr_height' => 1306,
            'qr_download' => 'MedUC-QR-ngan-hang.jpg', 'show_momo' => true
        ]);
    }

    /** Resolve invoice items on the server; a course invoice keeps the existing account. */
    private function isBookstoreOrder(array $order): bool
    {
        $ids = array_values(array_unique(array_filter(array_map(function ($item) {
            return is_array($item) ? (int)($item['product_id'] ?? 0) : 0;
        }, $order['items'] ?? []))));
        if (!$ids) return false;
        $products = TableRegistry::get('Products')->find()->select(['id', 'course_kind'])
            ->where(['id IN' => $ids])->enableHydration(false)->toArray();
        if (count($products) !== count($ids)) return false;
        $physical = [];
        foreach ($products as $product) {
            $kind = CoursePricing::normalizeKind((string)$product['course_kind']);
            if ($kind === 'quiz') continue;
            if ($kind !== '') return false;
            $physical[] = (int)$product['id'];
        }
        if (!$physical) return true;
        $categories = TableRegistry::get('Categories');
        $categoryIds = \App\Lib\BlouseProducts::physicalCategoryIds();
        $bookIds = TableRegistry::get('CategoriesProduct')->find()
            ->where(['product_id IN' => $physical, 'category_id IN' => $categoryIds])
            ->all()->extract('product_id')->toList();
        return !array_diff($physical, array_map('intval', $bookIds));
    }
}
