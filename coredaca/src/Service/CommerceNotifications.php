<?php
declare(strict_types=1);
namespace App\Service;
use Cake\ORM\TableRegistry;

/** Commerce mail outbox. Sending failure never discards an order or grants access. */
final class CommerceNotifications
{
    public static function adminEmail():string {
        $email=(string)(TableRegistry::get('Settings')->getSettingWebsite()['email']['email_administrator']??'');
        if(!filter_var($email,FILTER_VALIDATE_EMAIL))throw new \RuntimeException('Chưa cấu hình email quản trị.');return $email;
    }
    private static function esc($v):string {return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
    private static function suppressAdminForBuyer(string $email):bool {
        return strcasecmp(trim($email),'leetran2404@gmail.com')===0;
    }
    public static function origin(string $host='meduc.vn'):string {return 'https://'.(in_array($host,['meduc.vn','meducv3.duckdns.org'],true)?$host:'meduc.vn');}
    private static function html(string $heading,string $lead,array $facts,string $action,string $url):string {
        $rows='';foreach($facts as $label=>$value)$rows.='<tr><td style="padding:12px 0;color:#6b7280;border-bottom:1px solid #e5e7eb">'.self::esc($label).'</td><td style="padding:12px 0 12px 16px;font-weight:600;text-align:right;border-bottom:1px solid #e5e7eb">'.self::esc($value).'</td></tr>';
        return '<!doctype html><html lang="vi"><body style="margin:0;background:#f5f5f7;font-family:Arial,sans-serif;color:#181a20"><div style="max-width:580px;margin:32px auto;padding:34px;background:#fff;border:1px solid #e5e7eb;border-radius:14px"><div style="font-size:25px;font-weight:700;margin-bottom:30px"><span style="color:#df1939">M</span> MedUC</div><h1 style="font-size:26px;line-height:1.35">'.self::esc($heading).'</h1><p style="font-size:15px;line-height:1.8;color:#626775">'.self::esc($lead).'</p><table style="width:100%;font-size:14px;border-collapse:collapse">'.$rows.'</table><p style="margin:30px 0"><a href="'.self::esc($url).'" style="display:inline-block;padding:16px 24px;background:#dd1938;color:white;text-decoration:none;border-radius:7px;font-size:15px;font-weight:700">'.self::esc($action).'</a></p><p style="font-size:12px;line-height:1.7;color:#7a7f89">MedUC · Học Y cùng người hướng dẫn.</p></div></body></html>';
    }
    public static function purchase(int $id,string $event,callable $send,string $host='meduc.vn'):void {
        try { self::queuePurchase($id,$event,$send,$host); }
        catch(\Throwable $e){\Cake\Log\Log::error('Commerce email queue failed for order '.$id);}
    }
    private static function queuePurchase(int $id,string $event,callable $send,string $host):void {
        if(!in_array($event,['reported','approved'],true))return;
        $p=CommercePurchases::get($id);if(!$p||(!$p['reported_at']&&$event!=='approved'))return;
        $approved=$event==='approved';$origin=self::origin($host);
        if($approved&&(!$p['approved_at']||!CommercePurchases::paid($p)))return;
        if ($p['kind'] === 'shop') {
            if ($approved && $p['customer_id'] && filter_var($p['email'], FILTER_VALIDATE_EMAIL)) {
                $heading = 'Đã xác nhận thanh toán đơn Shop';
                $facts = ['Mã đơn'=>$p['order_code'], 'Số tiền đã xác nhận'=>number_format((float)$p['order_total'],0,',','.').'đ'];
                $url = $origin.'/member/order/detail/'.rawurlencode($p['order_code']);
                $body = self::html($heading, 'MedUC đã xác nhận đã nhận đủ tiền của đơn hàng.', $facts, 'Xem đơn hàng', $url);
                self::queue('purchase:'.$id.':approved:buyer', $p['email'], '[MedUC] '.$heading.' · '.$p['order_code'], $body, $send);
            }
            return;
        }
        $facts = self::purchaseFacts($p);
        $approval=$origin.'/duyet-thanh-toan/'.$p['public_code'].'/'.CommercePurchases::approvalSignature($p);
        $customerUrl=$origin.($p['kind']==='document'?'/document-download/payment/'.$p['public_code']:'/khoa-hoc-da-dang-ky');
        $recipients=$approved?['buyer'=>$p['email']]:['admin'=>self::adminEmail()];
        foreach($recipients as $role=>$email){
            if($role==='admin'&&self::suppressAdminForBuyer((string)$p['email']))continue;
            if(!filter_var($email,FILTER_VALIDATE_EMAIL))continue;
            $heading=$approved?'Thanh toán đã được duyệt':'Đơn hàng đang chờ duyệt';
            $lead=$approved?'Quyền sử dụng của đơn hàng đã được cập nhật.':'Kiểm tra giao dịch rồi xác nhận để mở quyền cho người mua.';
            $body=self::html($heading,$lead,$facts,$approved?'Xem đơn hàng':'Duyệt và mở quyền',$approved?$customerUrl:$approval);
            self::queue('purchase:'.$id.':'.$event.':'.$role,$email,'[MedUC] '.$heading.' · '.$p['order_code'],$body,$send);
        }
    }
    private static function purchaseFacts(array $p): array
    {
        $product = 'Lượt tải tài liệu';
        if ($p['kind'] !== 'document') {
            $names = CommercePurchases::db()->execute(
                "SELECT pc.name FROM orders_item i JOIN products_content pc ON pc.product_id=i.product_id AND pc.lang='vi' WHERE i.order_id=?",
                [$p['order_id']]
            )->fetchAll('assoc');
            $product = implode(', ', array_column($names, 'name'));
        }
        $facts = [
            'Mã đơn' => $p['order_code'], 'Gói mua' => $p['package_name'], 'Sản phẩm' => $product,
            'Người mua' => $p['full_name'], 'Email' => $p['email'], 'Số điện thoại' => $p['phone'],
            'Tổng thanh toán' => number_format((int)$p['amount'], 0, ',', '.') . 'đ',
        ];
        if ($p['credit_count']) $facts['Lượt tải được cộng'] = $p['credit_count'] . ' lượt';
        if ($p['duration_months']) $facts['Thời hạn'] = $p['duration_months'] . ' tháng từ khi duyệt';
        if ($p['expires_at']) $facts['Có hiệu lực đến'] = date('d/m/Y H:i', (int)$p['expires_at']);
        return $facts;
    }

    /** Queue only the admin receipt. Safe to repeat without replaying payment or buyer mail. */
    public static function sepaySettled(int $id): void
    {
        $transfer = CommercePurchases::db()->execute(
            "SELECT transaction_id, code, amount, received_at FROM sepay_transfers WHERE settled_order_id=? AND result='settled'",
            [$id]
        )->fetch('assoc');
        if (!$transfer) return;
        $p = CommercePurchases::get($id);
        if (!$p || !in_array($p['kind'], ['quiz', 'document'], true) || !$p['approved_at'] || !$p['fulfilled_at']
            || (int)$p['amount'] !== (int)$transfer['amount'] || !CommercePurchases::paid($p)
            || self::suppressAdminForBuyer((string)$p['email'])) return;

        $received = (new \DateTimeImmutable('@' . $transfer['received_at']))->setTimezone(new \DateTimeZone('Asia/Ho_Chi_Minh'));
        $facts = [
            'Mã chuyển khoản' => $transfer['code'],
            'Giao dịch SePay' => $transfer['transaction_id'],
            'MedUC nhận thông báo' => $received->format('d/m/Y H:i:s') . ' (GMT+7)',
        ] + self::purchaseFacts($p);
        $heading = 'Đã nhận ' . $facts['Tổng thanh toán'] . ' qua SePay';
        $html = self::html($heading, 'MedUC đã tự động xác nhận thanh toán và cấp quyền cho học viên.',
            $facts, 'Xem đơn hàng', self::origin() . '/admin/order/detail/' . $id);
        self::queue('purchase:' . $id . ':approved:admin', self::adminEmail(),
            '[MedUC] ' . $heading . ' · ' . $transfer['code'], $html, null);
    }

    public static function book(int $id,callable $send,string $host='meduc.vn'):void {
        try { self::queueBook($id,$send,$host); }
        catch(\Throwable $e){\Cake\Log\Log::error('Commerce email queue failed for book contact '.$id);}
    }
    private static function queueBook(int $id,callable $send,string $host):void {
        $record=TableRegistry::get('Contacts')->find()->where(['id'=>$id])->enableHydration(false)->first();$data=json_decode((string)($record['value']??''),true)?:[];
        self::queueShop($data, 'book:'.$id, '/admin/contact/detail/'.$id, $send, $host);
    }
    public static function shop(array $receipt,callable $send,string $host='meduc.vn'):void
    {
        $id = (int)$receipt['order_id'];
        try {
            self::queueShop($receipt, 'shop:'.$id, '/admin/order/detail/'.$id, $send, $host);
        } catch (\Throwable $error) {
            \Cake\Log\Log::error('Commerce email queue failed for Shop order '.$id);
        }
    }
    private static function queueShop(array $data,string $key,string $adminPath,callable $send,string $host):void
    {
        if (empty($data['cartId'])) return;
        $facts=['Mã đơn'=>$data['cartId'],'Người nhận'=>$data['full_name'],'Email'=>$data['email'],'Số điện thoại'=>$data['phone'],'Địa chỉ'=>$data['address'],
            'Tổng tiền sản phẩm'=>number_format((float)$data['totalPrice'],0,',','.').'đ','Thanh toán'=>$data['payment']==='cod'?'COD · Thanh toán khi nhận sách':'Chuyển khoản ngân hàng'];
        foreach(json_decode((string)$data['cartProducts'],true)?:[] as $i=>$product)$facts['Sản phẩm '.($i+1)]=($product['name']??'').' × '.($product['quantity']??1);
        $buyerPath = empty($data['order_id'])
            ? '/dat-hang-thanh-cong?cartId='.rawurlencode($data['cartId'])
            : '/member/order/detail/'.rawurlencode($data['cartId']);
        foreach(['admin'=>self::adminEmail(),'buyer'=>$data['email']] as $role=>$email){
            if($role==='admin'&&self::suppressAdminForBuyer((string)$data['email']))continue;
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) continue;
            $url=self::origin($host).($role==='admin'?$adminPath:$buyerPath);
            self::queue($key.':'.$role,$email,'[MedUC] Đơn Shop '.$data['cartId'],self::html('Đã ghi nhận đơn hàng','MedUC sẽ liên hệ xác nhận và chuẩn bị giao hàng.',$facts,'Xem đơn hàng',$url),$send);
        }
    }
    /** One admin email per first use. No download links or access tokens in the outbox. */
    public static function download(array $use, array $customer): void
    {
        if (self::suppressAdminForBuyer((string)($customer['email'] ?? ''))) return;
        $db = CommercePurchases::db();
        $title = $use['document_title'] ?? $db->execute(
            'SELECT name FROM articles_content WHERE article_id=? AND lang=? LIMIT 1',
            [(int)$use['article_id'], 'vi']
        )->fetchColumn(0);
        $facts = [
            'Học viên' => $customer['full_name'],
            'Mã học viên' => $customer['code'],
            'Tài liệu' => $title ?: 'Tài liệu #' . (int)$use['article_id'],
            'Tên tệp' => $use['file_name'],
            'Bắt đầu tải' => (new \DateTimeImmutable('now', new \DateTimeZone('Asia/Ho_Chi_Minh')))->format('d/m/Y H:i:s') . ' (GMT+7)',
            'Tổng lượt còn lại' => DocumentCredits::balance((int)$customer['id']),
        ];
        $html = self::html('Học viên đã dùng lượt tải', 'MedUC đã bắt đầu gửi tệp cho học viên.', $facts,
            'Quản trị MedUC', self::origin() . '/admin');
        $key = (!empty($use['credit_use']) ? 'credit-use-' : 'file-use-') . (int)$use['id'];
        self::queue($key, self::adminEmail(), 'MedUC · Học viên đã dùng lượt tải tài liệu', $html, null);
    }

