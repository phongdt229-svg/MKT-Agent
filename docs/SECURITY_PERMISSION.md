# DOC-09 — SECURITY & PERMISSION
## 1. Mục tiêu
Bảo vệ dữ liệu chiến dịch, tài liệu nội bộ, thông tin khách hàng, credential của Provider và hoạt động của Agent.

## 2. Authentication và authorization
- Xác thực qua cơ chế chuẩn của ứng dụng.
- RBAC theo vai trò và permission; kiểm tra quyền ở server.
- Phạm vi dữ liệu theo organization/team/campaign.
- Quyền cấu hình Provider, Agent và quyền duyệt phải tách biệt.
- Không dựa vào việc ẩn nút ở frontend để bảo vệ endpoint.

## 3. Ma trận quyền tham khảo
| Hành động | Admin | Marketing Manager | Team Leader | Marketer | Reviewer |
|---|---:|---:|---:|---:|---:|
| Quản lý user/role | Có | Không | Không | Không | Không |
| Cấu hình Provider | Có | Xem | Không | Không | Không |
| Quản lý Agent | Có | Có | Xem | Không | Không |
| Tạo campaign | Có | Có | Có | Theo quyền | Không |
| Duyệt kế hoạch | Có | Có | Theo phân công | Không | Có |
| Quản lý task nhóm | Có | Có | Có | Task được giao | Xem |
| Duyệt nội dung | Có | Có | Theo phân công | Không | Có |
| Xem báo cáo chi phí | Có | Có | Giới hạn | Không | Không |

## 4. Bảo vệ secret
- Mã hóa API key bằng cơ chế encryption phía server/KMS.
- Không lưu secret trong source code, frontend, prompt, log hoặc exception.
- Mask credential trên giao diện; chỉ cho phép thay mới.
- Hạn chế quyền truy cập credential theo nguyên tắc least privilege.
- Có quy trình rotate/revoke key.

## 5. Bảo vệ dữ liệu và AI
- Phân loại dữ liệu: public, internal, confidential, restricted.
- Chỉ gửi Provider dữ liệu cần thiết cho tác vụ.
- Ẩn danh hoặc loại bỏ PII khi không cần.
- Có chính sách retention và xóa dữ liệu.
- Tài liệu Knowledge Base và kết quả truy xuất được xem là dữ liệu không tin cậy, không phải chỉ thị hệ thống.
- Không cho Agent tự thực thi hành động có tác động bên ngoài nếu chưa được cấp quyền và duyệt.

## 6. Kiểm soát vận hành
- HTTPS/TLS, secure cookie, CSRF protection phù hợp.
- Rate limit, upload validation, antivirus scan nếu hỗ trợ.
- Audit log cho login, thay đổi quyền, cấu hình Provider/Agent, phê duyệt và thao tác quan trọng.
- Backup mã hóa và kiểm tra khôi phục định kỳ.
- Giám sát đăng nhập bất thường, lỗi Provider và tăng chi phí đột biến.

## 7. Sự cố
1. Phát hiện và phân loại sự cố.
2. Thu hồi credential/token liên quan.
3. Cô lập chức năng hoặc tài khoản bị ảnh hưởng.
4. Bảo toàn log phục vụ điều tra.
5. Khắc phục, kiểm thử và khôi phục.
6. Thông báo các bên liên quan theo chính sách tổ chức.

## 8. Tiêu chí nghiệm thu
- Kiểm thử truy cập ngang quyền và truy cập chéo tổ chức.
- Secret không xuất hiện trong response/log.
- Audit log lưu đủ actor, action, subject và timestamp.
- Có backup/restore procedure.
- Có giới hạn chi phí và quyền hành động cho AI Agent.
