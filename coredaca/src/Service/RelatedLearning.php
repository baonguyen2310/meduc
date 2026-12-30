<?php
declare(strict_types=1);

namespace App\Service;

use App\Lib\BlouseProducts;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;

final class RelatedLearning
{
    public const LIMIT = 4;
    private const ROW_ORDER = ['knowledge', 'quiz', 'document'];
    private const TYPES = [
        'knowledge' => ['label' => 'Khoá ôn kiến thức', 'url' => '/khoa-hoc'],
        'quiz' => ['label' => 'Đề thi trắc nghiệm', 'url' => '/trac-nghiem'],
        'document' => ['label' => 'Tài liệu', 'url' => '/tai-lieu-hoc-tap'],
        'exam_solution' => ['label' => 'Khoá luyện thi', 'url' => '/khoa-chua-de'],
    ];

    private $lang;
    private $catalogs;
    private $documents;

    public function __construct(string $lang)
    {
        $this->lang = $lang;
    }

    public static function rowTypes(): array
    {
        $rows = [];
        foreach (self::ROW_ORDER as $kind) {
            $rows[$kind] = self::TYPES[$kind];
        }
        return $rows;
    }

    public static function preferencesAvailable(): bool
    {
        return (bool)ConnectionManager::get('default')->execute(
            "SELECT 1 FROM information_schema.TABLES
             WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='subject_recommendations'"
        )->fetchColumn(0);
    }

    public static function preferences(int $subjectId): array
    {
        $selected = array_fill_keys(self::ROW_ORDER, []);
        if ($subjectId && self::preferencesAvailable()) {
            foreach (self::preferredRows([$subjectId]) as $row) {
                if (array_key_exists($row['kind'], $selected)) {
                    $selected[$row['kind']][] = (int)$row['item_id'];
                }
            }
        }
        return $selected;
    }

    public function catalogs(): array
    {
        if ($this->catalogs !== null) {
            return $this->catalogs;
        }

        $catalogs = array_fill_keys(self::ROW_ORDER, []);
        $courses = (new CourseRecommendations($this->lang))->catalog();
        $readyQuizzes = isset($catalogs['quiz']) ? PurchaseGiftSubjects::quizCatalog() : [];
        $courseOffers = CoursePricing::startingOffers(array_keys($courses));
        foreach ($courses as $id => $course) {
            $kind = $course['kind'];
            if (!isset($catalogs[$kind]) || !isset($courseOffers[$id]) || ($kind === 'quiz' && !isset($readyQuizzes[$id]))) {
                continue;
            }
            $course['entry_offer'] = $courseOffers[$id];
            $catalogs[$kind][$id] = $course;
        }
        if (isset($catalogs['document'])) {
            $catalogs['document'] = $this->documents();
        }
        return $this->catalogs = $catalogs;
    }

    public function forDetail(string $type, array $source): array
    {
        if (!in_array($type, ['product', 'article'], true)
            || empty($source['id']) || (int)($source['status'] ?? 0) !== 1 || !empty($source['draft'])) {
            return [];
        }
        $id = (int)$source['id'];
        if ($type === 'product' && !$this->isSupportedProduct($source)) {
            return [];
        }
        if ($type === 'article' && !isset($this->documents()[$id])) {
            return [];
        }

        $db = ConnectionManager::get('default');
        $subjectSets = [];
        $subjects = $supporting = $related = $nearby = $priority = [];
        if (SubjectCatalog::installed()) {
            foreach (['product', 'article'] as $entity) {
                $subjectSets[$entity] = [];
                foreach ($db->execute("SELECT {$entity}_id AS id, subject_id FROM {$entity}_subjects")->fetchAll('assoc') as $row) {
                    $subjectSets[$entity][(int)$row['id']][(int)$row['subject_id']] = true;
                }
            }
            $subjects = $subjectSets[$type][$id] ?? [];
            if ($subjects) {
                $graph = $configured = [];
                foreach ($db->execute('SELECT subject_id, related_subject_id FROM subject_relations')->fetchAll('assoc') as $link) {
                    $from = (int)$link['subject_id'];
                    $to = (int)$link['related_subject_id'];
                    $configured[$from][$to] = true;
                    $graph[$from][$to] = $graph[$to][$from] = true;
                }
                foreach ($subjects as $subjectId => $_) {
                    $supporting += $configured[$subjectId] ?? [];
                    $related += $graph[$subjectId] ?? [];
                }
                $related = array_diff_key($related, $subjects);
                foreach ($related as $subjectId => $_) {
                    $nearby += $graph[$subjectId] ?? [];
                }
                $nearby = array_diff_key($nearby, $subjects, $related);
                if (self::preferencesAvailable()) {
                    foreach (self::preferredRows(array_keys($subjects)) as $row) {
                        $priority[$row['kind']][(int)$row['item_id']] = true;
                    }
                }
            }
        }

        // Keep existing per-page suggestions alongside the subject preferences.
        $priority['knowledge'] = ($priority['knowledge'] ?? []) + $this->existingCoursePicks($type, $source);

        $rows = [];
        foreach (self::rowTypes() as $kind => $row) {
            $entity = $kind === 'document' ? 'article' : 'product';
            $available = $this->catalogs()[$kind];
            if ($entity === $type) {
                unset($available[$id]);
            }
            if (!$available) {
                continue;
            }
            $same = $support = $reverse = $neighbours = [];
            foreach ($available as $itemId => $item) {
                $membership = $subjectSets[$entity][$itemId] ?? [];
                if (array_intersect_key($membership, $subjects)) {
                    $same[$itemId] = $item;
                } elseif (array_intersect_key($membership, $supporting)) {
                    $support[$itemId] = $item;
                } elseif (array_intersect_key($membership, $related)) {
                    $reverse[$itemId] = $item;
                } elseif (array_intersect_key($membership, $nearby)) {
                    $neighbours[$itemId] = $item;
                }
            }

            $preferredIds = array_intersect_key($priority[$kind] ?? [], $available);
            $preferred = array_replace($preferredIds, array_intersect_key($available, $preferredIds));
            $sameFirst = array_slice(array_intersect_key($preferred, $same) + $same, 0, 1, true);
            $matched = $sameFirst + $preferred + $same + $support + $reverse + $neighbours;
            $row['kind'] = $kind;
            $row['title'] = $row['label'] . ($matched ? ' liên quan' : ' gợi ý');
            $row['cards'] = array_slice($matched + $available, 0, self::LIMIT);
            if ($kind === 'knowledge') {
                // A short inline recommendation need not include the filler from the full row.
                $row['matched_ids'] = array_column(array_slice($matched, 0, self::LIMIT), 'id');
            }
            $rows[] = $row;
        }
        return $rows;
    }

