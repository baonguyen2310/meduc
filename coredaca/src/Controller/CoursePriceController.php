<?php
namespace App\Controller;

use App\Service\CheckoutContact;
use App\Service\CommercePurchases;
use App\Service\CoursePricing;
use App\Service\Vouchers;
use Cake\ORM\TableRegistry;
use Cake\Http\Exception\NotFoundException;

class CoursePriceController extends AppController
{
    public function initialize(): void { parent::initialize(); $this->get_structure_layout=false; }

    private function priceListsForDisplay(): array
    {
        return array_map(static function (array $list): array {
            if ($list['course_type'] === 'quiz') {
                $list['course_label'] = 'Gói đề thi';
                if (in_array($list['name'], ['Khoá trắc nghiệm', 'Khóa trắc nghiệm'], true)) {
                    $list['name'] = 'Đề thi';
                }
            }
            return $list;
        }, CoursePricing::lists(true));
    }

    public function index($slug=null)
    {
        $lists=$this->priceListsForDisplay();
        $from=(int)$this->request->getQuery('mon');
        if (!$slug && $from) {
            $l=CoursePricing::get(CoursePricing::courseListId($from));
            if ($l && (int)$l['status']===1) return $this->redirect('/bang-bao-gia/'.$l['slug'].'?mon='.$from);
        }
        $list=null;
        foreach($lists as $l) if ($slug ? $l['slug']===$slug : !$list) $list=$l;
        if ($slug && !$list) throw new NotFoundException('Bảng giá không còn mở.');
        $packages=$list?CoursePricing::packages((int)$list['id']):[];
        $courses=$list?CoursePricing::courses((int)$list['id'],true):[];
        $ids=array_column($courses,'id'); if (!in_array($from,$ids)) $from=0;
        $member=$this->request->getSession()->read(MEMBER)?:[];
        $customer=!empty($member['id']) ? TableRegistry::get('Customers')->find()->where(['id'=>(int)$member['id'],'deleted'=>0])->enableHydration(false)->first() : [];
        $recommended_year=(string)($customer['student_year']??'');
        if (!in_array($recommended_year,['1','2','3','4','5','6','graduate'],true)) {
            $source=null; foreach ($courses as $c) if ((int)$c['id']===$from) $source=$c;
            $recommended_year=(string)($source['years'][0]??'');
        }
        $catalog_json=json_encode(array_values($courses),JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT);
        $blocks=[];
        foreach (['6bcghom','fcm8r16','mv6ky0z','awlj4fk'] as $code) {
            $b=TableRegistry::get('TemplatesBlock')->getInfoBlock($code);
            if (!empty($b['status'])) { $b['data_block']=$this->loadComponent('Block')->getDataBlock($b); $blocks[$code]=$b; }
        }
        $this->set(compact('lists','list','packages','courses','from','member','customer','blocks','recommended_year','catalog_json'));
        $this->set('gift_downloads', \App\Service\PurchaseGifts::COURSE_DOWNLOADS);
        $this->set('gift_quiz_months', \App\Service\PurchaseGifts::COURSE_QUIZ_MONTHS);
        $this->set('title_for_layout',($list?$list['name']:'Bảng báo giá').' | MedUC');
        $this->set('data_init',['device'=>DEVICE,'member'=>$member,'template'=>['code'=>CODE_TEMPLATE,'url'=>URL_TEMPLATE]]);
        $this->viewBuilder()->setLayout('course_pricing');
    }

    public function links()
    {
        $this->autoRender=false;
        $map=[]; $boards=[];
        foreach($this->priceListsForDisplay() as $l) {
            $courses=CoursePricing::courses((int)$l['id']);
            $packages=CoursePricing::packages((int)$l['id']);
            $boards[]=['id'=>(int)$l['id'],'name'=>$l['name'],'slug'=>$l['slug'],'kind'=>$l['course_type'],'label'=>$l['course_label'],'catalog_url'=>$l['catalog_url'],
                'courses'=>array_map('intval',array_column($courses,'id')),
                'packages'=>array_map(function($p){return ['id'=>(int)$p['id'],'name'=>$p['name'],'count'=>(int)$p['course_count'],'amount'=>(int)$p['amount']];},$packages)];
            foreach($courses as $c) $map[$c['id']]='/bang-bao-gia/'.$l['slug'].'?mon='.$c['id'];
        }
        $json=json_encode(['links'=>$map,'boards'=>$boards],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_QUOT|JSON_HEX_APOS);
        $js='window.MeducCourseCart && window.MeducCourseCart.configure('.$json.');';
        return $this->response->withType('application/javascript')->withHeader('Cache-Control','no-store')->withStringBody($js);
    }

