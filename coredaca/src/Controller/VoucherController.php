<?php
declare(strict_types=1);

namespace App\Controller;

use App\Lib\BookCheckout;
use App\Service\CheckoutContact;
use App\Service\CoursePricing;
use App\Service\ProductOffers;
use App\Service\Vouchers;
use App\Service\WeeklyOnlineTime;
use InvalidArgumentException;

class VoucherController extends AppController
{
    public function initialize(): void
    {
        parent::initialize();
        $this->get_structure_layout = false;
        $this->autoRender = false;
    }

    public function preview()
    {
        if (!$this->request->is('post')) {
            return $this->json(405, 'Phương thức không hợp lệ.');
        }
        $input = (array)$this->request->getData();
        if (!Vouchers::installed() && ($input['source'] ?? '') !== 'package') {
            return $this->json(200, '', ['enabled' => false]);
        }

        $customer = $this->currentCustomer();

        try {
            if (($input['source'] ?? '') === 'shop') {
                $items = $input['items'] ?? [];
                if (is_string($items)) {
                    $items = json_decode($items, true);
                }
                $products = BookCheckout::quote(is_array($items) ? $items : []);
                $base = (int)round(array_sum(array_column($products, 'total')));
                $original = $base;
                $kind = 'shop';
                $lines = ProductOffers::shopLines($products);
            } elseif (($input['source'] ?? '') === 'package') {
                $plan = CoursePricing::quote((int)($input['package_id'] ?? 0), is_array($input['course_ids'] ?? null) ? $input['course_ids'] : []);
                $base = (int)$plan['amount'];
                $original = max($base, (int)$plan['package']['price']);
                $kind = $plan['package']['course_type'];
                $lines = ProductOffers::packageLines($plan);
            } else {
                throw new InvalidArgumentException('Chọn sản phẩm hoặc gói để kiểm tra ưu đãi.');
            }
            $now = time();
            if ($kind === 'knowledge' && $customer && WeeklyOnlineTime::installed()) {
                Vouchers::onlineProgress((int)$customer['id'], $now, true);
            }
            $enabled = Vouchers::available($kind, $now, (int)($customer['id'] ?? 0));
            $offers = $enabled ? Vouchers::personalOffers($customer, $kind, $now) : [];
            $quote = Vouchers::quote($customer, $kind, $base, $input, false, $lines);
            return $this->json(200, '', $quote + [
                'original' => $original,
                'enabled' => $enabled || (bool)$quote['discounts'],
                'auto_available' => ProductOffers::installed(),
                'offers' => $offers,
            ]);
        } catch (InvalidArgumentException $e) {
            return $this->json(422, $e->getMessage());
        }
    }

    /** Purchasable single-item offer, before the visitor opens checkout. */
    public function product($productId = null)
    {
        $this->request->allowMethod(['get']);
        $id = (int)$productId;
        if ($id < 1 || !Vouchers::installed() || !ProductOffers::installed()) {
            return $this->json(200, '', ['enabled' => false]);
        }
        try {
            $sku = (int)$this->request->getQuery('sku');
            if ($sku > 0) {
                $items = BookCheckout::quote([['id' => $sku, 'quantity' => 1]]);
                $item = $items[0];
                if ((int)$item['product_id'] !== $id) {
                    return $this->json(200, '', ['enabled' => false]);
                }
                $lines = ProductOffers::shopLines($items);
                $base = (int)round($item['total']);
                $regular = (int)round($item['price']);
                $kind = 'shop';
                $months = 0;
            } else {
                $entry = CoursePricing::startingOffer($id);
                if (!$entry) {
                    return $this->json(200, '', ['enabled' => false]);
                }
                if (in_array($entry['course_type'], ['knowledge', 'exam_solution'], true)) {
                    return $this->json(200, '', $this->publicCoursePrice($entry));
                }
                $plan = CoursePricing::quote((int)$entry['id'], [$id]);
                $lines = ProductOffers::packageLines($plan);
                $base = (int)$plan['amount'];
                $regular = (int)$entry['price'];
                $kind = $plan['package']['course_type'];
                $months = $kind === 'quiz' ? (int)$entry['duration_months'] : 0;
            }

            return $this->displayOffer($kind, $base, $regular, $lines, $months);
        } catch (InvalidArgumentException $error) {
            return $this->json(200, '', ['enabled' => false]);
        }
    }

