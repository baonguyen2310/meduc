<?php

namespace App\Controller;

use Cake\Event\EventInterface;
use Cake\ORM\TableRegistry;
use Cake\Datasource\ConnectionManager;
use App\Lib\Payment\NhPayment;
use App\Service\CheckoutContact;
use App\Service\CoursePricing;
use App\Service\ProductOffers;
use App\Service\Vouchers;

class OrderController extends AppController {

    public function initialize(): void
    {
        parent::initialize();
    }

    public function beforeFilter(EventInterface $event)
    {
        parent::beforeFilter($event);

        // Document download invoices are private and use their own transfer-report flow.
        $code=(string)($this->request->getQuery('code')?:$this->request->getData('code')?:'');
        $download=\App\Service\DocumentDownloads::byOrderCode($code);
        $commerce=\App\Service\CommercePurchases::installed()?\App\Service\CommercePurchases::db()->execute("SELECT public_code,customer_id FROM commerce_purchases p JOIN orders o ON o.id=p.order_id WHERE o.code=? AND p.kind='document'",[$code])->fetch('assoc'):null;
        if($commerce)$download=['code'=>$commerce['public_code'],'customer_id'=>$commerce['customer_id']];
        if($download){
            $member=$this->request->getSession()->read(MEMBER)?:[];
            if(empty($member['id'])||(int)$member['id']!==(int)$download['customer_id']){
                $this->autoRender=false;
                return $this->response->withStatus(404)->withHeader('Cache-Control','private, no-store')->withStringBody('Không tìm thấy đơn hàng.');
            }
            if($this->request->getParam('action')==='processCheckout'){
                $this->autoRender=false;
                return $this->response->withStatus(409)->withType('application/json')->withStringBody(json_encode(['code'=>'error','message'=>'Vui lòng thanh toán tại trang mua lượt tải tài liệu.'],JSON_UNESCAPED_UNICODE));
            }
            return $this->redirect('/document-download/payment/'.$download['code']);
        }
    }

	public function cartInfo() 
	{
        $session = $this->request->getSession();

        $cart_info = $session->read(CART);
        if(CURRENCY_CODE_DEFAULT != CURRENCY_CODE){
            $cart_info = $this->loadComponent('OrderFrontend')->formatOrderByCurrency($cart_info);
        }

        $this->set('cart_info', $cart_info);
        $this->set('title_for_layout', __d('template', 'thong_tin_gio_hang'));
    }

