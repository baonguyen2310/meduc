<?php

namespace App\Controller;

use App\Lib\QuizAttemptLayout;
use App\Lib\QuizQuestions;
use App\Log\StudentRequestLog;
use Cake\Datasource\ConnectionManager;

class QuizsAnswerController extends AppController {

    public function initialize(): void
    {
        parent::initialize();
    }

	public function add() 
	{
        $this->layout = false;
        $this->autoRender = false;

        $data = !empty($this->request->getData()) ? $this->request->getData() : [];
        if(!$this->getRequest()->is('post') || empty($data)){
            $log = StudentRequestLog::forRequest($this->request);
            if ($log) {
                $log->markFailure('quiz_submission_invalid');
            }
            $this->responseJson([MESSAGE => __d('template', 'du_lieu_khong_hop_le')]);
        }

        $add_quiz_answer = $this->loadComponent('QuizAnswer')->addQuizAnswer($data);

        $this->responseJson($add_quiz_answer);
    }

    /** Get the original quiz or one saved review. Starting a new attempt uses POST. */
    public function player($product_id = null, $quiz_id = null)
    {
        $this->layout = false;
        $this->autoRender = false;

        $member = $this->getRequest()->getSession()->read(MEMBER);
        $access = $this->loadComponent('QuizAnswer')->courseQuizAccess(is_array($member) ? $member : [], intval($product_id), intval($quiz_id));
        // Even a free quiz starts only after account authentication; never send guest question/answer data.
        $quiz = !empty($access['allowed']) && !empty($member['id']) ? QuizQuestions::load(intval($quiz_id), LANGUAGE) : null;
        $status = empty($access['found']) ? 404 : (empty($access['allowed']) ? 403 : (empty($member['id']) ? 401 : (empty($quiz) ? 404 : 200)));
        $reason = $access['reason'] ?? null;
        $failure = null;
        if ($status === 200) {
            $quiz['mode'] = $access['mode'] ?? 'exam';
            if ($this->getRequest()->is('post')) {
                if (!empty($access['shuffle'])) {
                    try {
                        $quiz['attempt_layout'] = QuizAttemptLayout::start($quiz);
                    } catch (\Throwable $error) {
                        $this->log('Could not start quiz #' . (int)$quiz_id, 'error');
                        $reason = 'quiz_layout_failed';
                        $failure = $error;
                        $status = 503;
                    }
                }
            } elseif ($this->getRequest()->getQuery('luot') !== null) {
                $record = QuizAttemptLayout::forAnswer((int)$this->getRequest()->getQuery('luot'), (int)$member['id'], (int)$product_id, (int)$quiz_id);
                if (!$record) {
                    $reason = 'quiz_attempt_unavailable';
                    $status = 404;
                } elseif ($record['layout'] !== null) {
                    $layout = QuizAttemptLayout::parse($record['layout']);
                    $quiz = $layout ? QuizAttemptLayout::quiz((int)$quiz_id, $layout) : null;
                    if ($quiz) {
                        $quiz['attempt_layout'] = $layout;
                    } else {
                        $reason = 'quiz_saved_layout_unavailable';
                        $status = 404;
                    }
                }
            }
        }
        if ($status !== 200) {
            $log = StudentRequestLog::forRequest($this->request);
            if ($log) {
                $log->markFailure($reason ?? $this->quizFailureReason($status), $failure);
            }
        }
        $body = $status === 200 ? [CODE => SUCCESS, DATA => $quiz] : [CODE => ERROR, MESSAGE => $status === 401
            ? 'Đăng nhập hoặc đăng ký tài khoản để làm bài tập miễn phí. Bạn không cần mua khóa học để làm thử.'
            : ($status === 403 ? 'Bài tập này dành cho học viên đã đăng ký khóa học.'
                : ($status === 503 ? 'Chưa mở được lượt làm mới. Bạn thử lại nhé.' : 'Không tìm thấy bài tập.'))];
        if ($status === 401) $body[DATA] = ['login_required' => true];

        return $this->response->withStatus($status)->withType('application/json')->withHeader('Cache-Control', 'private, no-store')
            ->withStringBody(json_encode($body, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
    }

    /** Lịch sử của đúng học viên đang đăng nhập, cho một đề thuộc khóa học mà họ được phép mở. */
    public function history($product_id = null, $quiz_id = null)
    {
        $this->layout = false;
        $this->autoRender = false;

        $productId = intval($product_id);
        $quizId = intval($quiz_id);
        $member = $this->getRequest()->getSession()->read(MEMBER);
        $member = is_array($member) ? $member : [];
        $access = $this->loadComponent('QuizAnswer')->courseQuizAccess($member, $productId, $quizId);
        $quiz = !empty($access['allowed']) ? QuizQuestions::load($quizId, LANGUAGE) : null;
        $status = empty($access['found']) || (!empty($access['allowed']) && empty($quiz)) ? 404 : (empty($access['allowed']) ? 403 : 200);
        if ($status !== 200) {
            $log = StudentRequestLog::forRequest($this->request);
            if ($log) {
                $log->markFailure($access['reason'] ?? $this->quizFailureReason($status));
            }
            $body = [CODE => ERROR, MESSAGE => $status === 403 ? 'Bài tập này dành cho học viên đã đăng ký khóa học.' : 'Không tìm thấy bài tập.'];
        } else {
            $history = [];
            if (!empty($member['id'])) {
                $rows = ConnectionManager::get('default')->execute(
                    'SELECT a.id, a.created, a.answer_total, a.answer_correct, a.answer_correct_percent, a.total_time, a.answers,
                            l.quiz_answer_id IS NOT NULL AS has_layout
                     FROM quizs_answer a LEFT JOIN quiz_attempt_layouts l ON l.quiz_answer_id=a.id
                     WHERE a.deleted=0 AND a.customer_id=:customer AND a.product_id=:product AND a.quiz_id=:quiz
                     ORDER BY a.created DESC, a.id DESC',
                    ['customer' => intval($member['id']), 'product' => $productId, 'quiz' => $quizId]
                )->fetchAll('assoc');
                foreach ($rows as $row) {
                    $answers = json_decode((string)$row['answers'], true);
                    $history[] = [
                        'id' => intval($row['id']),
                        'created' => intval($row['created']),
                        'total' => intval($row['answer_total']),
                        'correct' => intval($row['answer_correct']),
                        'percent' => floatval($row['answer_correct_percent']),
                        'seconds' => intval($row['total_time']),
                        'answers' => is_array($answers) ? $answers : [],
                        'has_layout' => (bool)$row['has_layout'],
                    ];
                }
            }
            $body = [CODE => SUCCESS, DATA => $history];
        }

        return $this->response->withStatus($status)->withType('application/json')->withHeader('Cache-Control', 'private, no-store')
            ->withStringBody(json_encode($body, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
    }

    private function quizFailureReason(int $status): string
    {
        switch ($status) {
            case 401: return 'quiz_sign_in_required';
            case 403: return 'quiz_enrollment_required';
            default: return 'quiz_questions_unavailable';
        }
    }
}
