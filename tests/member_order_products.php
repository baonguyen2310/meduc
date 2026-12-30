<?php
declare(strict_types=1);

use App\Service\MemberOrderProducts;
require_once dirname(__DIR__) . '/coredaca/src/Service/MemberOrderProducts.php';

$quiz = MemberOrderProducts::receipt([
    'package' => ['name'=>'3 tháng','course_type'=>'quiz','duration_months'=>3],
    'courses' => [['id'=>17, 'name'=>'Nội bệnh lý'], ['id'=>15,'name'=>'Giải phẫu 1']],
]);
if ($quiz['names'][15] !== 'Giải phẫu 1' || $quiz['details'] !== '3 tháng') {
    throw new RuntimeException('Missing historical course title or duplicate duration.');
}
$package = MemberOrderProducts::receipt([
    'package'=>['name'=>'Gói một môn','duration_months'=>36,'course_type'=>'knowledge'],
    'purchase_gifts'=>[['download_credits'=>5,'subject_name'=>'Hóa học','quiz_months'=>3]],
]);
if ($package['details'] !== 'Gói một môn · 36 tháng · Tặng 5 lượt tải · Tặng 3 tháng trắc nghiệm Hóa học') {
    throw new RuntimeException('Missing package benefits.');
}
if (MemberOrderProducts::receipt([])['details'] !== '' ||
    MemberOrderProducts::receipt(['package'=>['name'=>'5 lượt tải']])['details'] !== '5 lượt tải') {
    throw new RuntimeException('Legacy or download order.');
}
echo "Member order snapshots passed.\n";
