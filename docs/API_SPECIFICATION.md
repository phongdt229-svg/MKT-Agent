# DOC-07 — API SPECIFICATION
## 1. Quy ước chung
- Base path: `/api/v1`.
- JSON request/response; UTF-8.
- Authentication bằng session/token theo cơ chế dự án.
- Kiểm tra permission ở backend cho từng endpoint.
- Pagination: `page`, `per_page`; filter/sort được allowlist.
- Thời gian ISO-8601; lỗi theo cấu trúc thống nhất.

## 2. Response thành công
```json
{
  "data": {},
  "meta": {
    "request_id": "uuid"
  }
}
```

## 3. Response lỗi
```json
{
  "error": {
    "code": "VALIDATION_ERROR",
    "message": "Dữ liệu không hợp lệ",
    "details": {
      "field": ["Thông tin lỗi"]
    }
  },
  "meta": {
    "request_id": "uuid"
  }
}
```

## 4. Nhóm endpoint
| Method | Endpoint | Mô tả |
|---|---|---|
| GET/POST | /campaigns | Danh sách/tạo chiến dịch |
| GET/PATCH/DELETE | /campaigns/{id} | Chi tiết/cập nhật/đóng chiến dịch |
| GET/POST | /campaigns/{id}/tasks | Danh sách/tạo task |
| GET/PATCH | /tasks/{id} | Chi tiết/cập nhật task |
| POST | /ai/plans | Yêu cầu AI lập kế hoạch |
| GET | /ai/runs/{id} | Trạng thái/kết quả AI Run |
| POST | /ai/runs/{id}/cancel | Hủy AI Run |
| GET/POST | /agents | Danh sách/tạo Agent |
| GET/PATCH | /agents/{id} | Chi tiết/cập nhật Agent |
| GET/POST | /providers | Danh sách/tạo Provider |
| POST | /providers/{id}/test | Kiểm tra kết nối |
| GET | /approvals | Danh sách yêu cầu duyệt |
| POST | /approvals/{id}/decision | Quyết định duyệt |
| GET/POST | /knowledge/documents | Danh sách/tải tài liệu |
| GET | /reports/usage | Báo cáo usage/chi phí |

## 5. Ví dụ yêu cầu lập kế hoạch
```json
{
  "campaign_id": 123,
  "objective": "Tăng khách hàng tiềm năng",
  "target_audience": "Khách hàng doanh nghiệp tại TP.HCM",
  "budget": {
    "amount": 50000000,
    "currency": "VND"
  },
  "channels": ["facebook", "website", "email"],
  "period": {
    "start": "2027-01-01",
    "end": "2027-01-31"
  }
}
```

## 6. Xử lý bất đồng bộ
Endpoint tạo AI Run trả `202 Accepted` cùng `run_id`, `status` và URL tra cứu. Frontend polling có giới hạn hoặc nhận notification khi hoàn tất. Không giữ HTTP request mở trong thời gian model xử lý.

## 7. Bảo mật API
- Validate kiểu dữ liệu, kích thước payload và MIME file.
- Rate limit theo user/tổ chức và endpoint.
- Không nhận provider secret qua endpoint thông thường sau khi đã cấu hình; dùng luồng cập nhật credential riêng.
- CORS allowlist; TLS bắt buộc ở production.
- Không trả stack trace hoặc secret cho client.

## 8. Tiêu chí nghiệm thu
- API có tài liệu request/response và mã lỗi.
- Permission được kiểm tra cho từng hành động.
- Có pagination, validation, rate limit và request ID.
- AI Run hỗ trợ bất đồng bộ, tra cứu trạng thái và hủy khi khả thi.