    private function isSupportedProduct(array $source): bool
    {
        $kind = $source['course_kind'] ?? '';
        if ($kind !== '') {
            return in_array($kind, ['knowledge', 'exam_solution', 'quiz'], true);
        }
        $categories = BlouseProducts::physicalCategoryIds();
        if (in_array((int)($source['main_category_id'] ?? 0), $categories, true)) {
            return true;
        }
        $marks = implode(',', array_fill(0, count($categories), '?'));
        return (bool)ConnectionManager::get('default')->execute(
            "SELECT 1 FROM categories_product WHERE product_id=? AND category_id IN ($marks) LIMIT 1",
            array_merge([(int)$source['id']], $categories)
        )->fetchColumn(0);
    }

    private function documents(): array
    {
        if ($this->documents !== null) {
            return $this->documents;
        }
        $categories = TableRegistry::get('Categories')->getAllChildCategoryId(48);
        $marks = implode(',', array_fill(0, count($categories), '?'));
        $rows = ConnectionManager::get('default')->execute(
            "SELECT a.id, c.name, a.image_avatar AS image, l.url
             FROM articles a
             JOIN articles_content c ON c.article_id=a.id AND c.lang=?
             JOIN (
                 SELECT foreign_id, MAX(id) link_id FROM links
                 WHERE type='article_detail' AND lang=? AND deleted=0 GROUP BY foreign_id
             ) route ON route.foreign_id=a.id
             JOIN links l ON l.id=route.link_id
             WHERE a.deleted=0 AND a.status=1 AND COALESCE(a.draft,0)=0
               AND EXISTS (SELECT 1 FROM categories_article ca JOIN categories category ON category.id=ca.category_id
                   WHERE ca.article_id=a.id AND ca.category_id IN ($marks) AND category.status=1 AND category.deleted=0)
             ORDER BY a.featured DESC,a.position DESC,a.created DESC,a.id DESC",
            array_merge([$this->lang, $this->lang], $categories)
        )->fetchAll('assoc');

        $documents = [];
        foreach ($rows as $row) {
            $name = html_entity_decode(strip_tags((string)$row['name']), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $row['name'] = trim(preg_replace('/^\[[^\]]+\]\s*/u', '', trim($name)) ?? $name);
            $url = trim((string)$row['url']);
            if ($row['name'] === '' || !preg_match('~^/?[a-z0-9_-]+(?:/[a-z0-9_-]+)*$~iD', $url)) {
                continue;
            }
            $row['url'] = '/' . ltrim($url, '/');
            $row['image'] = strpos((string)$row['image'], '/media/') === 0 ? $row['image'] : '';
            $documents[(int)$row['id']] = $row;
        }
        return $this->documents = $documents;
    }

    private static function preferredRows(array $subjects): array
    {
        $marks = implode(',', array_fill(0, count($subjects), '?'));
        return ConnectionManager::get('default')->execute(
            "SELECT kind,item_id FROM subject_recommendations WHERE subject_id IN ($marks)
             ORDER BY position,subject_id,item_id", $subjects
        )->fetchAll('assoc');
    }

    private function existingCoursePicks(string $type, array $source): array
    {
        if ($type === 'product' && !empty($source['course_kind'])) {
            return [];
        }
        $field = $type === 'article' ? 'combo_course_in_doc' : 'combo_course';
        $value = ConnectionManager::get('default')->execute(
            "SELECT av.value FROM {$type}s_attribute av
             JOIN attributes a ON a.id=av.attribute_id AND a.deleted=0
             WHERE av.{$type}_id=? AND a.attribute_type=? AND a.code=? LIMIT 1",
            [(int)$source['id'], $type, $field]
        )->fetchColumn(0);
        $ids = json_decode((string)$value, true);
        $picks = [];
        foreach (is_array($ids) ? $ids : [] as $id) {
            if ((is_int($id) || (is_string($id) && ctype_digit($id))) && (int)$id > 0) {
                $picks[(int)$id] = true;
            }
        }
        return $picks;
    }
}
