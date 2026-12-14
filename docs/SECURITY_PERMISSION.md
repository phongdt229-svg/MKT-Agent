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

## 6a. Chính sách lưu trữ và xóa dữ liệu
Lệnh `php artisan data:prune` chạy mỗi ngày lúc 03:00 (giờ VN); `--dry-run` để xem trước. Số ngày chỉnh trong `.env` (`RETAIN_*`), 0 = giữ vĩnh viễn.

| Dữ liệu | Thời gian giữ mặc định | Ghi chú |
|---|---|---|
| Thông báo đã đọc | 90 ngày | |
| Thông báo chưa đọc | 365 ngày | |
| Đầu ra thô của model (AI Run) | 180 ngày | Chỉ xóa văn bản thô; giữ token, chi phí, trạng thái. Kết quả đã dùng nằm ở kế hoạch / kịch bản / bàn giao |
| Job hàng đợi lỗi | 30 ngày | |
| Token đặt lại mật khẩu hết hạn | xóa hằng ngày | |
| Khách tiềm năng (tên, số điện thoại) | giữ | Đặt `RETAIN_LEADS_DAYS` nếu chính sách công ty / quy định dữ liệu cá nhân yêu cầu |
| Audit Log | giữ vĩnh viễn | Phục vụ truy vết |
| Bản sao lưu database | 14 bản | `BACKUP_KEEP`, xem docs/DEPLOYMENT.md |

Khi cần xóa dữ liệu của một khách tiềm năng theo yêu cầu: Admin xóa trên trang Khách tiềm năng; bản sao lưu cũ tự hết hạn theo vòng giữ 14 bản.

## 6b. Lần chạy bị gián đoạn và model dự phòng
- `php artisan ai:recover-stale` chạy mỗi 10 phút: AI Run "đang chạy" quá 30 phút, video "đang làm phim" / "đang đăng" không tiến triển quá 60 phút được đánh dấu lỗi và báo người dùng. Không tự đăng lại (tránh đăng trùng); làm phim lại giữ các cảnh đã xong (không tính tiền lại).
- Provider có thể khai báo **model dự phòng**: khi model chính quá tải / giới hạn tốc độ / mất kết nối sau khi đã retry, app gọi model dự phòng 1 lần, ghi model thực dùng vào AI Run và Audit Log. Lỗi xác thực, quyền, nội dung không chuyển model.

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
