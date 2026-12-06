# Câu hỏi chủ shop cần trả lời để mở rộng tri thức chatbot

Chatbot chỉ trả lời từ nội dung đã được Farta Market duyệt (xem
[chat-knowledge-authoring.md](chat-knowledge-authoring.md)). Các chủ đề dưới đây
**chưa có tài liệu nguồn**, nên chatbot từ chối thay vì suy đoán. Khi chủ shop
trả lời, viết thành `sections` trong file JSON mới, đặt `status: published`,
chạy `php artisan chat:knowledge:sync`, rồi thêm case vào
`scripts/chat_benchmark.py`.

| Chủ đề | Câu hỏi cần chủ shop xác nhận |
|---|---|
| Đổi trả / hoàn tiền | Có nhận đổi trả không? Trong bao nhiêu ngày? Sản phẩm tươi sống có ngoại lệ không? Ai chịu phí vận chuyển? Hoàn tiền bằng cách nào, mất bao lâu? |
| Giao hàng | Khu vực giao? Thời gian giao dự kiến? Giao ngoài giờ? (Mức phí và ngưỡng miễn phí đã lấy từ cài đặt cửa hàng, không ghi vào tài liệu.) |
| Chất lượng / bảo quản | Cam kết độ tươi? Hướng dẫn bảo quản từng nhóm hàng? Xử lý khi hàng hỏng lúc nhận? |
| Liên hệ hỗ trợ | Giờ làm việc? Kênh hỗ trợ chính thức (điện thoại, email, fanpage)? |
| Khách hàng thân thiết | Có tích điểm / ưu đãi thành viên không? |
| Thanh toán | Có hỗ trợ xuất hóa đơn không? Chính sách khi chuyển khoản nhầm số tiền? |
| Hủy đơn đã thanh toán | Đơn SePay đã trả tiền nhưng cần hủy thì hoàn tiền thế nào? |

`policy-index-vi` hiện nhắc "phí giao hàng" và "thông tin liên hệ cửa hàng". Hai
mục này được trả từ cài đặt cửa hàng (`site-settings`), chưa có tài liệu JSON.

## Tài liệu đang ở trạng thái draft

`account-profile-vi` (sổ địa chỉ, hồ sơ, đổi mật khẩu) và `reviews-wishlist-vi`
(điều kiện đánh giá, danh sách yêu thích) được soạn từ hành vi thật của
controller. Cần chủ shop đọc lại rồi đổi `status` sang `published`.
