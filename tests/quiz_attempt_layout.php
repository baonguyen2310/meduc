<?php
declare(strict_types=1);

use App\Lib\QuizAttemptLayout;

require_once dirname(__DIR__) . '/coredaca/src/Lib/QuizAttemptLayout.php';

$basic = [
    'question' => 'Chọn câu trả lời đúng.', 'note' => '', 'explain' => '',
    'explanation_parts' => null, 'answer' => 3,
    'options' => [[1, 'Một'], [3, 'Hai'], [4, 'Ba'], [5, 'Bốn']],
];
$items = array_fill(0, 10, $basic);
$items[0]['options'][3][1] = 'A và B, vì lý do khác.';
$items[1]['options'][3][1] = '<p>Cả A&nbsp;và B đều có đáp ứng.</p>';
$items[2]['options'][3][1] = 'Tất cả các ý trên';
$items[3]['note'] = 'So sánh (A) và (C) trước khi chọn.';
$items[4]['explain'] = 'Vì A, C đều sai.';
$items[5]['explanation_parts'] = ['concept' => '', 'options' => [['reason' => 'Cả A và B đều đúng.']]];
$seen = [];
$options = [];
for ($try = 0; $try < 15; $try++) {
    $layout = QuizAttemptLayout::displayOrder($items);
    $indices = array_column($layout, 'index');
    $seen[implode(',', $indices)] = true;
    sort($indices);
    if ($indices !== array_keys($items)) throw new RuntimeException('Missing or duplicate question');
    foreach ($layout as $entry) {
        $order = $entry['options'];
        if ($entry['index'] < 6 && $order !== [1, 3, 4, 5]) throw new RuntimeException('Changed a referenced option');
        if ($entry['index'] === 6) $options[implode(',', $order)] = true;
        sort($order);
        if ($order !== [1, 3, 4, 5]) throw new RuntimeException('Changed the available values');
    }
}
if (count($seen) < 2 || count($options) < 2) throw new RuntimeException('No variation in independent questions');
$items[9]['question'] = 'Dựa vào tình huống ở câu 9, chọn phương án đúng.';
if (array_column(QuizAttemptLayout::displayOrder($items), 'index') !== array_keys($items)) {
    throw new RuntimeException('Changed the order of linked questions');
}
echo "Quiz shuffling checks passed.\n";
