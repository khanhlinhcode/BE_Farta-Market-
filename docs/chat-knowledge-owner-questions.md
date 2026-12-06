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

## Nguồn tham chiếu cho `food-storage-vi` (draft)

Số liệu lấy từ hướng dẫn của cơ quan an toàn thực phẩm Hoa Kỳ, đổi sang độ C.
Chủ shop cần rà soát với điều kiện thực tế ở Việt Nam trước khi `published`.

- Nhiệt độ tủ lạnh/tủ đông, quy tắc 2 giờ, thời hạn thịt bò và đồ ăn thừa:
  [Cold Food Storage Chart](https://www.foodsafety.gov/food-safety-charts/cold-food-storage-charts),
  [Refrigeration & Food Safety](https://www.fsis.usda.gov/food-safety/safe-food-handling-and-preparation/food-safety-basics/refrigeration)
- Táo (4–6 tuần trong tủ lạnh) và nhiệt độ khuyến nghị: [FDA - How to Cut Food Waste and Maintain Food Safety](https://www.fda.gov/files/food/published/How-to-Cut-Food-Waste-and-Maintain-Food-Safety.pdf)
- Chuối không bảo quản lạnh: [USDA - Storing Fresh Produce](https://www.fna.usda.gov/fs/produce-safety/storage)

**Chưa có nguồn, nên chưa viết:** sữa, rau lá (cải xanh), nho, xoài, ổi, dưa hấu,
cách rã đông thịt đông lạnh. Hãy bổ sung từ nhà cung cấp hoặc nguồn chính thống.
Chủ đề của tài liệu là `policy` vì router hiện chỉ chọn các topic `account`,
`ordering`, `orders`, `payment`, `policy`; muốn có topic bảo quản riêng cần sửa
`ChatConceptExtractor`.

## Bộ FAQ đã soạn (2026-12-06) và những điểm chủ shop nên xác nhận

Các tài liệu `faq-*-vi` được soạn từ hành vi thật của ứng dụng và kiến thức chung
(bảo quản thực phẩm, quyền người tiêu dùng, dữ liệu cá nhân). Với mọi điều cửa
hàng chưa công bố (thời hạn đổi trả, thời gian giao, tích điểm, giờ làm việc,
chứng nhận, hóa đơn VAT) tài liệu nói rõ là "chưa có / chưa công bố" và hướng
khách liên hệ cửa hàng, **không bịa con số**. Khi chủ shop có chính sách thật,
sửa đúng section trong file JSON, tăng `version`, chạy
`php artisan chat:knowledge:sync` và cập nhật case trong `scripts/chat_benchmark.py`.

Nguồn tham khảo: Luật Bảo vệ quyền lợi người tiêu dùng số 19/2023/QH15 (hiệu lực
01/07/2024); Nghị định 13/2023/NĐ-CP về bảo vệ dữ liệu cá nhân; hướng dẫn bảo quản
thực phẩm ở mục trên.
