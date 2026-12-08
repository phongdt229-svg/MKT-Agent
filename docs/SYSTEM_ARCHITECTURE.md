# DOC-02 — SYSTEM ARCHITECTURE
## 1. Kiến trúc tổng quan
Đề xuất kiến trúc modular monolith ở giai đoạn đầu để dễ phát triển, triển khai và vận hành. Các module có ranh giới nghiệp vụ rõ ràng; tác vụ AI chạy nền qua queue. Khi tải tăng, có thể tách AI Orchestrator hoặc Worker thành dịch vụ riêng.

```mermaid
flowchart TD
  U[Web UI] --> API[Laravel API]
  API --> AUTH[Authentication & RBAC]
  API --> CORE[Business Modules]
  CORE --> DB[(MySQL)]
  CORE --> REDIS[(Redis)]
  CORE --> Q[Queue Workers]
  Q --> ORCH[AI Orchestrator]
  ORCH --> REG[Agent Registry]
  ORCH --> KB[Knowledge Base]
  ORCH --> ADAPTER[Provider Adapters]
  ADAPTER --> LLM[External AI Providers]
  CORE --> AUDIT[Audit & Usage Logs]
```

## 2. Thành phần
| Thành phần | Trách nhiệm |
|---|---|
| Web UI | Dashboard, chiến dịch, task, duyệt kết quả, cấu hình |
| Laravel API | API nghiệp vụ, xác thực, phân quyền, validation |
| Business Modules | Campaign, Task, Approval, Knowledge, User |
| AI Orchestrator | Lập kế hoạch, chọn Agent, điều phối và tổng hợp |
| Agent Registry | Lưu cấu hình Agent, prompt và công cụ được phép |
| Provider Adapter | Chuẩn hóa giao tiếp với từng nhà cung cấp AI |
| Queue Worker | Chạy tác vụ dài, retry, timeout và xử lý bất đồng bộ |
| MySQL | Dữ liệu nghiệp vụ và lịch sử |
| Redis | Queue, cache, lock và trạng thái tạm |
| Audit/Usage | Nhật ký hành động, token, chi phí và lỗi |

## 3. Luồng xử lý AI
```mermaid
sequenceDiagram
  actor M as Marketer
  participant API as Laravel API
  participant Q as Queue
  participant O as AI Manager
  participant A as Agent
  participant P as Provider
  M->>API: Gửi yêu cầu tạo kế hoạch
  API->>API: Validate + authorize
  API->>Q: Tạo AI Run
  Q->>O: Xử lý yêu cầu
  O->>A: Chọn Agent phù hợp
  A->>P: Gửi prompt/context
  P-->>A: Trả kết quả
  A-->>O: Kết quả có cấu trúc
  O-->>API: Lưu đề xuất
  API-->>M: Thông báo cần phê duyệt
```

## 4. Nguyên tắc thiết kế
- API stateless; trạng thái nghiệp vụ được lưu trong database.
- Tác vụ AI dài không chạy đồng bộ trong HTTP request.
- Mỗi lần chạy có correlation ID để truy vết.
- Provider được gọi qua adapter, tránh phụ thuộc trực tiếp vào SDK của một hãng.
- Prompt và phiên bản Agent phải được lưu để tái lập/đối chiếu.
- Có timeout, retry có giới hạn, rate limit và giới hạn chi phí.

## 5. Triển khai
- Web/API: Laravel.
- Database: MySQL.
- Queue/cache: Redis.
- Worker: Laravel Queue Worker, quản lý bằng Supervisor hoặc nền tảng tương đương.
- File: object storage hoặc filesystem có backup.
- Reverse proxy và TLS: Nginx/LiteSpeed tùy hạ tầng.
- Giám sát: application log, queue monitoring, error tracking và cảnh báo ngân sách.

## 6. Mở rộng
Khi cần scale, có thể tách AI Orchestrator, Provider Gateway, Search/RAG hoặc Analytics thành service riêng. Chỉ tách khi có nhu cầu vận hành rõ ràng; không phân tán hệ thống quá sớm.
