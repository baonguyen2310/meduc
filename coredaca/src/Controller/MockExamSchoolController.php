<?php
declare(strict_types=1);

namespace App\Controller;

use App\Lib\MockExamSchools;
use Cake\Datasource\ConnectionManager;
use Cake\Http\Response;
use Cake\ORM\TableRegistry;

class MockExamSchoolController extends AppController
{
    public function initialize(): void
    {
        parent::initialize();
        $this->get_structure_layout = false;
        $this->autoRender = false;
    }

    public function preference(): Response
    {
        $this->request->allowMethod(['get', 'post']);
        $response = $this->response->withType('application/json')->withHeader('Cache-Control', 'private, no-store');
        $member = $this->request->getSession()->read(MEMBER) ?: [];
        $customer = (int)($member['id'] ?? 0);
        if ($customer && !TableRegistry::get('Customers')->exists(['id' => $customer, 'deleted' => 0, 'status' => 1])) {
            $customer = 0;
        }

        $db = ConnectionManager::get('default');
        if ($this->request->is('post')) {
            if (!$customer) return $response->withStatus(401)->withStringBody('{}');
            $expected = filter_var($this->request->getData('expected_customer_id'), FILTER_VALIDATE_INT);
            if ($expected !== $customer) return $response->withStatus(409)->withStringBody('{}');
            $school = $this->request->getData('school');
            if (!is_string($school) || !isset(MockExamSchools::LABELS[$school])) {
                return $response->withStatus(422)->withStringBody('{}');
            }
            $db->execute(
                'INSERT INTO customer_mock_exam_preferences (customer_id, school_code) VALUES (?, ?)
                 ON DUPLICATE KEY UPDATE school_code=VALUES(school_code)', [$customer, $school]
            );
        } else {
            $school = $customer ? $db->execute(
                'SELECT school_code FROM customer_mock_exam_preferences WHERE customer_id=?', [$customer]
            )->fetchColumn(0) : '';
        }

        return $response->withStringBody(json_encode([
            'customer_id' => $customer,
            'school' => isset(MockExamSchools::LABELS[(string)$school]) ? $school : '',
        ]));
    }
}
