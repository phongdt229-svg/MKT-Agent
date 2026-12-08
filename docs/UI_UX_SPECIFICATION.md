# DOC-08 — UI/UX SPECIFICATION
## 1. Nguyên tắc
Giao diện tiếng Việt trước, responsive, ưu tiên thao tác nghiệp vụ rõ ràng. Trạng thái AI và trạng thái phê duyệt phải dễ phân biệt. Không để người dùng nhầm nội dung AI đề xuất với nội dung đã được duyệt.

## 2. Cấu trúc điều hướng
- Dashboard
- Campaigns
- Tasks / My Work
- AI Manager
- Agents
- AI Providers & Models
- Knowledge Base
- Approvals
- Reports
- Settings / Users / Roles

## 3. Màn hình chính
| Màn hình | Thành phần |
|---|---|
| Dashboard | KPI, chiến dịch đang chạy, task quá hạn, AI usage |
| Campaign List | Tìm kiếm, filter, trạng thái, owner, thời gian |
| Campaign Detail | Tổng quan, brief, timeline, task, tài liệu, báo cáo |
| Task Board | Kanban/list, filter, task detail drawer |
| AI Manager | Form mục tiêu, context, ngân sách, kết quả kế hoạch |
| AI Run Detail | Agent/model, trạng thái, input/output, token, lỗi |
| Agent Registry | Danh sách Agent, prompt version, tools, giới hạn |
| Provider Settings | Provider, model, test connection, credential status |
| Approval Inbox | Nội dung chờ duyệt, diff/version, approve/reject |
| Knowledge Base | Upload, phân loại, trạng thái indexing, tìm kiếm |
| Reports | Chi phí, hiệu suất, trạng thái chiến dịch và Agent |

## 4. Luồng UX quan trọng
1. Người dùng tạo campaign hoặc chọn campaign hiện có.
2. Nhập mục tiêu và thông tin đầu vào cho AI Manager.
3. Xem kế hoạch dạng section và task list.
4. Chỉnh sửa hoặc gửi duyệt.
5. Sau khi duyệt, task được tạo và phân công.
6. Theo dõi Agent thực hiện; xem kết quả và yêu cầu chỉnh sửa.
7. Duyệt kết quả trước khi dùng/xuất bản.

## 5. Trạng thái hiển thị
- AI Run: Đang chờ, Đang chạy, Thành công, Thất bại, Đã hủy, Quá thời gian.
- Approval: Chờ duyệt, Đã duyệt, Từ chối, Cần chỉnh sửa.
- Campaign/Task dùng nhãn nhất quán với trạng thái backend.

## 6. UX và khả năng truy cập
- Form có validation tại chỗ và thông báo lỗi dễ hiểu.
- Có empty state, loading state và error state.
- Hành động nguy hiểm cần xác nhận.
- Không chỉ dùng màu để truyền tải trạng thái.
- Có phân trang/filter khi danh sách lớn.
- Hỗ trợ bàn phím, label rõ ràng và tương phản đủ.
- Trên mobile, ưu tiên xem/duyệt và cập nhật task; cấu hình nâng cao có thể tối ưu desktop.

## 7. Tiêu chí nghiệm thu
- Người dùng hoàn thành luồng tạo kế hoạch đến duyệt mà không cần thao tác kỹ thuật.
- Có thể phân biệt rõ đề xuất AI và nội dung đã duyệt.
- Các trạng thái loading/error/empty được thiết kế.
- Responsive trên desktop, tablet và mobile.
