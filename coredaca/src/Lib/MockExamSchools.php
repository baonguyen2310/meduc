<?php
declare(strict_types=1);

namespace App\Lib;

final class MockExamSchools
{
    // Keep these codes stable when changing a displayed school name.
    public const LABELS = [
        'khoa-hoc-suc-khoe' => 'Khoa học Sức khỏe',
        'ktyd-da-nang' => 'KTYD Đà Nẵng',
        'y-buon-ma-thuot' => 'Y Buôn Ma Thuột',
        'y-can-tho' => 'Y Cần Thơ',
        'y-duoc-hue' => 'Y Dược Huế',
        'y-dai-nam' => 'Y Đại Nam',
        'y-ha-noi' => 'Y Hà Nội',
        'y-hai-phong' => 'Y Hải Phòng',
        'y-ho-chi-minh' => 'Y Hồ Chí Minh',
        'y-hong-bang' => 'Y Hồng Bàng',
        'y-nam-can-tho' => 'Y Nam Cần Thơ',
        'y-nguyen-tat-thanh' => 'Y Nguyễn Tất Thành',
        'y-pham-ngoc-thach' => 'Y Phạm Ngọc Thạch',
        'y-thai-binh' => 'Y Thái Bình',
        'y-thai-nguyen' => 'Y Thái Nguyên',
        'y-tra-vinh' => 'Y Trà Vinh',
        'y-vinh' => 'Y Vinh',
        'y-vo-truong-toan' => 'Y Võ Trường Toản',
    ];

    public static function code(string $label): string
    {
        $code = array_search(trim($label), self::LABELS, true);
        return $code === false ? '' : $code;
    }
}