    public function orderInfo() 
    {
        $post_ajax = false;
        if ($this->request->is('ajax') && $this->getRequest()->is('post')) $post_ajax = true;

        $session = $this->request->getSession();
        $member_session = $session->read(MEMBER);
        $cart_info = $session->read(CART);
        $shipping_info = $session->read(SHIPPING);

        if($post_ajax){
            $data = !empty($this->request->getData()) ? $this->request->getData() : [];
            $view_reload = !empty($data['view_reload']) ? $data['view_reload'] : null;

            // nếu chưa đăng nhập tài khoản thì cập nhật lại thông tin contact theo data truyền vào
            if(empty($member_session)){
                $data_contact = [
                    'full_name' => !empty($data['full_name']) ? trim($data['full_name']) : null,
                    'email' => !empty($data['email']) ? trim($data['email']) : null,
                    'phone' => !empty($data['phone']) ? trim($data['phone']) : null,
                    'address' => !empty($data['address']) ? trim($data['address']) : null,
                    'city_id' => !empty($data['city_id']) ? intval($data['city_id']) : null,
                    'district_id' => !empty($data['district_id']) ? intval($data['district_id']) : null,
                    'ward_id' => !empty($data['ward_id']) ? intval($data['ward_id']) : null,
                    'note' => !empty($data['note']) ? trim($data['note']) : null
                ];

                $session->write(CONTACT, $data_contact);
            }
        }

        $contact_info = $session->read(CONTACT);

        if(empty($cart_info['items'])){
            return $this->showErrorPage([
                STATUS => 511,
                MESSAGE => __d('template', 'da_het_phien_lam_viec_vui_long_chon_lai_san_pham'),
                'title' => __d('template', 'thong_tin_don_hang')
            ]);
        }        

        $member_info = [];
        if(!empty($member_session['id'])) {
            $member_info = TableRegistry::get('Customers')->getDetailCustomer($member_session['id'], [
                'get_list_address' => true,
                'get_point' => true
            ]);
            $member_info = TableRegistry::get('Customers')->formatDataCustomerDetail($member_info);
        }


        // áp dụng 1 phương thức vận chuyển nếu chưa chọn phương thức nào
        $city_id = !empty($contact_info['city_id']) ? intval($contact_info['city_id']) : null;
        if(empty($city_id) && !empty($member_session)){
            $city_id = !empty($member_session['city_id']) ? intval($member_session['city_id']) : null;
        }
        $total_cart = !empty($cart_info['total']) ? intval($cart_info['total']) : null;

        $shipping_methods = $this->loadComponent('Shipping')->getListShippingMethod($city_id, $total_cart);

        $shipping_method_id = !empty($shipping_info['id']) ? $shipping_info['id'] : [];  

        // Cập nhật lại phương thức vận chuyển
        // TH1: có phương thức vận chuyển nhưng chưa chọn || có phương thức vận chuyển và lựa chọn phương thức vận chuyển
        // TH2: khi thay đổi số tiền trong phương thức vận chuyển quản trị cập nhập lại số tiền
        // TH3: xóa phương thức vận chuyển trong quản trị
        if((!empty($shipping_methods) && (empty($shipping_method_id) || empty($shipping_methods[$shipping_method_id]))) || (!empty($shipping_info['fee']) && !empty($shipping_methods[$shipping_method_id]) && $shipping_info['fee'] != $shipping_methods[$shipping_method_id]['fee']) || empty($shipping_methods)){
            $shipping_info = reset($shipping_methods);
            $session->write(SHIPPING, $shipping_info);
        }

        $show_shipping = !empty(TableRegistry::get('ShippingsMethod')->getList(LANGUAGE)) ? true : false;

        $order_info = $this->loadComponent('OrderFrontend')->confirmOrderInfomation();

        $this->set('member_info', $member_info);
        $this->set('order_info', $order_info);
        $this->set('shipping_methods', $shipping_methods);
        $this->set('show_shipping', $show_shipping);

        $this->set('title_for_layout', __d('template', 'thong_tin_don_hang'));

        if ($post_ajax) {
            $this->viewBuilder()->enableAutoLayout(false);
            if(!empty($view_reload)) $this->render($view_reload);
        }
    }

    public function create()
    {
        $this->layout = false;
        $this->autoRender = false;

        $data = !empty($this->request->getData()) ? $this->request->getData() : [];
        if (!$this->getRequest()->is('post')) {
            $this->responseJson([MESSAGE => __d('template', 'phuong_thuc_khong_hop_le')]);
        }

        $result = $this->loadComponent('OrderFrontend')->create($data);
        $this->responseJson($result);        
    }

    public function checkout() 
    {
        $member = $this->request->getSession()->read(MEMBER) ?: [];
        $customer = CheckoutContact::customer((int)($member['id'] ?? 0));
        $this->response = $this->response->withHeader('Cache-Control', 'private, no-store');
        if (!$customer) {
            $this->set('checkout_login_required', true);
            $this->set('title_for_layout', 'Thanh toán | MedUC');
            return;
        }
        $params = $this->request->getQueryParams();

        $code = !empty($params['code']) ? $params['code'] : null;
        if ($code === null && isset($params['goi'])) {
            return $this->packageCheckout($customer, $params);
        }
        if(empty($code)){
            return $this->showErrorPage([
                MESSAGE => __d('template', 'khong_lay_duoc_thong_tin_don_hang'),
                'title' => __d('template', 'thong_tin_don_hang')
            ]);
        }

        // get info order
        $table = TableRegistry::get('Orders');
        $order = $table->findByCode($code)->select('id')->first();
        if (!$order || !TableRegistry::get('OrdersContact')->exists(['order_id'=>$order['id'], 'customer_id'=>$customer['id']])) {
            return $this->showErrorPage([MESSAGE=>'Không tìm thấy đơn hàng của bạn.', 'title'=>'Thanh toán']);
        }
        $order_info = $table->getDetailOrder($order['id'], [
            'get_items' => true,
            'get_contact' => true
        ]);

        $order_info = $table->formatDataOrderDetail($order_info, LANGUAGE);
        if(empty($order_info)){
            return $this->showErrorPage([
                MESSAGE => __d('template', 'khong_lay_duoc_thong_tin_don_hang'),
                'title' => __d('template', 'thong_tin_don_hang')
            ]);
        }

        // format currency
        if(CURRENCY_CODE_DEFAULT != CURRENCY_CODE){
            $order_info = $this->loadComponent('OrderFrontend')->formatOrderByCurrency($order_info);
        }

        // get list payment gateway
        $payment_gateway = TableRegistry::get('PaymentsGateway')->getList(LANGUAGE);
        if(empty($payment_gateway)){
            return $this->showErrorPage([
                MESSAGE => __d('template', 'khong_lay_duoc_thong_tin_cong_thanh_toan'),
                'title' => __d('template', 'thong_tin_don_hang')
            ]);
        }

        // thêm danh sách cổng azpay
        if(!empty($payment_gateway[AZPAY])){
            // one pay
            $payment_gateway[AZPAY . '_' . 1] = [
                'code' => AZPAY . '_' . 1,
                'is_installment' => false,
                'name' => __d('template', 'ten_cong_azpay_01'),
                'name' => __d('template', 'thong_tin_cong_azpay_01'),
            ];

            // onepay trả góp
            // $payment_gateway[AZPAY . '_' . 3] = [
            //     'code' => AZPAY . '_' . 3,
            //     'is_installment' => false,
            //     'name' => __d('template', 'ten_cong_azpay_03'),
            //     'name' => __d('template', 'thong_tin_cong_azpay_03'),
            // ];

            // azpay - momo
            $payment_gateway[AZPAY . '_' . 4] = [
                'code' => AZPAY . '_' . 4,
                'is_installment' => false,
                'name' => __d('template', 'ten_cong_azpay_04'),
                'name' => __d('template', 'thong_tin_cong_azpay_04'),
            ];

            unset($payment_gateway[AZPAY]);
        }

        $this->set('order_info', $order_info);
        $this->set('checkout_customer_id', (int)$customer['id']);
        $this->set('checkout_contact', CheckoutContact::profile($customer, $order_info['contact'] ?? []));
        $this->set('payment_gateway', $payment_gateway);
        $this->set('title_for_layout', __d('template', 'thanh_toan_don_hang'));
    }

