<?php
declare(strict_types=1);

namespace App\Service;

use App\Lib\BlouseProducts;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;

final class ProductOffers
{
    public const SHOP_GROUPS = [
        'book' => 'Sách',
        'equipment' => 'Thiết bị y tế',
        'blouse' => 'Áo blouse',
    ];
    private const CATEGORY_ROOTS = ['book' => 79, 'equipment' => 80, 'blouse' => BlouseProducts::CATEGORY_ID];

    public static function installed(): bool
    {
        static $installed;
        if ($installed === null) {
            $installed = (bool)ConnectionManager::get('default')->execute("SHOW TABLES LIKE 'voucher_product_offers'")->fetch();
        }
        return $installed;
    }

    private static function categories(): array
    {
        static $groups;
        if ($groups === null) {
            $groups = [];
            $table = TableRegistry::get('Categories');
            foreach (self::CATEGORY_ROOTS as $group => $root) {
                foreach ($table->getAllChildCategoryId($root) as $id) {
                    $groups[(int)$id] = $group;
                }
            }
        }
        return $groups;
    }

    public static function targets(): array
    {
        $categories = self::categories();
        $categoryIds = implode(',', array_keys($categories)) ?: '0';
        $rows = ConnectionManager::get('default')->execute(
            "SELECT p.id, pc.name, p.course_kind, GROUP_CONCAT(cp.category_id) AS categories
             FROM products p
             JOIN products_content pc ON pc.product_id=p.id AND pc.lang='vi'
             LEFT JOIN categories_product cp ON cp.product_id=p.id AND cp.category_id IN ($categoryIds)
             WHERE p.deleted=0 AND COALESCE(p.draft,0)=0 AND
                   (p.course_kind IN ('knowledge','exam_solution','quiz')
                    OR (cp.category_id IS NOT NULL AND COALESCE(p.course_kind,'')=''))
             GROUP BY p.id,pc.name,p.course_kind ORDER BY pc.name,p.id"
        )->fetchAll('assoc');
        $targets = [];
        foreach ($rows as $row) {
            $scopes = $row['course_kind'] ? [$row['course_kind']] : ['shop'];
            if (in_array($row['course_kind'], ['knowledge', 'exam_solution'], true)) {
                $scopes[] = 'academy';
            }
            foreach (explode(',', (string)$row['categories']) as $category) {
                if (isset($categories[(int)$category])) {
                    $scopes[] = $categories[(int)$category];
                }
            }
            $targets[(int)$row['id']] = [
                'name' => $row['name'],
                'group' => $row['course_kind'] ?: ($scopes[1] ?? 'shop'),
                'scopes' => array_values(array_unique($scopes)),
            ];
        }
        return $targets;
    }

    public static function targetedFlashProducts(): array
    {
        $rows = ConnectionManager::get('default')->execute(
            "SELECT DISTINCT o.product_id FROM voucher_product_offers o JOIN voucher_campaigns c ON c.id=o.campaign_id
             WHERE o.product_id IS NOT NULL AND c.kind='flash' AND c.active=1"
        )->fetchAll('assoc');
        return array_fill_keys(array_column($rows, 'product_id'), true);
    }

    /** Use the same whole-VND split as package checkout. */
    public static function packageLines(array $quote, bool $preview = false): array
    {
        $courses = array_values($quote['courses']);
        if ($preview) {
            $courses = array_pad($courses, (int)$quote['package']['course_count'], ['id' => 0]);
        }
        $count = count($courses);
        if (!$count) {
            return [];
        }
        $amount = (int)$quote['amount'];
        $share = intdiv($amount, $count);
        $lines = [];
        foreach ($courses as $i => $course) {
            $lines[] = [
                'product_id' => (int)$course['id'],
                'amount' => $i === $count - 1 ? $amount - $share * $i : $share,
            ];
        }
        return $lines;
    }

    public static function shopLines(array $items): array
    {
        if (!self::installed() || !$items) {
            return [];
        }
        $categories = self::categories();
        $ids = array_values(array_unique(array_map('intval', array_column($items, 'product_id'))));
        $groups = [];
        if ($categories && $ids) {
            $rows = TableRegistry::get('CategoriesProduct')->find()
                ->select(['product_id', 'category_id'])
                ->where(['product_id IN' => $ids, 'category_id IN' => array_keys($categories)])
                ->enableHydration(false)->toArray();
            foreach ($rows as $row) {
                $groups[(int)$row['product_id']][] = $categories[(int)$row['category_id']];
            }
        }
        return array_map(static function (array $item) use ($groups): array {
            $id = (int)$item['product_id'];
            return [
                'product_id' => $id,
                'amount' => (int)round((float)$item['price_special'] * $item['quantity']),
                'groups' => $groups[$id] ?? [],
            ];
        }, $items);
    }

    public static function flashSubtotal(array $campaign, string $kind, int $base, array $lines): int
    {
        $target = (int)($campaign['product_id'] ?? 0);
        $scope = $campaign['scope'];
        $scopes = ['all', $kind];
        if (in_array($kind, ['knowledge', 'exam_solution'], true)) {
            $scopes[] = 'academy';
        }
        $wholeGroup = in_array($scope, $scopes, true);
        if (!$lines && !$target && $kind === 'document' && $wholeGroup) {
            return $base;
        }
        $subtotal = 0;
        foreach ($lines as $line) {
            if (($target === 0 || $target === $line['product_id'])
                && ($wholeGroup || ($kind === 'shop' && in_array($scope, $line['groups'] ?? [], true)))) {
                $subtotal += $line['amount'];
            }
        }
        return min($subtotal, $base);
    }
}
