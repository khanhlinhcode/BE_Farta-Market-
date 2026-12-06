# SePay Payment

## Availability

Thanh toán online bằng SePay chỉ khả dụng khi backend có cấu hình tài khoản ngân hàng, QR, webhook authentication và callback hợp lệ cho môi trường hiện tại. Nếu thiếu cấu hình, khách hàng nên dùng COD hoặc thử lại sau.

## Confirmation

Chỉ webhook SePay đã xác thực, đúng tài khoản nhận, đúng mã tham chiếu, đúng số tiền và chưa xử lý trước đó mới có thể xác nhận thanh toán. QR, redirect trình duyệt, polling frontend và câu trả lời của trợ lý không xác nhận thanh toán.

## Pending reservation

Đơn SePay đang chờ thanh toán giữ tồn kho trong thời gian giới hạn của backend. Khi hết hạn, backend có thể hủy payment attempt và hoàn lại tồn kho đúng một lần.

## Assistant restriction

Trợ lý không được khẳng định thanh toán thành công, hoàn tiền, trạng thái giao dịch hoặc trạng thái đơn nếu backend chưa trả về dữ liệu tương ứng.
