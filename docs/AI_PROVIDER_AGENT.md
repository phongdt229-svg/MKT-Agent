# DOC-05 — AI PROVIDER & AGENT
## 1. Mục tiêu
Chuẩn hóa việc kết nối nhiều nhà cung cấp AI và quản lý Agent theo vai trò, không để logic nghiệp vụ phụ thuộc vào một model cụ thể.

## 2. Provider Gateway
Mỗi Provider được tích hợp qua adapter thống nhất:
- `validateConfiguration()`
- `listModels()`
- `generate()`
- `estimateUsage()` (nếu hỗ trợ)
- `healthCheck()`

Adapter chịu trách nhiệm chuẩn hóa request/response, lỗi, timeout, usage và metadata.

## 3. Cấu hình Provider/Model
Provider: tên, adapter, endpoint, trạng thái, giới hạn tốc độ, timeout mặc định.
Model: mã model, khả năng (text/image/structured output), context limit, giá tham khảo, trạng thái.
Credential: lưu mã hóa, chỉ hiển thị trạng thái/đuôi nhận diện; không trả secret về frontend.

## 4. Agent Registry
Một Agent gồm:
- Tên và vai trò: Strategy Planner, Content Writer, SEO Specialist, Social Media Planner, Ads Analyst, Researcher, Report Analyst.
- Mô tả, phạm vi nhiệm vụ và loại đầu vào.
- System prompt có version.
- Model mặc định và fallback được cho phép.
- Tools được phép sử dụng.
- Output schema, timeout, token budget và giới hạn chi phí.
- Trạng thái: draft, active, disabled, archived.

## 5. Quy trình thực thi
1. Nhận task và xác định mục tiêu.
2. Kiểm tra quyền, dữ liệu đầu vào và policy.
3. Chọn Agent phù hợp.
4. Nạp context từ campaign/knowledge base theo quyền.
5. Chọn Provider/model theo cấu hình và ngân sách.
6. Tạo AI Run, gọi Provider qua queue.
7. Validate output theo schema.
8. Lưu kết quả, usage, chi phí và log.
9. Chuyển kết quả đến bước review/approval.

## 6. An toàn và kiểm soát
- Chỉ cấp tool tối thiểu cần thiết cho Agent.
- Không cho Agent tự ý truy cập database tùy ý hoặc thực thi shell.
- Secret được inject ở backend, không đưa vào prompt.
- Chặn prompt injection từ tài liệu bên ngoài; coi nội dung truy xuất là dữ liệu không tin cậy.
- Có allowlist domain/API nếu Agent dùng công cụ web.
- Giới hạn token, số vòng lặp, thời gian và chi phí.
- Retry chỉ với lỗi tạm thời; không retry vô hạn.

## 7. Tiêu chí nghiệm thu
- Có thể cấu hình ít nhất một Provider và nhiều model.
- Tạo/sửa/version/enable Agent được.
- AI Run lưu đúng Agent, Provider, model, trạng thái và usage.
- Lỗi Provider được chuẩn hóa và hiển thị dễ hiểu.
- Không lộ credential trong API, log hoặc giao diện.
