# DOC-01 — PROJECT OVERVIEW
## 1. Giới thiệu
Marketing AI là nền tảng hỗ trợ quản lý và vận hành phòng Marketing bằng AI. Hệ thống cung cấp một AI Manager làm đầu mối tiếp nhận mục tiêu kinh doanh, lập kế hoạch, chia nhỏ công việc, giao nhiệm vụ cho các AI Agent chuyên môn và tổng hợp kết quả. Nhân sự phụ trách vẫn kiểm duyệt, phê duyệt và chịu trách nhiệm với các quyết định quan trọng.

## 2. Mục tiêu sản phẩm
- Chuẩn hóa quy trình lập kế hoạch và triển khai chiến dịch Marketing.
- Giảm thời gian tạo brief, nội dung, kế hoạch và báo cáo.
- Điều phối nhiều AI Agent theo vai trò chuyên môn.
- Theo dõi tiến độ, chi phí AI, chất lượng đầu ra và lịch sử thực thi.
- Lưu trữ tri thức thương hiệu, sản phẩm, khách hàng và chiến dịch để tái sử dụng.

## 3. Phạm vi
### Trong phạm vi
- Quản lý tổ chức, người dùng, phòng ban và vai trò.
- Quản lý chiến dịch, mục tiêu, brief, task, deadline và trạng thái.
- Quản lý AI Provider, model, API key và cấu hình sử dụng.
- Khai báo Agent, nhiệm vụ, prompt, công cụ và giới hạn.
- AI Manager phân tích yêu cầu, lập kế hoạch và điều phối Agent.
- Quy trình duyệt kế hoạch, nội dung và kết quả AI.
- Knowledge Base và tài liệu tham chiếu.
- Nhật ký AI Run, chi phí, lỗi và báo cáo.

### Ngoài phạm vi giai đoạn đầu
- Tự động đăng nội dung lên mọi mạng xã hội.
- Tự động chi tiêu ngân sách quảng cáo.
- Tự động gửi email/SMS hàng loạt.
- Tự động xuất bản nội dung mà không có phê duyệt.
- Huấn luyện mô hình nền tảng riêng.

## 4. Người dùng chính
| Vai trò | Trách nhiệm |
|---|---|
| Admin | Cấu hình hệ thống, người dùng, quyền và Provider |
| Marketing Manager | Xác lập mục tiêu, duyệt kế hoạch, phân bổ nguồn lực |
| Team Leader | Quản lý chiến dịch và công việc của nhóm |
| Marketer | Tạo brief, thực hiện và đánh giá đầu ra |
| Reviewer | Kiểm tra và phê duyệt nội dung/kế hoạch |
| Auditor | Xem lịch sử, nhật ký và báo cáo |

## 5. Nguyên tắc vận hành
1. AI đề xuất; con người quyết định các bước có ảnh hưởng ra bên ngoài.
2. Mọi AI Run phải có người yêu cầu, đầu vào, Agent/model, trạng thái và kết quả.
3. Không lưu API key dạng văn bản thuần.
4. Kết quả AI phải gắn với chiến dịch/task và có thể truy vết.
5. Chi phí, giới hạn token và lỗi phải được ghi nhận.
6. Dữ liệu giữa các tổ chức (nếu triển khai multi-tenant) phải được cô lập.

## 6. Chỉ số thành công
- Thời gian tạo kế hoạch/brief giảm so với quy trình hiện tại.
- Tỷ lệ task được AI hỗ trợ và được người dùng chấp nhận.
- Tỷ lệ đầu ra phải chỉnh sửa nhiều lần.
- Chi phí AI trung bình trên chiến dịch/task.
- Tỷ lệ AI Run thành công và thời gian phản hồi.
- Tỷ lệ quy trình phê duyệt được hoàn thành đúng hạn.

## 7. Giả định và phụ thuộc
- Có ít nhất một AI Provider tương thích API.
- Người quản trị cung cấp API key hợp lệ và giới hạn ngân sách.
- Người dùng cung cấp dữ liệu thương hiệu đủ tin cậy.
- Tích hợp bên thứ ba được triển khai theo từng giai đoạn, có kiểm soát quyền.

## 8. Tiêu chí nghiệm thu tổng thể
- Người dùng tạo được chiến dịch và task.
- AI Manager tạo được kế hoạch có cấu trúc và task đề xuất.
- Người dùng có thể duyệt, từ chối hoặc yêu cầu chỉnh sửa.
- Agent thực thi task và lưu kết quả.
- Có lịch sử, trạng thái, lỗi và chi phí của mỗi lần chạy.
- Quyền truy cập và nhật ký hoạt động được kiểm tra được.
