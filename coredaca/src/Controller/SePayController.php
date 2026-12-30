<?php
declare(strict_types=1);
namespace App\Controller;

use App\Service\CheckoutContact;
use App\Service\CommerceNotifications;
use App\Service\SePay;
use App\Service\SePayCheckout;

class SePayController extends AppController
{
    public function initialize(): void
    {
        parent::initialize();
        $this->get_structure_layout = false;
        $this->autoRender = false;
    }

    private function service(): SePayCheckout
    {
        return new SePayCheckout(
            function ($order) { return $this->loadComponent('Admin.Order')->saveOrder($order); },
            function ($payment, $id = null) { return $this->loadComponent('Admin.Payment')->savePayment($payment, $id); }
        );
    }

    private function json(int $status, array $result)
    {
        return $this->response->withStatus($status)->withType('application/json')->withHeader('Cache-Control', 'private, no-store')
            ->withStringBody(json_encode($result, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    private function buyer(callable $action)
    {
        $member = $this->request->getSession()->read(MEMBER);
        $customer = CheckoutContact::customer((int)($member['id'] ?? 0));
        if (!$customer || (int)$customer['status'] !== 1) return $this->json(401, ['message'=>'Vui lòng đăng nhập để xem đơn hàng.']);
        try {
            return $this->json(200, ['code'=>'success', 'data'=>$action($customer)]);
        } catch (\InvalidArgumentException $error) {
            return $this->json(422, ['message'=>$error->getMessage()]);
        }
    }

    public function prepare()
    {
        $this->request->allowMethod(['post']);
        return $this->buyer(function ($customer) {
            $data = (array)$this->request->getData();
            $token = $data['token'] ?? '';
            $registration = is_string($token) && $token !== ''
                ? ($this->request->getSession()->read('CoursePrice.tokens')[$token] ?? null) : null;
            return SePayCheckout::prepare($customer, $data, is_array($registration) ? $registration : null);
        });
    }

    public function status()
    {
        $this->request->allowMethod(['get']);
        return $this->buyer(function ($customer) {
            $code = $this->request->getQuery('code');
            return SePayCheckout::status(is_string($code) ? $code : '', (int)$customer['id']);
        });
    }

    public function report()
    {
        $this->request->allowMethod(['post']);
        return $this->buyer(function ($customer) {
            $code = $this->request->getData('code');
            $result = $this->service()->report(is_string($code) ? $code : '', (int)$customer['id']);
            if ($result['state'] === 'reported') $this->notify($result, 'reported');
            unset($result['order_id']);
            return $result;
        });
    }

    /** Only this server-to-server route is outside the browser CSRF scope. */
    public function webhook()
    {
        $this->request->allowMethod(['post']);
        $key = SePay::config()['key'];
        if ($key === '') return $this->json(503, ['success'=>false]);
        $body = (string)$this->request->getBody();
        if (strlen($body) > 65536 || !SePay::verify($body, $this->request->getHeaderLine('X-SePay-Timestamp'),
            $this->request->getHeaderLine('X-SePay-Signature'), $key)) {
            return $this->json(401, ['success'=>false]);
        }
        $event = json_decode($body, true);
        if (!is_array($event) || !isset($event['id'])) return $this->json(400, ['success'=>false]);
        try {
            $result = $this->service()->receive($event);
        } catch (\Throwable $error) {
            $this->log('SePay retry tx=' . (int)$event['id'] . ' ' . get_class($error) . ' ' . basename($error->getFile()) . ':' . $error->getLine(), 'error');
            return $this->json(503, ['success'=>false]);
        }
        if ($result['result'] === 'settled') {
            $this->notify($result, 'approved');
        } elseif (!in_array($result['result'], ['duplicate', 'ignored'], true)) {
            $this->log('SePay review tx=' . (int)$event['id'] . ' reason=' . $result['result'], 'warning');
        }
        return $this->json(200, ['success'=>true]);
    }

    private function notify(array $result, string $event): void
    {
        $send = function ($data) { return $this->loadComponent('Email')->sendEmail($data); };
        $id = $result['order_id'];
        CommerceNotifications::purchase($id, $event, $send);
    }
}
