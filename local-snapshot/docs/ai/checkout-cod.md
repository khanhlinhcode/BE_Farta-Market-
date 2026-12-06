# Checkout and COD

## Checkout

Backend tính subtotal, phí giao hàng, giảm giá, tổng tiền và thay đổi tồn kho. Khách hàng cần kiểm tra giỏ hàng trước khi xác nhận.

## Idempotency

Checkout dùng idempotency key. Gửi lại cùng một yêu cầu không được tạo đơn hoặc trừ tồn kho lần thứ hai. Cùng key với dữ liệu khác phải bị từ chối.

## COD

Thanh toán khi nhận hàng (COD) đi qua order flow tiêu chuẩn. Trợ lý không được nói đơn COD đã hoàn tất trước khi backend trả về thành công.

## Coupon

Coupon được backend kiểm tra và có thể yêu cầu tài khoản khách hàng. Trợ lý không tự tính hoặc đảm bảo mức giảm giá nếu backend chưa xác nhận.
