# Thanh toán SePay của MedUC

Hệ thống tự xác nhận tiền vào VietinBank đuôi 9080 cho hai loại đơn trong Library.

| Ký hiệu | Gói | Quyền được cấp khi khớp |
| --- | --- | --- |
| T | Tài liệu (`document`) | Cộng số lượt tải theo gói |
| D | Đề thi trắc nghiệm (`quiz`) | Mở đúng môn theo thời hạn gói |

Khoá ôn kiến thức, khoá luyện thi, Shop và các đơn tải từng tệp thuộc hệ thống cũ vẫn dùng quy trình trước đây.

## Nội dung chuyển khoản

Ví dụ minh hoạ `SEVQR DH2345678901 D 0900000123 NGUYEN VAN DAT`. Mã DH gồm 10 chữ số sau tiền tố. Một mã liên kết với một đơn, tài khoản học viên, loại gói và số tiền. Số điện thoại và tên không dấu giúp tra cứu, không dùng để cấp quyền. Nội dung giới hạn 50 ký tự, ưu tiên giữ phần cuối của tên dài. Trình duyệt vẽ QR tại chỗ.

MedUC tạo lại QR khi thông tin liên hệ, ưu đãi hoặc tổng tiền thay đổi. QR trước đó hết hiệu lực đối với việc tự duyệt. Với đơn từ bảng giá, xem QR chỉ lưu tạm lựa chọn. Hệ thống tạo hoá đơn khi nhận tiền hoặc khi học viên báo đã chuyển. Đơn từ hộp mua lượt tải dùng lại hoá đơn đã tạo. Nút **Hoàn tất thanh toán** chỉ gửi yêu cầu xác nhận nếu chưa nhận được tiền. Ngân hàng báo đủ tiền thì MedUC xử lý kể cả khi học viên đã đóng trang.

## Cấu hình

1. Áp dụng `scripts/sepay.sql` trước khi bật. Hai bảng mới dùng InnoDB.
2. Cài khoá riêng dài ít nhất 32 ký tự vào trường `hmac_key` trong `meduc-private/sepay.json` ở thư mục cha của webroot. Thư mục dùng quyền 0700, tệp dùng 0600. Để `scope` rỗng trong lúc thiết lập. Có thể dùng biến môi trường `MEDUC_SEPAY_HMAC_KEY` và `MEDUC_SEPAY_SCOPE` thay cho tệp.
3. Trên SePay, chọn tài khoản chính VietinBank đuôi 9080, tiền vào, chỉ gửi giao dịch có mã thanh toán DH. Dùng JSON, HMAC-SHA256, bật gửi lại khi lỗi và gửi POST đến `https://meduc.vn/webhooks/sepay`. Xem [hướng dẫn xác thực](https://developer.sepay.vn/vi/sepay-webhooks/xac-thuc).
4. Kiểm tra phản hồi 401 với yêu cầu thiếu chữ ký và 200 với thông báo thử có chữ ký hợp lệ. Đặt `scope` thành `library` sau khi kiểm tra. Đặt lại thành `disabled` để dừng tự duyệt và trả giao diện về QR tĩnh. Cần đối soát thủ công các giao dịch còn chờ trong lúc tắt.

## Đối soát

Chỉ nhận giao dịch có chữ ký hợp lệ trong vòng 5 phút, đúng tài khoản và chiều tiền vào. Chỉ duyệt khi khớp mã DH còn hiệu lực, loại gói, số tiền và chủ đơn. Mỗi giao dịch và mỗi đơn chỉ được ghi nhận thành công một lần. Khi ghi nhận đơn, MedUC xoá thông tin tạm trong `selection_json`. Lựa chọn bỏ dở hết hiệu lực sau 7 ngày và được dọn theo đợt khi có yêu cầu QR mới.

```sql
SELECT t.transaction_id, t.code, t.amount, t.result, FROM_UNIXTIME(t.received_at) AS received,
       c.order_code, c.kind, c.amount AS expected, c.order_id
FROM sepay_transfers t LEFT JOIN sepay_checkouts c ON c.code=t.code
WHERE t.result <> 'settled' ORDER BY t.received_at DESC LIMIT 100;
```

- `pending` đang xử lý hoặc chờ gửi lại sau lỗi tạm thời. Đối chiếu nhật ký nếu tồn đọng.
- `wrong_amount`, `wrong_kind`, `unknown_code`, `conflict`, `manual`, `review` cần kiểm tra thủ công. Đối chiếu ID giao dịch trên SePay và trạng thái phiếu thu trước khi duyệt. Có thể chưa có hoá đơn nếu chuyển sai ngay từ bước xem QR.
- Phản hồi thành công của webhook xác nhận đã nhận thông báo. Chỉ `settled` thể hiện đã tự duyệt. Không lưu nội dung sao kê gốc hoặc chữ ký vào hai bảng này.

## Email quản trị

Khi giao dịch chuyển sang `settled`, MedUC xếp một thư xác nhận vào `commerce_notifications` cho email quản trị. Thư ghi rõ mã DH, số tiền, giao dịch SePay, thời điểm hệ thống nhận thông báo, gói mua và học viên. Thư xác nhận của học viên và yêu cầu duyệt thủ công có mã chống trùng riêng. Khi học viên dùng lượt tải, thông báo đầu tiên cho lượt đó cũng vào hàng đợi này.

Triển khai cả `coredaca/bin/retry_commerce_mail.php`. Chạy `php coredaca/bin/retry_commerce_mail.php --check` để xem số thư tồn mà không gửi. Trên máy chủ, thay tác vụ cũ bằng một tác vụ mỗi phút, dùng đường dẫn thực tới PHP và thư mục ứng dụng. Đặt tệp khoá và nhật ký ngoài thư mục web.

```cron
* * * * * /usr/bin/flock -n "$HOME/commerce-mail.lock" /usr/local/bin/php "$HOME/public_html/coredaca/bin/retry_commerce_mail.php" --send >> "$HOME/commerce-mail.log" 2>&1
```

Sau khi triển khai, kiểm tra thời gian chạy trong nhật ký. Mỗi lần chạy xử lý tối đa 20 thư. Thư chưa từng gửi quá 7 ngày và thư đã thử gửi tạo quá 24 giờ trước được giữ lại để đối soát thủ công. Khi cần báo bù một đơn đã đối soát, gọi `CommerceNotifications::sepaySettled($orderId)` trong ứng dụng để chỉ xếp thư quản trị, tránh phát lại webhook hoặc gửi lại thư học viên.

## Kiểm tra

Chạy `php tests/sepay.php` với PHP có intl và `php tests/payment_bank_routing.php` trên hệ thống có danh mục. Chạy `tests/sepay_checkout.php` bằng PHP CLI đã nạp CakePHP và các hằng số ứng dụng, trên MariaDB cục bộ riêng có tên bắt đầu bằng `meduc_offers_preview_sepay`. Dùng cấu trúc bảng của ứng dụng gồm cả voucher và hai bảng SePay. Bài kiểm tra này ghi dữ liệu giả và từ chối kết nối ngoài môi trường thử.