    public function packageOffer($packageId = null)
    {
        $this->request->allowMethod(['get']);
        if ((int)$packageId < 1 || !Vouchers::installed() || !ProductOffers::installed()) {
            return $this->json(200, '', ['enabled' => false]);
        }
        try {
            $selection = $this->request->getQuery('course_ids', []);
            $plan = CoursePricing::previewQuote((int)$packageId, is_array($selection) ? $selection : []);
            $data = $this->displayData($this->currentCustomer(), $plan['package']['course_type'], (int)$plan['amount'],
                (int)$plan['package']['price'], ProductOffers::packageLines($plan, true), 0, $plan['unselected'] ?? []);
            return $this->json(200, '', $data);
        } catch (InvalidArgumentException $error) {
            return $this->json(422, $error->getMessage());
        }
    }

    // Personal vouchers are quoted on the registration board and at checkout.
    private function publicCoursePrice(array $entry): array
    {
        $base = (int)$entry['amount'];
        $original = max($base, (int)$entry['price']);
        return [
            'enabled' => $original > $base, 'original' => $original, 'base' => $base,
            'total' => $base, 'months' => $entry['course_type'] === 'quiz' ? (int)$entry['duration_months'] : 0,
            'server_at' => time(), 'discounts' => [],
        ];
    }

    /** Older catalogue tabs may still request these amounts. */
    public function catalog()
    {
        $this->request->allowMethod(['get']);
        $products = $this->request->getQuery('products', '');
        $ids = is_string($products) ? explode(',', $products, 49) : [];
        if (count($ids) > 48 || !Vouchers::installed() || !ProductOffers::installed()) {
            return $this->json(200, '', []);
        }
        $ids = array_filter($ids, static function (string $id): bool { return ctype_digit($id); });
        $offers = [];
        foreach (CoursePricing::startingOffers($ids) as $id => $entry) {
            $offers[$id] = $this->publicCoursePrice($entry);
        }
        return $this->json(200, '', $offers);
    }

    private function displayOffer(string $kind, int $base, int $regular, array $lines, int $months = 0)
    {
        return $this->json(200, '', $this->displayData($this->currentCustomer(), $kind, $base, $regular, $lines, $months));
    }

    private function displayData(array $customer, string $kind, int $base, int $regular, array $lines, int $months = 0,
        array $unselected = []): array
    {
        $quote = Vouchers::quote($customer, $kind, $base, [
            'voucher_auto' => '1',
            'voucher_referral' => $this->request->getQuery('ref'),
            'voucher_study_grant' => $this->request->getQuery('giu_thuong') === '1' ? 0 : null,
        ], false, $lines, $unselected);
        $discounts = [];
        foreach ($quote['discounts'] as $line) {
            $discounts[] = array_intersect_key($line, array_flip(['kind', 'label', 'name', 'amount', 'expires_at', 'badge']));
        }
        $original = max($regular, $base);
        $data = [
            'enabled' => $quote['total'] < $original, 'original' => $original, 'base' => $base,
            'total' => $quote['total'], 'months' => $months, 'server_at' => $quote['server_at'],
            'discounts' => $discounts,
        ];
        if (!empty($quote['alternative'])) {
            $alternative = $quote['alternative'];
            $data['alternative'] = $alternative + ['course' => $unselected[$alternative['product_id']]['name']];
        }
        return $data;
    }

    // Older course tabs can still send a progress request and hide the retired panel.
    public function study()
    {
        $this->request->allowMethod(['get', 'post']);
        return $this->json(200, '', ['enabled' => false]);
    }

    public function claimStudy()
    {
        $this->request->allowMethod(['post']);
        return $this->json(410, 'Chương trình ưu đãi này đã kết thúc.');
    }

