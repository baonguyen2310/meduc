<?php
declare(strict_types=1);

namespace App\Lib;

use Cake\Datasource\ConnectionManager;

/** A layout changes only what is displayed. Answers retain the original question index and option value. */
final class QuizAttemptLayout
{
    private const JSON_FLAGS = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR;

    public static function start(array $quiz): array
    {
        $snapshot = json_encode($quiz, self::JSON_FLAGS);
        $revision = hash('sha256', $snapshot);
        ConnectionManager::get('default')->execute(
            'INSERT INTO quiz_attempt_versions (quiz_id, revision, quiz) VALUES (:quiz, :revision, :snapshot)
             ON DUPLICATE KEY UPDATE revision=VALUES(revision)',
            ['quiz' => $quiz['id'], 'revision' => $revision, 'snapshot' => $snapshot]
        );

        return ['revision' => $revision, 'questions' => self::displayOrder($quiz['questions'])];
    }

    /** Keep source indices and values intact, even when only some questions can be shuffled. */
    public static function displayOrder(array $items): array
    {
        $order = array_keys($items);
        if (!array_filter($items, [self::class, 'referencesOtherQuestions'])) shuffle($order);

        $questions = [];
        foreach ($order as $index) {
            $question = $items[$index];
            $options = array_column($question['options'], 0);
            if (!self::referencesOptionPositions($question)) shuffle($options);
            $questions[] = ['index' => $index, 'options' => $options];
        }
        return $questions;
    }

    public static function parse($value): ?array
    {
        if (!is_string($value)) return null;
        $layout = json_decode($value, true);
        if (!is_string($layout['revision'] ?? null) || !preg_match('/^[a-f0-9]{64}$/D', $layout['revision'])
            || empty($layout['questions']) || !is_array($layout['questions'])) return null;
        return $layout;
    }

    /** Load the canonical version for this layout, including after the source quiz has been edited. */
    public static function quiz(int $quizId, array $layout): ?array
    {
        $snapshot = ConnectionManager::get('default')->execute(
            'SELECT quiz FROM quiz_attempt_versions WHERE quiz_id=:quiz AND revision=:revision',
            ['quiz' => $quizId, 'revision' => $layout['revision']]
        )->fetchColumn(0);
        $quiz = is_string($snapshot) ? json_decode($snapshot, true) : null;
        if (!$quiz || !self::matches($layout['questions'], $quiz['questions'])) return null;
        return $quiz;
    }

    public static function forAnswer(int $id, int $customer, int $product, int $quiz): ?array
    {
        $row = ConnectionManager::get('default')->execute(
            'SELECT a.id, l.layout FROM quizs_answer a LEFT JOIN quiz_attempt_layouts l ON l.quiz_answer_id=a.id
             WHERE a.id=:id AND a.customer_id=:customer AND a.product_id=:product AND a.quiz_id=:quiz AND a.deleted=0',
            ['id' => $id, 'customer' => $customer, 'product' => $product, 'quiz' => $quiz]
        )->fetch('assoc');
        return $row ?: null;
    }

    public static function save(int $answerId, array $layout): void
    {
        ConnectionManager::get('default')->insert('quiz_attempt_layouts', [
            'quiz_answer_id' => $answerId, 'layout' => json_encode($layout, self::JSON_FLAGS),
        ]);
    }

    private static function matches(array $order, array $questions): bool
    {
        if (count($order) !== count($questions) || array_keys($order) !== array_keys($questions)) return false;
        $used = [];
        foreach ($order as $entry) {
            $index = $entry['index'] ?? null;
            $options = $entry['options'] ?? null;
            if (!is_int($index) || !isset($questions[$index]) || isset($used[$index]) || !is_array($options)
                || array_values($options) !== $options) return false;
            $expected = array_column($questions[$index]['options'], 0);
            sort($expected);
            sort($options);
            if ($options !== $expected) return false;
            $used[$index] = true;
        }
        return true;
    }

    private static function referencesOtherQuestions(array $question): bool
    {
        $stem = self::text($question['question'] . ' ' . $question['note']);
        return (bool)preg_match('~\bcâu\s+(?:(?:liền\s+)?(?:trước|trên)|tiếp\s+theo|kế\s+tiếp|\d+\s*(?:đến|tới|[-–])\s*(?:câu\s+)?\d+)\b|\b\d+\s+câu\s+(?:hỏi\s+)?(?:sau|dưới\s+đây|tiếp\s+theo)\b|\b(?:theo|dựa\s+vào|trả\s+lời|như|ở|tại|trong)\s+(?:các\s+)?câu\s+(?:hỏi\s+)?(?:số\s+)?\d+\b~iu', $stem);
    }

    private static function referencesOptionPositions(array $question): bool
    {
        $stem = self::text($question['question'] . ' ' . $question['note']);
        $relative = '~\b(?:tất\s+cả|toàn\s+bộ|cả\s+(?:hai|ba|bốn|[2-5])|không\s+(?:có|ý|câu|đáp\s+án|phương\s+án))\b[^.!?]{0,70}\b(?:trên|dưới)\b|\b(?:all|none|both)\s+(?:of\s+)?(?:the\s+)?(?:above|below)\b~iu';
        $letter = '~\b(?:đáp\s+án|phương\s+án|lựa\s+chọn|options?|choices?)\s*(?:(?:đúng|sai|là|correct|incorrect|is)\s*){0,2}[:(]?\s*[a-z]\b~iu';
        $combination = '~^(?:(?:chỉ|cả|câu|các|ý|đáp\s+án|phương\s+án|both|only)\s+)*\(?[a-z]\)?(?:\s*(?:[,;+&/]|\bvà\b|\bhoặc\b|\band\b|\bor\b)\s*\(?[a-z]\)?)+\s*(?:(?:đều\s+)?(?:đúng|sai|correct|incorrect))?[.!]?$~iu';
        // A reference can be just part of a sentence, e.g. "Cả A và B đều có đáp ứng ...".
        $pair = '~\b[a-e]\)?\s*(?:[,;+&/]|\bvà\b|\bhoặc\b|\band\b|\bor\b)\s*\(?[a-e]\b~iu';
        if (preg_match($letter, $stem) || preg_match($relative, $stem) || preg_match($pair, $stem)) return true;
        foreach ($question['options'] as [, $html]) {
            $option = self::text($html);
            if (preg_match($relative, $option) || preg_match($combination, $option)
                || preg_match($letter, $option) || preg_match($pair, $option)) return true;
        }

        $parts = $question['explanation_parts'];
        if ($parts) {
            $explanations = array_merge([$parts['concept']], array_column($parts['options'], 'reason'));
        } else {
            $explanations = [$question['explain']];
        }
        foreach ($explanations as $html) {
            $text = self::text($html);
            if (preg_match($letter, $text) || preg_match($relative, $text) || preg_match($pair, $text)
                || preg_match('~^[A-Z][.)]\s+~m', $text)) return true;
        }
        return false;
    }

    private static function text(string $html): string
    {
        $html = preg_replace('~</(?:p|div|li)>|<br\s*/?>~iu', "\n", $html);
        return trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }
}
