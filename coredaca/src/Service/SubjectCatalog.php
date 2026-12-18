<?php
declare(strict_types=1);

namespace App\Service;

use App\Lib\BlouseProducts;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use InvalidArgumentException;
use PDOException;

final class SubjectCatalog
{
    private const LINKS = [
        'product_ids' => ['product_subjects', 'product_id'],
        'article_ids' => ['article_subjects', 'article_id'],
        'related_ids' => ['subject_relations', 'related_subject_id'],
    ];

    public static function installed(): bool
    {
        return (int)ConnectionManager::get('default')->execute(
            "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()
             AND TABLE_NAME IN ('subjects','product_subjects','article_subjects','subject_relations')"
        )->fetchColumn(0) === 4;
    }

    public static function all(): array
    {
        return ConnectionManager::get('default')->execute(
            'SELECT s.id,s.code,s.name,
                (SELECT COUNT(*) FROM product_subjects p WHERE p.subject_id=s.id) product_count,
                (SELECT COUNT(*) FROM article_subjects a WHERE a.subject_id=s.id) article_count,
                (SELECT COUNT(*) FROM subject_relations r WHERE r.subject_id=s.id) related_count
             FROM subjects s ORDER BY s.name,s.code'
        )->fetchAll('assoc');
    }

    public static function find(int $id): ?array
    {
        return ConnectionManager::get('default')->execute(
            'SELECT id,code,name FROM subjects WHERE id=?', [$id]
        )->fetch('assoc') ?: null;
    }

    public static function assignments(int $id): array
    {
        $db = ConnectionManager::get('default');
        $result = [];
        foreach (self::LINKS as $field => [$table, $column]) {
            $rows = $db->execute("SELECT $column FROM $table WHERE subject_id=? ORDER BY $column", [$id])->fetchAll('assoc');
            $result[$field] = array_map('intval', array_column($rows, $column));
        }
        return $result;
    }

    public static function products(): array
    {
        $categoryGroups = [];
        foreach (BlouseProducts::physicalCategoryGroups() as $group => $categoryIds) {
            $categoryGroups += array_fill_keys($categoryIds, $group);
        }
        $categories = array_keys($categoryGroups);
        $placeholders = implode(',', array_fill(0, count($categories), '?'));
        $products = ConnectionManager::get('default')->execute(
            "SELECT p.id,p.status,p.draft,c.name,COALESCE(NULLIF(p.course_kind,''),'shop') kind,
                    p.main_category_id,MIN(cp.category_id) shop_category_id
             FROM products p JOIN products_content c ON c.product_id=p.id AND c.lang='vi'
             LEFT JOIN categories_product cp ON cp.product_id=p.id AND cp.category_id IN ($placeholders)
             WHERE p.deleted=0 AND (p.course_kind IN ('quiz','knowledge','exam_solution')
                 OR (COALESCE(p.course_kind,'')='' AND cp.product_id IS NOT NULL))
             GROUP BY p.id,p.status,p.draft,c.name,p.course_kind,p.main_category_id
             ORDER BY (p.course_kind='quiz') DESC,c.name,p.id", $categories
        )->fetchAll('assoc');

        foreach ($products as &$product) {
            $product['group'] = $product['kind'] === 'shop'
                ? ($categoryGroups[$product['main_category_id']] ?? $categoryGroups[$product['shop_category_id']])
                : $product['kind'];
        }
        unset($product);
        return $products;
    }

    public static function documents(): array
    {
        $categories = TableRegistry::get('Categories')->getAllChildCategoryId(48);
        $placeholders = implode(',', array_fill(0, count($categories), '?'));
        return ConnectionManager::get('default')->execute(
            "SELECT a.id,a.status,a.draft,c.name FROM articles a
             JOIN articles_content c ON c.article_id=a.id AND c.lang='vi'
             WHERE a.deleted=0 AND EXISTS (
                 SELECT 1 FROM categories_article ca WHERE ca.article_id=a.id AND ca.category_id IN ($placeholders)
             ) ORDER BY c.name,a.id", $categories
        )->fetchAll('assoc');
    }

