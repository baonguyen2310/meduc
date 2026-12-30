<?php
declare(strict_types=1);

namespace App\Service;

use Cake\Datasource\ConnectionManager;

/** A receipt describes what was sold, even after a course or its variant is replaced. */
final class MemberOrderProducts
{
    public static function attach(array $orders, int $customerId): array
    {
        if (!$orders || !$customerId) return $orders;
        $ids = array_map('intval', array_column($orders, 'id'));
        if (!$ids) return $orders;
        $rows = ConnectionManager::get('default')->execute(
            'SELECT o.id, o.course_price_snapshot, i.product_id, i.quantity, c.name
             FROM orders o
             JOIN orders_item i ON i.order_id=o.id
             LEFT JOIN products_content c ON c.product_id=i.product_id AND c.lang=?
             WHERE o.deleted=0 AND o.id IN (' . implode(',', $ids) . ')
             AND EXISTS (SELECT 1 FROM orders_contact oc WHERE oc.order_id=o.id AND oc.customer_id=?)
             ORDER BY o.id,i.id',
            [LANGUAGE, $customerId]
        )->fetchAll('assoc');
        $receipts = [];
        foreach ($rows as $row) {
            $id = (int)$row['id'];
            if (!isset($receipts[$id])) {
                $receipts[$id] = self::receipt(json_decode((string)$row['course_price_snapshot'], true) ?: []);
            }
            $product = (int)$row['product_id'];
            $name = $receipts[$id]['names'][$product] ?? trim((string)$row['name']);
            if ($name === '') $name = 'Sản phẩm #' . $product;
            $receipts[$id]['names'][$product] = $name;
            $receipts[$id]['lines'][] = $name . ($row['quantity'] > 1 ? ' × ' . (int)$row['quantity'] : '');
        }
        foreach ($orders as $key => $order) {
            $receipt = $receipts[$order['id']] ?? null;
            if (!$receipt) continue;
            $orders[$key]['product_lines'] = $receipt['lines'];
            $orders[$key]['package_details'] = $receipt['details'];
            foreach ($order['items'] ?? [] as $index => $item) {
                $name = $receipt['names'][$item['product_id']] ?? '';
                if ($name !== '' && ($receipt['course'] || empty($item['name_extend']))) {
                    $orders[$key]['items'][$index]['name_extend'] = $name;
                }
            }
        }
        return $orders;
    }

    public static function receipt(array $snapshot): array
    {
        $names = [];
        foreach ($snapshot['courses'] ?? [] as $course) {
            if (!empty($course['id']) && trim((string)($course['name'] ?? '')) !== '') {
                $names[(int)$course['id']] = trim($course['name']);
            }
        }
        $package = $snapshot['package'] ?? [];
        $details = [];
        if (!empty($package['name'])) $details[] = $package['name'];
        $months = (int)($package['duration_months'] ?? 0);
        if ($months && ($package['course_type'] ?? '') !== 'quiz') $details[] = $months . ' tháng';
        $gifts = $snapshot['purchase_gifts'] ?? [];
        $downloads = array_sum(array_column($gifts, 'download_credits'));
        if ($downloads) $details[] = 'Tặng ' . $downloads . ' lượt tải';
        foreach ($gifts as $gift) {
            if (!empty($gift['quiz_months'])) {
                $details[] = 'Tặng ' . (int)$gift['quiz_months'] . ' tháng trắc nghiệm ' . ($gift['subject_name'] ?? '');
            }
        }
        return ['names' => $names, 'lines' => [], 'course' => !empty($names), 'details' => implode(' · ', $details)];
    }
}
