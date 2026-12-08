# DOC-06 — AI MANAGER & APPROVAL WORKFLOW
## 1. Vai trò AI Manager
AI Manager là bộ điều phối trung tâm. Nó tiếp nhận mục tiêu Marketing, làm rõ thông tin thiếu, tạo đề xuất chiến lược, phân rã thành task, chọn Agent và tổng hợp đầu ra. AI Manager không được mặc định có quyền xuất bản hoặc chi tiêu ngân sách.

## 2. Đầu vào
- Mục tiêu kinh doanh/Marketing.
- Sản phẩm, dịch vụ và lợi thế cạnh tranh.
- Đối tượng khách hàng, khu vực và kênh.
- Ngân sách, thời gian và nguồn lực.
- Brand guideline, nội dung cũ và dữ liệu chiến dịch.
- KPI và ràng buộc pháp lý/thương hiệu.

## 3. Đầu ra kế hoạch
- Tóm tắt mục tiêu và giả định.
- Phân tích đối tượng và thông điệp.
- Kênh triển khai và chiến thuật.
- Timeline và milestone.
- Danh sách task, Agent đề xuất, owner dự kiến.
- KPI, ngân sách dự kiến và rủi ro.
- Câu hỏi cần người dùng xác nhận.

## 4. Luồng điều phối
```mermaid
flowchart TD
  A[Marketing Request] --> B[Validate Context]
  B --> C[AI Manager Planning]
  C --> D[Draft Plan + Tasks]
  D --> E{Human Approval}
  E -->|Reject / Changes| C
  E -->|Approve| F[Create Tasks]
  F --> G[Dispatch Specialist Agents]
  G --> H[Collect Outputs]
  H --> I[Review Results]
  I --> J{Human Approval}
  J -->|Changes| G
  J -->|Approve| K[Mark Ready / Export]
```

## 5. Approval
Mỗi yêu cầu duyệt gồm đối tượng cần duyệt, phiên bản nội dung, người yêu cầu, reviewer, hạn duyệt, trạng thái và lịch sử sự kiện.

Hành động:
- Approve: chấp thuận phiên bản hiện tại.
- Reject: từ chối, bắt buộc có lý do.
- Request changes: yêu cầu chỉnh sửa, ghi rõ nội dung cần sửa.
- Reassign: chuyển reviewer nếu có quyền.

## 6. Các điểm bắt buộc có người duyệt
- Kế hoạch chiến dịch và ngân sách.
- Nội dung quảng cáo có cam kết/claim nhạy cảm.
- Nội dung xuất bản ra kênh công khai.
- Gửi thông điệp hàng loạt hoặc hành động có tác động khách hàng.
- Thay đổi cấu hình Provider, quyền Agent hoặc policy.

## 7. Chống lặp và truy vết
- Mỗi lần điều phối có `run_id` và correlation ID.
- Lưu prompt template version, input snapshot và output snapshot.
- Không thực thi lại hành động bên ngoài nếu request đã được xử lý (idempotency key).
- Ghi nhận ai duyệt, thời điểm, phiên bản và nhận xét.

## 8. Tiêu chí nghiệm thu
- AI Manager tạo kế hoạch có cấu trúc.
- Có thể sửa/duyệt/từ chối kế hoạch.
- Task chỉ được tạo chính thức sau điều kiện phê duyệt đã cấu hình.
- Kết quả Agent có thể gửi duyệt và yêu cầu sửa.
- Lịch sử duyệt và phiên bản không bị ghi đè.
