<?php
declare(strict_types=1);

use App\Service\StorefrontRedirects;

require_once dirname(__DIR__) . '/coredaca/src/Service/StorefrontRedirects.php';

function checkStorefrontRedirect(string $url, ?string $expected, string $method = 'GET'): void
{
    $path = parse_url($url, PHP_URL_PATH);
    $query = parse_url($url, PHP_URL_QUERY) ?? '';
    $actual = StorefrontRedirects::destination($method, $path, $query);
    if ($actual !== $expected) {
        throw new RuntimeException("$method $url expected " . var_export($expected, true) . ', got ' . var_export($actual, true));
    }
    if ($actual !== null && StorefrontRedirects::destination('GET', parse_url($actual, PHP_URL_PATH), parse_url($actual, PHP_URL_QUERY) ?? '') !== null) {
        throw new RuntimeException("Second redirect at $actual");
    }
}

$groups = [
    '/khoa-hoc' => ['danh-sach-khoa-hoc', 'cac-khoa-hoc-nen-mua', 'products', 'cn-products'],
    '/khoa-hoc-da-dang-ky' => ['member/classroom'],
    '/doi-ngu-giang-vien' => ['giang-vien'],
    '/trac-nghiem' => ['danh-sach-de-thi', 'de-thi', 'khoa-luyen-thi'],
    '/tai-lieu-hoc-tap' => ['danh-sach-tai-lieu-hoc-tap', 'trang-thu-vien', 'page-gallery', 'page-news-1'],
    '/sach-y-khoa' => ['danh-sach-cuon-sach', 'products-1', 'cn-products-1'],
    '/thiet-bi-y-te' => ['danh-sach-thiet-bi-y-te', 'products-1-1', 'cn-products-1-1'],
    '/blog' => ['danh-sach-blog', 'bai-viet', 'page-news', 'products-1-1-1', 'cn-products-1-1-1'],
    '/blog-mon-hoc' => ['danh-sach-blog-mon-hoc'],
    '/tim-kiem' => ['search'],
    '/yeu-thich' => ['wishlist'],
    '/so-sanh-san-pham' => ['compare'],
    '/#tu-van' => ['lien-he', 'contact'],
];
foreach ($groups as $destination => $sources) {
    foreach ($sources as $source) {
        checkStorefrontRedirect('/' . $source, $destination);
        checkStorefrontRedirect('/' . $source . '/', $destination, 'HEAD');
        checkStorefrontRedirect('/' . $source . '.html', $destination);
        checkStorefrontRedirect('/' . $source, null, 'POST');
    }
}

foreach (['giai-phau' => 'Giải phẫu', 'sinh-ly' => 'Sinh lý', 'hoa-sinh' => 'Hóa sinh',
    'tieng-anh-y-khoa' => 'Tiếng Anh', 'noi-khoa' => 'Nội', 'ngoai-khoa' => 'Ngoại'] as $slug => $keyword) {
    checkStorefrontRedirect('/de-thi-' . $slug . '?page=2', '/trac-nghiem?keyword=' . rawurlencode($keyword) . '&page=2#course-listing');
    checkStorefrontRedirect('/de-thi-' . $slug . '?keyword=test', '/trac-nghiem?keyword=test#course-listing');
}

$query = 'ref=QA&keyword=y+khoa&f=a&f=b&utm.test=%2F%2B%26';
checkStorefrontRedirect('/danh-sach-khoa-hoc.php/?' . $query, '/khoa-hoc?' . $query);
checkStorefrontRedirect('/contact?' . $query, '/?' . $query . '#tu-van');
checkStorefrontRedirect('/khoa-hoc?loai=exam_solution', '/khoa-chua-de');
checkStorefrontRedirect('/products?loai=exam_solution&' . $query, '/khoa-chua-de?' . $query);
checkStorefrontRedirect('/member/classroom?loai=quiz', '/khoa-hoc-da-dang-ky?loai=quiz');
checkStorefrontRedirect('/khoa-hoc?loai=exam_solution', null, 'POST');
foreach (['/', '/khoa-hoc?loai=knowledge', '/khoa-chua-de', '/trac-nghiem', '/giang-vien/ung-tuyen',
    '/de-thi-giai-phau-giua-ky-50-cau', '/sinh-ly-trac-nghiem-bai-01', '/trac-nghiem-giai-phau-1-v1?bai=11&tab=quiz',
    '/search/suggest', '/wishlist/add-product', '/contact/send-info', '/member/classroom/12', '/member/login',
    '/order/checkout', '/webhooks/sepay', '/admin/products', '/bang-bao-gia/khoa-chua-de', '/sitemap.xml'] as $url) {
    checkStorefrontRedirect($url, null);
}
checkStorefrontRedirect('/meducvn-trac-nghiem-noi-khoa-ho-hap?ref=QA', '/trac-nghiem-noi-benh-ly-v1?ref=QA');
checkStorefrontRedirect('/meducvn-trac-nghiem-giai-phau-vung-dau-mat-co-so-so-03', '/trac-nghiem-giai-phau-1-v1');
checkStorefrontRedirect('/meducvn-trac-nghiem-giai-phau-phuc-mac-so-01.html', '/trac-nghiem-giai-phau-2-v1');
checkStorefrontRedirect('/meducvn-trac-nghiem-noi-khoa-ho-hap', null, 'POST');
echo "Storefront redirect checks passed.\n";
