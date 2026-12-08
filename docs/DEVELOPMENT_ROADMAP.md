# DOC-10 — DEVELOPMENT ROADMAP
## 1. Phương pháp
Phát triển theo module và milestone. Ưu tiên một luồng nghiệp vụ xuyên suốt có thể dùng được trước khi mở rộng số lượng Agent/tích hợp. Mỗi giai đoạn cần demo, kiểm thử và nghiệm thu.

## 2. Các giai đoạn
| Giai đoạn | Phạm vi | Kết quả |
|---|---|---|
| 0. Discovery | Chốt quy trình Marketing, user roles, KPI, dữ liệu | BRD và backlog |
| 1. Foundation | Laravel setup, auth, RBAC, organization, audit, CI/CD | Nền tảng ứng dụng |
| 2. Campaign & Task | Campaign, brief, task, comment, attachment, dashboard cơ bản | Quản lý công việc |
| 3. Provider & Agent | Provider adapter, model registry, credential vault, Agent Registry | Kết nối AI an toàn |
| 4. AI Manager | Nhận mục tiêu, tạo kế hoạch, phân rã task, queue orchestration | Lập kế hoạch bằng AI |
| 5. Approval | Duyệt kế hoạch, duyệt nội dung, version, notification | Human-in-the-loop |
| 6. Knowledge Base | Upload, phân loại, indexing, retrieval có kiểm soát | Context thương hiệu |
| 7. Reporting | Token/cost, hiệu suất Agent, campaign KPI | Báo cáo vận hành |
| 8. Integrations | Tích hợp kênh Marketing theo nhu cầu và quyền | Tự động hóa mở rộng |

## 3. Ưu tiên MVP
MVP nên gồm:
- Đăng nhập, role/permission cơ bản.
- Campaign, brief và task.
- Một Provider AI, cấu hình model.
- Hai đến ba Agent cốt lõi: Planner, Content Writer, SEO Specialist.
- AI Manager tạo kế hoạch và task đề xuất.
- Approval trước khi tạo task chính thức hoặc sử dụng nội dung.
- AI Run history và usage cơ bản.

## 4. Kiểm thử
- Unit test: service, policy, validation, state transition.
- Feature/API test: campaign, task, approval, provider, AI Run.
- Integration test: Provider adapter, queue, file storage.
- Security test: RBAC, tenant isolation, secret leakage, upload.
- UAT: Marketing Manager, Team Leader, Marketer, Reviewer.
- Load test: queue concurrency, rate limit, provider throttling.

## 5. Rủi ro và giảm thiểu
| Rủi ro | Giảm thiểu |
|---|---|
| Chi phí AI tăng | Token budget, cost cap, model routing, cảnh báo |
| Output thiếu chính xác | Schema validation, review, benchmark prompt |
| Provider gián đoạn | Timeout, retry có kiểm soát, fallback |
| Prompt injection | Phân tách instruction/data, tool allowlist |
| Scope phình to | MVP, backlog ưu tiên, nghiệm thu theo milestone |
| Dữ liệu thiếu chất lượng | Chuẩn hóa brief và Knowledge Base |
| Phụ thuộc một Provider | Adapter interface và kiểm thử đa Provider |

## 6. Definition of Done
- Acceptance criteria đạt.
- Code review và automated tests đạt.
- Permission và audit được kiểm tra.
- Có log/monitoring và tài liệu vận hành.
- Migration có rollback plan.
- UAT được người phụ trách xác nhận.
- Không còn lỗi blocker/critical chưa xử lý.

## 7. Quyết định cần chốt trước triển khai
- Multi-tenant hay một tổ chức duy nhất.
- Frontend stack và cơ chế authentication.
- Provider AI đầu tiên và chính sách dữ liệu.
- Cơ chế vector search/embedding cho Knowledge Base.
- Hệ thống file storage và backup.
- Quy trình duyệt và vai trò reviewer.
- Ngân sách AI theo tổ chức/campaign/user.