    public function online()
    {
        $this->request->allowMethod(['post']);
        $session = $this->request->getSession();
        $customer = $this->currentCustomer();
        if (!$customer) {
            $session->delete('Vouchers.onlineStreams');
            return $this->json(401, 'Đăng nhập để xem thời gian online.');
        }
        if (!WeeklyOnlineTime::installed()) {
            return $this->json(200, '', ['enabled' => false]);
        }

        $stream = $this->request->getData('stream');
        if (!is_string($stream) || !preg_match('/^[a-f0-9]{32}$/D', $stream)) {
            return $this->json(422, 'Không xác định được phiên online.');
        }
        $id = (int)$customer['id'];
        $now = time();
        $visible = $this->request->getData('visible_seconds');
        if ($visible === null) {
            // Older pages may keep sending pulses after being hidden. Only let them read the total.
            return $this->json(200, '', ['enabled' => true] + Vouchers::onlineProgress($id, $now));
        }
        $seconds = filter_var($visible, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        if ($seconds === false) {
            return $this->json(422, 'Thời gian online không hợp lệ.');
        }
        $key = 'Vouchers.onlineStreams';
        $streams = array_filter($session->read($key) ?: [], static function (array $entry) use ($id, $now): bool {
            return isset($entry['visible_seconds']) && $entry['customer'] === $id
                && $entry['seen'] >= $now - WeeklyOnlineTime::MAX_PULSE_GAP;
        });
        if (isset($streams[$stream])) {
            $previous = $streams[$stream];
            // Bound the server's interval by the measured visible time, even if the closing request was delayed.
            $from = $previous['seen'];
            $duration = min($now - $from, max(0, $seconds - $previous['visible_seconds']));
            WeeklyOnlineTime::record($id, $from, $from + $duration);
            $seconds = max($seconds, $previous['visible_seconds']);
            unset($streams[$stream]);
        }
        if ($this->request->getData('leaving') !== '1') {
            $streams[$stream] = ['customer' => $id, 'seen' => $now, 'visible_seconds' => $seconds];
        }
        $session->write($key, array_slice($streams, -24, null, true));
        return $this->json(200, '', ['enabled' => true] + Vouchers::onlineProgress($id, $now, true));
    }

    public function claimOnline()
    {
        $this->request->allowMethod(['post']);
        $customer = $this->currentCustomer();
        if (!$customer) {
            return $this->json(401, 'Đăng nhập để nhận mã thưởng.');
        }
        if (!WeeklyOnlineTime::installed()) {
            return $this->json(503, 'Chương trình thưởng thời gian online đang được cập nhật.');
        }
        $campaign = filter_var($this->request->getData('campaign_id'), FILTER_VALIDATE_INT);
        $week = filter_var($this->request->getData('week_start'), FILTER_VALIDATE_INT);
        if ($campaign < 1 || $week < 1) {
            return $this->json(422, 'Không xác định được mốc thưởng.');
        }
        try {
            $id = (int)$customer['id'];
            $now = time();
            $code = Vouchers::claimOnlineReward($id, $campaign, $week, $now);
            return $this->json(200, 'Đã nhận mã thưởng.', ['code' => $code, 'progress' => Vouchers::onlineProgress($id, $now)]);
        } catch (InvalidArgumentException $error) {
            return $this->json(422, $error->getMessage());
        }
    }

    private function currentCustomer(): array
    {
        $member = $this->request->getSession()->read(MEMBER) ?: [];
        $customer = CheckoutContact::customer((int)($member['id'] ?? $member['customer_id'] ?? 0));
        return $customer && (int)$customer['status'] === 1 ? $customer : [];
    }

    private function json(int $status, string $message, array $data = [])
    {
        return $this->response->withStatus($status)->withType('application/json')
            ->withHeader('Cache-Control', 'private, no-store')
            ->withStringBody(json_encode(['code' => $status === 200 ? 'success' : 'error', 'message' => $message, 'data' => $data], JSON_UNESCAPED_UNICODE));
    }
}
