# DOC-03 — DATABASE SCHEMA
## 1. Quy ước
- Primary key: BIGINT hoặc UUID; thống nhất một chuẩn trong dự án.
- Bảng nghiệp vụ có `created_at`, `updated_at`; dữ liệu cần lưu vết có `created_by`.
- Dùng `deleted_at` cho soft delete khi cần khôi phục.
- Thời gian lưu UTC; hiển thị theo múi giờ người dùng.
- Mọi bảng thuộc tổ chức phải có `organization_id` nếu bật multi-tenant.

## 2. Các bảng chính
| Bảng | Trường tiêu biểu | Mục đích |
|---|---|---|
| organizations | id, name, status | Tổ chức/đơn vị |
| users | id, organization_id, name, email, password | Tài khoản |
| roles | id, name, guard_name | Vai trò |
| permissions | id, name | Quyền |
| model_has_roles / role_has_permissions | role_id, model_id, permission_id | Gán quyền |
| campaigns | id, organization_id, name, objective, audience, budget, start_at, end_at, status | Chiến dịch |
| campaign_briefs | id, campaign_id, version, brief_json, created_by | Brief có phiên bản |
| tasks | id, campaign_id, parent_id, title, description, assignee_id, agent_id, priority, status, due_at | Công việc |
| task_comments | id, task_id, user_id, body | Trao đổi task |
| task_attachments | id, task_id, file_path, mime_type | Tệp đính kèm |
| ai_providers | id, name, adapter, base_url, status | Nhà cung cấp |
| ai_models | id, provider_id, model_code, capabilities, limits_json | Model |
| provider_credentials | id, provider_id, encrypted_secret, status | API key mã hóa |
| agents | id, name, role, description, system_prompt, config_json, version, status | Agent |
| agent_tools | id, agent_id, tool_name, config_json, enabled | Công cụ Agent |
| ai_runs | id, campaign_id, task_id, agent_id, provider_id, model_id, status, input_json, output_json, error_json, started_at, finished_at | Lần chạy AI |
| ai_usage_logs | id, ai_run_id, input_tokens, output_tokens, estimated_cost, currency | Token và chi phí |
| approvals | id, subject_type, subject_id, requested_by, reviewer_id, status, due_at | Yêu cầu duyệt |
| approval_events | id, approval_id, actor_id, action, comment, payload_json | Lịch sử duyệt |
| knowledge_documents | id, organization_id, title, category, file_path, status, version | Tài liệu tri thức |
| knowledge_chunks | id, document_id, chunk_text, embedding_ref, metadata_json | Các đoạn tài liệu |
| audit_logs | id, organization_id, actor_id, action, subject_type, subject_id, ip, metadata_json | Nhật ký |
| notifications | id, user_id, type, data_json, read_at | Thông báo |

## 3. Quan hệ chính
```mermaid
erDiagram
  ORGANIZATIONS ||--o{ USERS : contains
  ORGANIZATIONS ||--o{ CAMPAIGNS : owns
  CAMPAIGNS ||--o{ TASKS : contains
  CAMPAIGNS ||--o{ CAMPAIGN_BRIEFS : has
  TASKS ||--o{ AI_RUNS : triggers
  AGENTS ||--o{ AI_RUNS : executes
  AI_PROVIDERS ||--o{ AI_MODELS : offers
  AI_RUNS ||--o| AI_USAGE_LOGS : records
  APPROVALS ||--o{ APPROVAL_EVENTS : tracks
  KNOWLEDGE_DOCUMENTS ||--o{ KNOWLEDGE_CHUNKS : splits
```

## 4. Trạng thái chuẩn
- Campaign: `draft`, `planning`, `active`, `paused`, `completed`, `archived`.
- Task: `backlog`, `todo`, `in_progress`, `review`, `done`, `blocked`, `cancelled`.
- AI Run: `queued`, `running`, `succeeded`, `failed`, `cancelled`, `timeout`.
- Approval: `pending`, `approved`, `rejected`, `changes_requested`, `cancelled`.

## 5. Chỉ mục và ràng buộc
- Index các khóa ngoại và trường lọc thường dùng: organization, campaign, status, assignee, due date.
- Unique: email theo phạm vi tổ chức (nếu multi-tenant), provider/model code theo quy ước.
- FK cho quan hệ quan trọng; cân nhắc cascade chỉ với dữ liệu phụ thuộc rõ ràng.
- Không ghi API key hoặc dữ liệu nhạy cảm vào `audit_logs`.
- `ai_runs.input_json` cần loại bỏ secret và dữ liệu cá nhân không cần thiết.

## 6. Lưu ý triển khai
Đây là logical schema. Trước migration cần chốt chuẩn ID, multi-tenancy, package RBAC, loại database, chính sách lưu file, retention và nhu cầu vector search. Không tạo embedding trực tiếp trong MySQL nếu hạ tầng chưa hỗ trợ; có thể lưu tham chiếu tới vector store.
