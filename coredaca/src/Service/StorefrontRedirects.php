<?php
declare(strict_types=1);

namespace App\Service;

/** Public page aliases only. Individual exams, lessons and purchases have their own access rules. */
final class StorefrontRedirects
{
    private const PAGES = [
        '/danh-sach-khoa-hoc' => '/khoa-hoc',
        '/cac-khoa-hoc-nen-mua' => '/khoa-hoc',
        '/member/classroom' => '/khoa-hoc-da-dang-ky',
        '/giang-vien' => '/doi-ngu-giang-vien',
        '/khoa-luyen-thi' => '/trac-nghiem',
        '/danh-sach-de-thi' => '/trac-nghiem',
        '/de-thi' => '/trac-nghiem',
        '/meducvn-trac-nghiem-noi-khoa-ho-hap' => '/trac-nghiem-noi-benh-ly-v1',
        '/meducvn-trac-nghiem-noi-khoa-than-tiet-nieu' => '/trac-nghiem-noi-benh-ly-v1',
        '/meducvn-trac-nghiem-ngoai-khoa-kham-bung-ngoai-khoa' => '/trac-nghiem-ngoai-co-so-v1',
        '/meducvn-trac-nghiem-ngoai-khoa-hoi-chung-vang-da-tac-mat-ngoai-khoa' => '/trac-nghiem-ngoai-benh-ly-v1',
        '/meducvn-trac-nghiem-giai-phau-phuc-mac-so-01' => '/trac-nghiem-giai-phau-2-v1',
        '/meducvn-trac-nghiem-giai-phau-vung-dau-mat-co-so-01' => '/trac-nghiem-giai-phau-1-v1',
        '/meducvn-trac-nghiem-giai-phau-vung-dau-mat-co-so-02' => '/trac-nghiem-giai-phau-1-v1',
        '/meducvn-trac-nghiem-giai-phau-vung-dau-mat-co-so-so-03' => '/trac-nghiem-giai-phau-1-v1',
        '/meducvn-trac-nghiem-giai-phau-chi-duoi-so-01' => '/trac-nghiem-giai-phau-1-v1',
        '/meducvn-trac-nghiem-giai-phau-chi-duoi-so-02' => '/trac-nghiem-giai-phau-1-v1',
        '/meducvn-trac-nghiem-giai-phau-chi-duoi-so-03' => '/trac-nghiem-giai-phau-1-v1',
        '/meducvn-trac-nghiem-giai-phau-chi-tren-01' => '/trac-nghiem-giai-phau-1-v1',
        '/meducvn-trac-nghiem-giai-phau-chi-tren-02' => '/trac-nghiem-giai-phau-1-v1',

        '/trang-thu-vien' => '/tai-lieu-hoc-tap',
        '/danh-sach-tai-lieu-hoc-tap' => '/tai-lieu-hoc-tap',
        '/danh-sach-cuon-sach' => '/sach-y-khoa',
        '/danh-sach-thiet-bi-y-te' => '/thiet-bi-y-te',
        '/danh-sach-blog' => '/blog',
        '/danh-sach-blog-mon-hoc' => '/blog-mon-hoc',
        '/bai-viet' => '/blog',
        // The homepage uses the same contact form. /lien-he-hop-tac only has a newsletter signup.
        '/lien-he' => '/#tu-van',

        // Old CMS language variants point straight to the active page, never through a second alias.
        '/products' => '/khoa-hoc',
        '/cn-products' => '/khoa-hoc',
        '/products-1' => '/sach-y-khoa',
        '/cn-products-1' => '/sach-y-khoa',
        '/products-1-1' => '/thiet-bi-y-te',
        '/cn-products-1-1' => '/thiet-bi-y-te',
        '/products-1-1-1' => '/blog',
        '/cn-products-1-1-1' => '/blog',
        '/page-news' => '/blog',
        '/page-news-1' => '/tai-lieu-hoc-tap',
        '/page-gallery' => '/tai-lieu-hoc-tap',
        '/search' => '/tim-kiem',
        '/wishlist' => '/yeu-thich',
        '/compare' => '/so-sanh-san-pham',
        '/contact' => '/#tu-van',
    ];

    // A former category may now cover several subjects, e.g. Giải phẫu 1 and Giải phẫu 2.
    private const EXAM_FILTERS = [
        '/de-thi-giai-phau' => 'Giải phẫu',
        '/de-thi-sinh-ly' => 'Sinh lý',
        '/de-thi-hoa-sinh' => 'Hóa sinh',
        '/de-thi-tieng-anh-y-khoa' => 'Tiếng Anh',
        '/de-thi-noi-khoa' => 'Nội',
        '/de-thi-ngoai-khoa' => 'Ngoại',
    ];

    public static function isAlias(string $path): bool
    {
        return isset(self::PAGES[$path]) || isset(self::EXAM_FILTERS[$path]);
    }

    public static function destination(string $method, string $path, string $query = ''): ?string
    {
        if ($method !== 'GET' && $method !== 'HEAD') {
            return null;
        }

        // Match the CMS's legacy suffixes, but never match a prefix of a detail page or API.
        $path = preg_replace('/\.(?:html?|php|aspx?)$/D', '', strtolower(rtrim($path, '/')));
        if (!self::isAlias($path) && $path !== '/khoa-hoc') {
            return null;
        }

        $target = self::PAGES[$path] ?? $path;
        if (isset(self::EXAM_FILTERS[$path])) {
            $target = '/trac-nghiem#course-listing';
            parse_str($query, $filters);
            if (!isset($filters['keyword'])) {
                $query = 'keyword=' . rawurlencode(self::EXAM_FILTERS[$path]) . ($query !== '' ? '&' . $query : '');
            }
        }

        if ($target === '/khoa-hoc') {
            parse_str($query, $filters);
            if (($filters['loai'] ?? null) === 'exam_solution') {
                $target = '/khoa-chua-de';
                // Keep repeated parameters and the original encoding of referral and tracking links.
                $query = implode('&', array_filter(explode('&', $query), static function (string $param): bool {
                    return urldecode(explode('=', $param, 2)[0]) !== 'loai';
                }));
            }
        }
        if ($target === $path) {
            return null;
        }

        [$location, $fragment] = array_pad(explode('#', $target, 2), 2, '');
        return $location . ($query !== '' ? '?' . $query : '') . ($fragment !== '' ? '#' . $fragment : '');
    }
}