    public static function save(int $id, array $data): int
    {
        $name = is_string($data['name'] ?? null) ? trim($data['name']) : '';
        if ($name === '' || mb_strlen($name, 'UTF-8') > 180) {
            throw new InvalidArgumentException('Nhập tên môn từ 1 đến 180 ký tự.');
        }
        $code = is_string($data['code'] ?? null) ? trim($data['code']) : '';
        if (!$id && $code === '') {
            $code = PurchaseGiftSubjects::key($name) ?? '';
        }
        if (!$id && (strlen($code) > 120 || !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $code))) {
            throw new InvalidArgumentException('Mã môn chỉ gồm chữ thường không dấu, số và dấu gạch ngang.');
        }

        $db = ConnectionManager::get('default');
        return $db->transactional(static function () use ($db, $id, $name, $code, $data): int {
            if ($id && !$db->execute('SELECT id FROM subjects WHERE id=? FOR UPDATE', [$id])->fetchColumn(0)) {
                throw new InvalidArgumentException('Môn này không còn trong danh mục.');
            }
            $subjects = array_filter(array_column(self::all(), 'id'), static function ($other) use ($id): bool {
                return (int)$other !== $id;
            });
            $links = [
                'product_ids' => self::selectedIds($data['product_ids'] ?? [], array_column(self::products(), 'id')),
                'article_ids' => self::selectedIds($data['article_ids'] ?? [], array_column(self::documents(), 'id')),
                'related_ids' => self::selectedIds($data['related_ids'] ?? [], $subjects),
            ];
            $preferences = [];
            if (!empty($data['edit_recommendations'])) {
                if (!RelatedLearning::preferencesAvailable()) {
                    throw new InvalidArgumentException('Chưa thể lưu mục ưu tiên bán chéo.');
                }
                $choices = $data['recommendations'] ?? [];
                if (!is_array($choices)) {
                    throw new InvalidArgumentException('Danh sách ưu tiên bán chéo không hợp lệ.');
                }
                foreach ((new RelatedLearning('vi'))->catalogs() as $kind => $available) {
                    $preferences[$kind] = self::selectedIds($choices[$kind] ?? [], array_keys($available));
                    if (count($preferences[$kind]) > RelatedLearning::LIMIT) {
                        throw new InvalidArgumentException('Chọn tối đa 4 mục ưu tiên cho mỗi hàng.');
                    }
                }
            }

            if ($id) {
                $db->update('subjects', ['name' => $name], ['id' => $id]);
            } else {
                try {
                    $db->insert('subjects', ['code' => $code, 'name' => $name]);
                } catch (PDOException $error) {
                    if ((int)($error->errorInfo[1] ?? 0) !== 1062) {
                        throw $error;
                    }
                    throw new InvalidArgumentException('Mã môn đã có trong danh mục.');
                }
                $id = (int)$db->execute('SELECT LAST_INSERT_ID()')->fetchColumn(0);
            }

            foreach (self::LINKS as $field => [$table, $column]) {
                $db->delete($table, ['subject_id' => $id]);
                foreach ($links[$field] as $target) {
                    $db->insert($table, ['subject_id' => $id, $column => $target]);
                }
            }
            foreach ($preferences as $kind => $items) {
                $db->delete('subject_recommendations', ['subject_id' => $id, 'kind' => $kind]);
                foreach (array_values($items) as $index => $itemId) {
                    $db->insert('subject_recommendations', [
                        'subject_id' => $id, 'kind' => $kind, 'item_id' => $itemId, 'position' => $index,
                    ]);
                }
            }
            return $id;
        });
    }

    private static function selectedIds($values, array $available): array
    {
        if (!is_array($values)) {
            throw new InvalidArgumentException('Danh sách liên kết không hợp lệ.');
        }
        $allowed = array_fill_keys($available, true);
        $selected = [];
        foreach ($values as $value) {
            if ((!is_int($value) && !(is_string($value) && ctype_digit($value))) || !isset($allowed[(int)$value])) {
                throw new InvalidArgumentException('Có liên kết không hợp lệ. Vui lòng kiểm tra lại các mục đã chọn.');
            }
            $selected[(int)$value] = (int)$value;
        }
        return $selected;
    }
}