    private function packageCheckout(array $customer, array $params)
    {
        $this->request->allowMethod(['get']);
        try {
            $id = filter_var($params['goi'], FILTER_VALIDATE_INT);
            $selection = (array)($params['mon'] ?? []);
            if (!$id || $id < 1 || count(array_filter($selection, 'is_scalar')) !== count($selection)) {
                throw new \InvalidArgumentException('Vui lòng chọn lại gói ở bảng báo giá.');
            }
            $quote = CoursePricing::quote($id, $selection);
        } catch (\InvalidArgumentException $error) {
            return $this->showErrorPage([MESSAGE => $error->getMessage(), 'title' => 'Thanh toán']);
        }

        $reference = is_string($params['ck'] ?? null) ? $params['ck'] : '';
        if ($reference !== '' && \App\Service\SePay::enabled($quote['package']['course_type'])) {
            $invoice = \App\Service\SePayCheckout::invoiceUrl($reference, (int)$customer['id'], $id);
            if ($invoice) return $this->redirect($invoice);
        }
        $registration = CoursePricing::paymentRegistration($this->request->getSession(), (int)$customer['id'], $quote, $reference);
        if (isset($registration['redirect'])) return $this->redirect($registration['redirect']);

        $contactNeedsAttention = false;
        try {
            CheckoutContact::validate([], $customer);
        } catch (\InvalidArgumentException $error) {
            $contactNeedsAttention = true;
        }

        $package = $quote['package'];
        $voucher = Vouchers::quote($customer, $package['course_type'], (int)$quote['amount'], [
            'voucher_auto' => '1',
            'voucher_referral' => $params['a'] ?? '',
            'voucher_study_grant' => ($params['giu_thuong'] ?? '') === '1' ? 0 : null,
        ], false, ProductOffers::packageLines($quote));
        $original = max((int)$package['price'], (int)$quote['amount']);
        $lines = $voucher['discounts'];
        if ($original > $quote['amount']) {
            array_unshift($lines, ['kind' => 'package', 'label' => 'Giảm theo gói', 'amount' => $original - $quote['amount']]);
        }
        $this->set('checkout_package', $quote);
        $this->set('package_images', CoursePricing::courseImages(array_column($quote['courses'], 'item_id')));
        $this->set('package_gifts', \App\Service\PurchaseGifts::courseTerms($quote));
        $this->set('checkout_token', $registration['token']);
        $this->set('payment_reference', $registration['reference']);
        $this->set('package_payment_return', CoursePricing::CATALOGS[$package['course_type']]);
        $this->set('checkout_contact', CheckoutContact::profile($customer));
        $this->set('package_contact_open', $contactNeedsAttention);
        $this->set('package_prices', [
            'amount' => $voucher['total'], 'original' => $original, 'discounts' => $lines,
            'savings' => $original - $voucher['total'],
        ]);
        $this->set('title_for_layout', 'Thanh toán | MedUC');
    }