    private static function queue(string $key,string $email,string $subject,string $html,?callable $send):void {
        $db=CommercePurchases::db();$key=hash('sha256',$key);$now=time();
        $db->execute("INSERT IGNORE INTO commerce_notifications (dedupe_key,recipient,subject,html,created_at,updated_at) VALUES (?,?,?,?,?,?)",[$key,$email,$subject,$html,$now,$now]);
        if ($send === null) return;
        $row=$db->execute('SELECT id FROM commerce_notifications WHERE dedupe_key=?',[$key])->fetch('assoc');self::deliver((int)$row['id'],$send);
    }
    public static function deliver(int $id,callable $send):bool {
        $db=CommercePurchases::db();$lock=$db->execute('SELECT GET_LOCK(?,0)',['meduc-mail-'.$id])->fetchColumn(0);if(!$lock)return false;
        try{
            $r=$db->execute('SELECT * FROM commerce_notifications WHERE id=?',[$id])->fetch('assoc');if(!$r||$r['status']==='sent')return true;
            $db->execute("UPDATE commerce_notifications SET status='sending',attempts=attempts+1,updated_at=? WHERE id=?",[time(),$id]);
            $result=$send(['to_email'=>$r['recipient'],'subject'=>$r['subject'],'content'=>$r['html'],'send_try_content'=>true,'from_website_template'=>true,'delivery_timeout'=>10,'idempotency_key'=>'meduc-commerce-'.$r['dedupe_key']]);
            if(($result[CODE]??null)!==SUCCESS)throw new \RuntimeException('Email chưa được gửi.');
            $db->update('commerce_notifications',['status'=>'sent','provider_id'=>$result[DATA]['provider_id']??null,'last_error'=>null,'updated_at'=>time()],['id'=>$id]);return true;
        }catch(\Throwable $e){$db->update('commerce_notifications',['status'=>'failed','last_error'=>'Chưa kết nối được dịch vụ email.','updated_at'=>time()],['id'=>$id]);return false;}
        finally{$db->execute('SELECT RELEASE_LOCK(?)',['meduc-mail-'.$id]);}
    }
    public static function retry(callable $send): int
    {
        if (!CommercePurchases::installed()) return 0;
        $now = time();
        // Approval links expire after a week. Keep ambiguous retries inside the provider's idempotency window.
        $rows = CommercePurchases::db()->execute(
            "SELECT id FROM commerce_notifications WHERE provider_id IS NULL AND (
                (status='pending' AND attempts=0 AND created_at>=?) OR
                (status IN ('failed','sending') AND created_at>=?
                    AND updated_at + LEAST(3600, 60 * POW(2, LEAST(6, GREATEST(1, attempts)))) <= ?)
            ) ORDER BY (status='pending') DESC, id LIMIT 20",
            [$now - 7 * 86400, $now - 86400, $now]
        )->fetchAll('assoc');
        $count = 0;
        foreach ($rows as $row) {
            if (self::deliver((int)$row['id'], $send)) $count++;
        }
        return $count;
    }
}
