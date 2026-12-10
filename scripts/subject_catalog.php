<?php
declare(strict_types=1);

use App\Service\CourseRecommendations;
use App\Service\PurchaseGiftSubjects;
use App\Service\ReadingHistoryService;
use App\Service\SubjectCatalog;
use Cake\Datasource\ConnectionManager;
use Cake\Utility\Text;

// The default mode previews links without writing to the database.
$mode = $argv[1] ?? 'plan';
if (PHP_SAPI !== 'cli' || !in_array($mode, ['plan', 'apply'], true)) {
    exit(1);
}
$root = getenv('MEDUC_APP_ROOT') ?: dirname(__DIR__);
define('SOURCE_DOMAIN', $root);
require $root . '/config_database.php';
require $root . '/coredaca/vendor/autoload.php';
(new App\Application($root . '/coredaca/config'))->bootstrap();
if (!defined('LANGUAGE')) {
    define('LANGUAGE', 'vi');
}
if (!defined('CDN_URL')) {
    define('CDN_URL', 'https://cdn.meduc.vn');
}

function subjectCatalogPlan(): array
{
    $subjects = $products = $articles = $relations = $productLabels = $examParts = [];
    $unlinkedShop = 0;
    $knownNames = [
        'giai-phau' => 'Giải phẫu',
        'sinh-ly' => 'Sinh lý',
        'noi-khoa' => 'Nội khoa',
        'ngoai-khoa' => 'Ngoại khoa',
        'tieng-anh-y-khoa' => 'Tiếng Anh y khoa',
    ];
    foreach (SubjectCatalog::products() as $product) {
        if ((int)$product['status'] !== 1 || !empty($product['draft'])) {
            continue;
        }
        if ($product['kind'] === 'shop') {
            // A Shop gift assignment identifies a benefit and may differ from the product's subject.
            $unlinkedShop++;
            continue;
        }
        $label = PurchaseGiftSubjects::courseLabel($product['name']);
        $code = PurchaseGiftSubjects::key($label);
        if ($code && strlen($code) <= 120 && preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $code)) {
            $subjects[$code] = $subjects[$code] ?? ($knownNames[$code] ?? $label);
            $products[(int)$product['id']] = [$code];
            $productLabels[(int)$product['id']] = Text::slug(mb_strtolower($label, 'UTF-8'), '-');
            if ($product['kind'] === 'quiz') {
                $examParts[(int)$product['id']] = $code;
            }
        }
    }

    // These published Academy titles explicitly name both parts.
    $combined = [
        'giai-phau-1-2' => ['giai-phau-1', 'giai-phau-2'],
        'sinh-ly-1-2' => ['sinh-ly-1', 'sinh-ly-2'],
    ];
    foreach ($productLabels as $productId => $label) {
        foreach ($combined[$label] ?? [] as $part) {
            if (isset($subjects[$part])) {
                $products[$productId][] = $part;
            }
        }
    }
    // A Đề thi for a numbered part also serves purchases covering the full subject.
    $wholeSubjects = [
        'giai-phau-1' => 'giai-phau', 'giai-phau-2' => 'giai-phau',
        'sinh-ly-1' => 'sinh-ly', 'sinh-ly-2' => 'sinh-ly',
        'tien-lam-sang-1' => 'tien-lam-sang', 'tien-lam-sang-2' => 'tien-lam-sang',
    ];
    foreach ($examParts as $productId => $part) {
        $whole = $wholeSubjects[$part] ?? '';
        if (isset($subjects[$whole])) {
            $products[$productId][] = $whole;
        }
    }

    $documents = array_filter(SubjectCatalog::documents(), static function (array $document): bool {
        return (int)$document['status'] === 1 && empty($document['draft']);
    });
    $reader = new ReadingHistoryService('vi');
    foreach (array_chunk(array_column($documents, 'id'), 100) as $ids) {
        foreach ($reader->articles('document', $ids) as $id => $article) {
            $code = $article['subject_key'];
            if ($code !== null && isset($subjects[$code])) {
                $articles[$id] = $code;
            }
        }
    }

    foreach (CourseRecommendations::supportingSubjectKeys() as $code => $support) {
        if (isset($subjects[$code])) {
            $relations[$code] = array_unique(array_intersect($support, array_keys($subjects)));
        }
    }

    return compact('subjects', 'products', 'articles', 'relations') + [
        'shop_for_review' => $unlinkedShop,
        'documents_for_review' => count($documents) - count($articles),
    ];
}

