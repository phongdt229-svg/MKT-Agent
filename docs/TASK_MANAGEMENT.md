# DOC-04 — TASK MANAGEMENT
## 1. Mục tiêu
Quản lý công việc theo chiến dịch, hỗ trợ task cha/con, giao cho nhân sự hoặc AI Agent, theo dõi tiến độ và lưu kết quả.

## 2. Chức năng
- Tạo task độc lập hoặc từ kế hoạch AI.
- Gắn task vào campaign và brief phiên bản cụ thể.
- Phân công người phụ trách, reviewer hoặc Agent.
- Thiết lập priority, deadline, estimate và nhãn.
- Task cha/con, dependency và checklist.
- Bình luận, đính kèm file, lịch sử thay đổi.
- Bộ lọc theo chiến dịch, người phụ trách, trạng thái, hạn.
- Kanban, danh sách và chế độ xem lịch.

## 3. Vòng đời task
```mermaid
stateDiagram-v2
  [*] --> backlog
  backlog --> todo
  todo --> in_progress
  in_progress --> review
  review --> done
  review --> in_progress: Yêu cầu chỉnh sửa
  todo --> blocked
  in_progress --> blocked
  blocked --> todo
  backlog --> cancelled
  todo --> cancelled
```

## 4. Quy tắc nghiệp vụ
- Task phải có tiêu đề và campaign (trừ task nội bộ được cấu hình).
- Chỉ người có quyền mới được đổi assignee, deadline hoặc trạng thái.
- Task AI tạo ra phải ở trạng thái chờ xác nhận trước khi tự động giao việc, trừ khi tổ chức cho phép.
- Chuyển sang `done` cần đáp ứng checklist/điều kiện nghiệm thu nếu được cấu hình.
- Task `blocked` cần có lý do.
- Không xóa cứng task đã có AI Run hoặc audit history.

## 5. Trường dữ liệu
`title`, `description`, `campaign_id`, `parent_id`, `assignee_id`, `agent_id`, `priority`, `status`, `start_at`, `due_at`, `estimated_minutes`, `labels`, `acceptance_criteria`, `result_summary`.

## 6. API đề xuất
| Method | Endpoint | Mô tả |
|---|---|---|
| GET | /api/v1/campaigns/{id}/tasks | Danh sách task |
| POST | /api/v1/campaigns/{id}/tasks | Tạo task |
| GET | /api/v1/tasks/{id} | Chi tiết |
| PATCH | /api/v1/tasks/{id} | Cập nhật |
| POST | /api/v1/tasks/{id}/assign | Phân công |
| POST | /api/v1/tasks/{id}/transition | Đổi trạng thái |
| POST | /api/v1/tasks/{id}/comments | Bình luận |
| POST | /api/v1/tasks/{id}/attachments | Đính kèm |

## 7. Tiêu chí nghiệm thu
- Tạo, xem, sửa, phân công và lọc task hoạt động đúng.
- Quy tắc chuyển trạng thái được kiểm tra ở backend.
- Task con không vượt phạm vi campaign của task cha.
- Mọi thay đổi quan trọng có audit event.
- Người dùng chỉ xem/sửa dữ liệu trong phạm vi quyền.