    public function processCheckout()
    {
        $this->request->allowMethod(['post']);
        $this->layout = false;
        $this->autoRender = false;

        $data = !empty($this->request->getData()) ? $this->request->getData() : [];

        $member = $this->request->getSession()->read(MEMBER) ?: [];
        $customer = CheckoutContact::customer((int)($member['id'] ?? 0));
        if (!$customer) {
            return $this->response->withStatus(401)->withType('application/json')->withHeader('Cache-Control','private, no-store')
                ->withStringBody(json_encode([CODE=>ERROR,MESSAGE=>'Vui lòng đăng nhập để tiếp tục thanh toán.'],JSON_UNESCAPED_UNICODE));
        }
        try {
            $order = TableRegistry::get('Orders')->find()->where(['code'=>(string)($data['code'] ?? ''), 'deleted'=>0])->first();
            if (($data['payment_gateway'] ?? '') !== BANK) throw new \InvalidArgumentException('Vui lòng chọn phương thức thanh toán hợp lệ.');
            if (!$order || $order['status'] === CANCEL) throw new \InvalidArgumentException('Đơn hàng này không còn chờ thanh toán.');
            if ($order['status'] !== DRAFT) {
                $purchase = \App\Service\CommercePurchases::get((int)$order['id']);
                if (!empty($purchase['reported_at']) && (int)$purchase['customer_id'] === (int)$customer['id']
                    && (int)$purchase['order_customer'] === (int)$customer['id']) {
                    return $this->responseJson([CODE=>SUCCESS, DATA=>['code'=>$order['code']]]);
                }
                throw new \InvalidArgumentException('Đơn hàng này không còn chờ thanh toán.');
            }
            CheckoutContact::save((int)$order['id'], $customer, $data);
        } catch (\InvalidArgumentException $e) {
            return $this->responseJson([MESSAGE=>$e->getMessage()]);
        }
        
        $result = $this->loadComponent('OrderFrontend')->checkout($data);
        return $this->responseJson($result);
    }

    public function success() 
    {
        $params = $this->request->getQueryParams();

        $code = !empty($params['code']) ? $params['code'] : null;
        if(empty($code)){
            return $this->showErrorPage([
                MESSAGE => __d('template', 'khong_lay_duoc_thong_tin_don_hang'),
                'title' => __d('template', 'thong_tin_don_hang')
            ]);
        }
    
        // get info order
        $table = TableRegistry::get('Orders');
        $order = $table->findByCode($code)->select('id')->first();
        if(empty($order['id'])) {
            return $this->showErrorPage([
                MESSAGE => __d('template', 'khong_lay_duoc_thong_tin_don_hang'),
                'title' => __d('template', 'thong_tin_don_hang')
            ]);
        }

        $order_info = $table->getDetailOrder($order['id'], [
            'get_items' => true,
            'get_contact' => true
        ]);

        $order_info = $table->formatDataOrderDetail($order_info, LANGUAGE);
        if(empty($order_info)){
            return $this->showErrorPage([
                MESSAGE => __d('template', 'khong_lay_duoc_thong_tin_don_hang'),
                'title' => __d('template', 'thong_tin_don_hang')
            ]);
        }

        // format currency
        if(CURRENCY_CODE_DEFAULT != CURRENCY_CODE){
            $order_info = $this->loadComponent('OrderFrontend')->formatOrderByCurrency($order_info);
        }

        $this->set('order_info', $order_info);
        $this->set('code', $code);
        $this->set('title_for_layout', __d('template', 'don_hang_thanh_cong'));   
    }

    public function chooseAddress() 
    {
        $this->viewBuilder()->enableAutoLayout(false);

        $data = !empty($this->request->getData()) ? $this->request->getData() : [];
        if (!$this->getRequest()->is('post') || empty($data)) {
            $this->responseJson([MESSAGE => __d('template', 'du_lieu_khong_hop_le')]);
        }

        $result = $this->loadComponent('OrderFrontend')->chooseAddress($data);
        $this->responseJson($result);        
    }

    public function error()
    {
        return $this->showErrorPage([
            STATUS => 511,
            MESSAGE => __d('template', 'da_het_phien_lam_viec_vui_long_chon_lai_san_pham'),
            'title' => __d('template', 'thong_tin_don_hang')
        ]);
    }
}