$db = ConnectionManager::get('default');
$migration = 'subject-catalog-v1';
$installed = SubjectCatalog::installed();
$hasMigrationTable = (bool)$db->execute(
    "SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='commerce_migrations'"
)->fetchColumn(0);
$seeded = $hasMigrationTable && (bool)$db->execute(
    'SELECT 1 FROM commerce_migrations WHERE name=?', [$migration]
)->fetchColumn(0);

if ($seeded && !$installed) {
    throw new RuntimeException('Danh mục đã ghi nhận nhập dữ liệu nhưng thiếu bảng.');
}

$plan = subjectCatalogPlan();
$imported = false;
if ($mode === 'apply' && !$seeded) {
    $db->execute('SET SESSION lock_wait_timeout=10');
    $db->execute("CREATE TABLE IF NOT EXISTS commerce_migrations (
        name VARCHAR(100) PRIMARY KEY, created_at BIGINT UNSIGNED NOT NULL
    ) ENGINE=InnoDB");
    $db->execute("CREATE TABLE IF NOT EXISTS subjects (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        code VARCHAR(120) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
        name VARCHAR(180) NOT NULL,
        UNIQUE KEY uq_subject_code (code)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $db->execute("CREATE TABLE IF NOT EXISTS product_subjects (
        product_id INT NOT NULL,
        subject_id INT UNSIGNED NOT NULL,
        PRIMARY KEY (product_id,subject_id),
        KEY idx_product_subject (subject_id,product_id),
        CONSTRAINT fk_product_subject FOREIGN KEY (subject_id) REFERENCES subjects(id)
    ) ENGINE=InnoDB");
    $db->execute("CREATE TABLE IF NOT EXISTS article_subjects (
        article_id INT NOT NULL,
        subject_id INT UNSIGNED NOT NULL,
        PRIMARY KEY (article_id,subject_id),
        KEY idx_article_subject (subject_id,article_id),
        CONSTRAINT fk_article_subject FOREIGN KEY (subject_id) REFERENCES subjects(id)
    ) ENGINE=InnoDB");
    $db->execute("CREATE TABLE IF NOT EXISTS subject_relations (
        subject_id INT UNSIGNED NOT NULL,
        related_subject_id INT UNSIGNED NOT NULL,
        PRIMARY KEY (subject_id,related_subject_id),
        KEY idx_related_subject (related_subject_id,subject_id),
        CONSTRAINT fk_source_subject FOREIGN KEY (subject_id) REFERENCES subjects(id),
        CONSTRAINT fk_related_subject FOREIGN KEY (related_subject_id) REFERENCES subjects(id),
        CONSTRAINT chk_distinct_subjects CHECK (subject_id<>related_subject_id)
    ) ENGINE=InnoDB");

    $imported = $db->transactional(static function () use ($db, $migration, $plan): bool {
        if (!$db->execute('INSERT IGNORE INTO commerce_migrations (name,created_at) VALUES (?,?)', [$migration, time()])->rowCount()) {
            return false;
        }
        foreach ($plan['subjects'] as $code => $name) {
            $db->execute('INSERT INTO subjects (code,name) VALUES (?,?) ON DUPLICATE KEY UPDATE id=id',
                [$code, mb_substr($name, 0, 180, 'UTF-8')]);
        }
        $ids = array_column($db->execute('SELECT id,code FROM subjects')->fetchAll('assoc'), 'id', 'code');
        foreach ($plan['products'] as $productId => $codes) {
            foreach ($codes as $code) {
                $db->execute('INSERT IGNORE INTO product_subjects (product_id,subject_id) VALUES (?,?)', [$productId, $ids[$code]]);
            }
        }
        foreach ($plan['articles'] as $articleId => $code) {
            $db->execute('INSERT IGNORE INTO article_subjects (article_id,subject_id) VALUES (?,?)', [$articleId, $ids[$code]]);
        }
        foreach ($plan['relations'] as $code => $relatedCodes) {
            foreach ($relatedCodes as $related) {
                $db->execute('INSERT IGNORE INTO subject_relations (subject_id,related_subject_id) VALUES (?,?)',
                    [$ids[$code], $ids[$related]]);
            }
        }
        return true;
    });
    $installed = SubjectCatalog::installed();
}

echo json_encode([
    'mode' => $mode,
    'installed' => $installed,
    'seeded' => $seeded || $imported,
    'imported_this_run' => $imported,
    'subjects_in_plan' => count($plan['subjects']),
    'products_in_plan' => count($plan['products']),
    'product_links_in_plan' => array_sum(array_map('count', $plan['products'])),
    'documents_in_plan' => count($plan['articles']),
    'supporting_links_in_plan' => array_sum(array_map('count', $plan['relations'])),
    'documents_for_review' => $plan['documents_for_review'],
    'shop_for_review' => $plan['shop_for_review'],
], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . PHP_EOL;