    public function checkoutContext()
    {
        $this->autoRender=false;
        if (!$this->request->is('get')) return $this->json(405,'Phương thức không hợp lệ.');
        $session=$this->request->getSession();
        $member=$session->read(MEMBER)?:[];
        $customer=!empty($member['id']) ? TableRegistry::get('Customers')->find()->where(['id'=>(int)$member['id'],'deleted'=>0])->enableHydration(false)->first() : null;
        $boards=[];
        foreach($this->priceListsForDisplay() as $l) {
            $courses=CoursePricing::courses((int)$l['id'],true);
            $boards[]=['id'=>(int)$l['id'],'name'=>$l['name'],'slug'=>$l['slug'],'kind'=>$l['course_type'],'label'=>$l['course_label'],'catalog_url'=>$l['catalog_url'],
                'courses'=>array_map('intval',array_column($courses,'id')),
                'course_data'=>array_map(function($c){return ['id'=>(int)$c['id'],'name'=>$c['name'],'url'=>$c['url'],'image'=>$c['image']];},$courses),
                'packages'=>array_map(function($p){return ['id'=>(int)$p['id'],'name'=>$p['name'],'count'=>(int)$p['course_count'],'amount'=>(int)$p['amount'],'price'=>(int)$p['price'],'months'=>(int)$p['duration_months'],'credits'=>(int)$p['credit_count'],'bonus'=>(int)$p['bonus_count']];},CoursePricing::packages((int)$l['id']))];
        }
        $legacy=[];
        foreach((array)($session->read(CART)['items']??[]) as $itemId=>$item) {
            if (!empty($item['product_id'])) $legacy[]=['item_id'=>(int)$itemId,'product_id'=>(int)$item['product_id'],'quantity'=>max(1,(int)($item['quantity']??1))];
        }
        return $this->json(200,'Thông tin giỏ khóa học.',['member'=>(bool)$customer,'phone'=>(string)($customer['phone']??''),'token'=>$this->request->getQuery('checkout')==='1'?CoursePricing::registrationToken($session):'','boards'=>$boards,'legacy'=>$legacy]);
    }

    public function create()
    {
        $this->autoRender = false;
        if (!$this->request->is('post')) return $this->json(405, 'Phương thức không hợp lệ.');
        $session = $this->request->getSession();
        $member = $session->read(MEMBER) ?: [];
        $customerId = (int)($member['id'] ?? 0);
        if (!$customerId) return $this->json(401, 'Vui lòng đăng nhập để đăng ký gói học.');

        $data = $this->request->getData();
        $token = is_string($data['token'] ?? null) ? $data['token'] : '';
        $done = $session->read('CoursePrice.completed') ?: [];
        $completed = $done[$token] ?? [];
        if (($completed['customer_id'] ?? 0) === $customerId) {
            if (isset($completed['amount']) && $completed['amount'] !== filter_var($data['voucher_expected_amount'] ?? null, FILTER_VALIDATE_INT)) {
                return $this->json(409, 'Đơn đã được tạo theo số tiền ban đầu. Vui lòng tải lại trang để kiểm tra.');
            }
            unset($completed['customer_id'], $completed['selection']);
            return $this->json(200, 'Đơn đăng ký đã được tạo.', $completed);
        }

        $tokens = $session->read('CoursePrice.tokens') ?: [];
        $pending = $tokens[$token] ?? null;
        $inline = is_array($pending);
        if (($inline && $pending['selection']['customer_id'] !== $customerId)
            || (!$inline && (!is_int($pending) || $pending < time() - 7200))) {
            return $this->json(422, 'Phiên đăng ký đã hết hạn. Vui lòng tải lại trang.');
        }

        try {
            $selection = $inline ? $pending['selection'] : $data;
            $courseIds = $selection['course_ids'] ?? [];
            $quote = CoursePricing::quote((int)($selection['package_id'] ?? 0), is_array($courseIds) ? $courseIds : []);
            $customer = CheckoutContact::customer($customerId);
            if (!$customer) return $this->json(401, 'Tài khoản không còn hoạt động.');
            if ($inline) {
                if (!filter_var($data['voucher_expected_amount'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])) {
                    throw new \InvalidArgumentException('Vui lòng kiểm tra lại số tiền thanh toán.');
                }
                $customer = array_replace($customer, CheckoutContact::validate($data, $customer));
            }
            $purchase = CommercePurchases::create($customer, $quote, function ($payload) {
                return $this->loadComponent('Admin.Order')->saveOrder($payload);
            }, [], Vouchers::checkoutInput($data), $inline ? $pending['reference'] : null);

            $document = $purchase['kind'] === 'document';
            $result = ['redirect' => $document ? '/document-download/payment/' . $purchase['public_code']
                : '/order/checkout?code=' . rawurlencode($purchase['order_code'])];
            $done[$token] = $result + ['customer_id' => $customerId];
            if ($inline) {
                $result += ['order_code' => $purchase['order_code'], 'amount' => (int)$purchase['amount'],
                    'transfer_url' => $document ? '/document-download/transfer/' . $purchase['public_code'] : '/order/checkout/process'];
                $done[$token] += $result + ['selection' => $selection];
            }
            $session->write('CoursePrice.completed', array_slice($done, -10, null, true));
            unset($tokens[$token]);
            $session->write('CoursePrice.tokens', $tokens);
            return $this->json(200, 'Đã tạo đơn đăng ký.', $result);
        } catch(\InvalidArgumentException $e) { return $this->json(422,$e->getMessage()); }
        catch(\Throwable $e) { $this->log('Course price checkout: '.$e->getMessage(),'error');return $this->json(500,'Chưa tạo được đơn đăng ký. Vui lòng thử lại.'); }
    }

    private function json(int $status,string $message,array $data=[])
    { return $this->response->withStatus($status)->withType('application/json')->withHeader('Cache-Control','private, no-store')->withStringBody(json_encode(['code'=>$status===200?'success':'error','message'=>$message,'data'=>$data],JSON_UNESCAPED_UNICODE)); }
}
