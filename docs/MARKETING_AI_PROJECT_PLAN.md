# MARKETING AI PLATFORM --- PROJECT PLAN

> **Phiên bản:** 1.0\
> **Ngày cập nhật:** 08/12/2026\
> **Trạng thái:** Tài liệu kế hoạch\
> **Phạm vi:** Hoàn thiện định hướng sản phẩm và các giai đoạn 3, 4, 5\
> **Nguyên tắc:** Tài liệu thiết kế trước, chưa triển khai source code.

------------------------------------------------------------------------

## 1. Mục tiêu dự án

Xây dựng nền tảng Marketing AI hỗ trợ quản lý và vận hành hoạt động
Marketing của doanh nghiệp. Hệ thống sử dụng một **AI Manager** để tiếp
nhận mục tiêu, phân tích yêu cầu, lập kế hoạch, chia nhỏ công việc và
điều phối các **AI Agent chuyên môn**.

Con người vẫn giữ quyền kiểm soát: xem xét, chỉnh sửa, phê duyệt hoặc từ
chối kế hoạch và kết quả quan trọng trước khi hệ thống thực hiện.

### 1.1 Mục tiêu chính

-   Quản lý chiến dịch Marketing tập trung.
-   Chuyển mục tiêu kinh doanh thành kế hoạch và đầu việc cụ thể.
-   Phân công công việc cho nhân sự hoặc AI Agent.
-   Kết nối nhiều nhà cung cấp AI thông qua API.
-   Theo dõi lịch sử xử lý, chi phí và trạng thái các lần chạy AI.
-   Thiết lập quy trình phê duyệt của con người.
-   Tạo nền tảng để bổ sung các quy trình thực thi Marketing tự động
    trong những giai đoạn sau.

### 1.2 Phạm vi chưa bao gồm

-   Tự động đăng bài lên mọi mạng xã hội.
-   Tự động chạy hoặc điều chỉnh quảng cáo có phát sinh chi phí.
-   Tự động gửi email/SMS/Zalo hàng loạt.
-   Cam kết AI tạo ra nội dung chính xác tuyệt đối hoặc đạt KPI kinh
    doanh.
-   Tự động thực hiện hành động bên ngoài khi chưa có quyền và phê duyệt
    phù hợp.

Các khả năng trên chỉ được bổ sung khi có đặc tả nghiệp vụ, tích hợp
chính thức, kiểm soát quyền và quy trình phê duyệt.

------------------------------------------------------------------------

## 2. Định hướng kiến trúc sản phẩm

### 2.1 Các thành phần chính

  -----------------------------------------------------------------------
  Thành phần                          Trách nhiệm
  ----------------------------------- -----------------------------------
  Marketing Workspace                 Giao diện làm việc của quản trị
                                      viên, nhân viên và người phê duyệt

  Campaign Management                 Quản lý chiến dịch, mục tiêu, thời
                                      gian, ngân sách và trạng thái

  Task Management                     Quản lý đầu việc, người phụ trách,
                                      hạn hoàn thành và tiến độ

  AI Manager                          Phân tích yêu cầu, lập kế hoạch,
                                      chia nhỏ nhiệm vụ và điều phối
                                      Agent

  Agent Registry                      Quản lý danh sách Agent, vai trò,
                                      hướng dẫn và trạng thái hoạt động

  AI Provider Management              Quản lý cấu hình nhà cung cấp,
                                      model và thông tin kết nối AI

  AI Run Management                   Lưu lịch sử chạy AI, đầu vào, đầu
                                      ra, trạng thái và lỗi

  Approval Workflow                   Quản lý yêu cầu phê duyệt và quyết
                                      định của con người

  Knowledge Base                      Lưu tài liệu, hướng dẫn thương
                                      hiệu, sản phẩm và dữ liệu tham
                                      chiếu

  Audit Log                           Ghi nhận các thao tác quan trọng để
                                      kiểm tra và truy vết
  -----------------------------------------------------------------------

### 2.2 Sơ đồ tổng quan

``` mermaid
flowchart TD
    U[Người dùng] --> UI[Marketing Workspace]
    UI --> CM[Campaign Management]
    UI --> TM[Task Management]
    UI --> AM[AI Manager]

    AM --> AR[Agent Registry]
    AM --> KB[Knowledge Base]
    AM --> PR[AI Provider Management]
    AM --> RUN[AI Run Management]

    AM --> AP[Approval Workflow]
    AP -->|Được phê duyệt| TM
    AP -->|Từ chối / yêu cầu sửa| AM

    TM --> U
    RUN --> U
    CM --> U
```

### 2.3 Nguyên tắc thiết kế

1.  **Human-in-the-loop:** Các hành động quan trọng phải có người kiểm
    soát.
2.  **Tách biệt lập kế hoạch và thực thi:** AI đề xuất không đồng nghĩa
    với hệ thống đã thực hiện.
3.  **Có thể truy vết:** Mỗi lần chạy AI phải liên kết được với yêu cầu,
    chiến dịch, Agent và kết quả.
4.  **Bảo mật thông tin:** API key phải được mã hóa và không trả về giao
    diện người dùng.
5.  **Có thể mở rộng:** Có thể thêm Agent, Provider và quy trình nghiệp
    vụ mà không phải thiết kế lại toàn hệ thống.
6.  **Không phụ thuộc một nhà cung cấp AI:** Ưu tiên giao diện tích hợp
    thống nhất cho các provider tương thích.

------------------------------------------------------------------------

## 3. Lộ trình phát triển

  -----------------------------------------------------------------------
  Giai đoạn               Tên                     Kết quả cần đạt
  ----------------------- ----------------------- -----------------------
  1                       Nền tảng hệ thống       Tài khoản, phân quyền
                                                  cơ bản, cấu hình và cấu
                                                  trúc dự án

  2                       Campaign Management     Quản lý chiến dịch
                                                  Marketing

  3                       Task Management         Quản lý và phân công
                                                  công việc

  4                       AI Provider & Agent     Quản lý nhà cung cấp AI
                          Registry                và Agent

  5                       AI Manager & Approval   AI lập kế hoạch, đề
                          Workflow                xuất nhiệm vụ và chờ
                                                  phê duyệt

  6                       Agent Execution         Agent thực hiện từng
                                                  loại công việc chuyên
                                                  môn

  7                       Marketing Integrations  Tích hợp website, mạng
                                                  xã hội, quảng cáo và
                                                  các kênh khác

  8                       Analytics &             Đo lường, báo cáo và
                          Optimization            tối ưu chiến dịch
  -----------------------------------------------------------------------

Tài liệu này tập trung đặc tả định hướng và tiêu chí cho **giai đoạn 3,
4 và 5**.

------------------------------------------------------------------------

# 4. GIAI ĐOẠN 3 --- TASK MANAGEMENT

## 4.1 Mục tiêu

Xây dựng mô hình quản lý công việc thống nhất để chiến dịch có thể được
chia thành nhiều nhiệm vụ. Mỗi nhiệm vụ có người phụ trách, thời hạn,
mức độ ưu tiên, trạng thái và kết quả cần bàn giao.

## 4.2 Đối tượng sử dụng

-   Marketing Manager: tạo và theo dõi công việc.
-   Nhân viên Marketing: xem và cập nhật công việc được giao.
-   Quản trị viên: quản lý cấu hình và quyền truy cập.
-   AI Manager: đề xuất nhiệm vụ từ kế hoạch chiến dịch.
-   AI Agent: có thể được chọn làm đơn vị phụ trách ở các giai đoạn có
    hỗ trợ thực thi.

## 4.3 Chức năng

  -----------------------------------------------------------------------
  Mã                      Chức năng               Mô tả
  ----------------------- ----------------------- -----------------------
  TSK-01                  Tạo nhiệm vụ            Tạo nhiệm vụ độc lập
                                                  hoặc thuộc một chiến
                                                  dịch

  TSK-02                  Cập nhật nhiệm vụ       Sửa tiêu đề, mô tả, hạn
                                                  và thông tin liên quan

  TSK-03                  Phân công               Giao cho nhân viên hoặc
                                                  Agent phù hợp

  TSK-04                  Ưu tiên                 Phân loại thấp, bình
                                                  thường, cao, khẩn cấp

  TSK-05                  Trạng thái              Theo dõi trạng thái xử
                                                  lý

  TSK-06                  Hạn hoàn thành          Thiết lập và theo dõi
                                                  deadline

  TSK-07                  Ước lượng               Lưu thời gian hoặc công
                                                  sức dự kiến

  TSK-08                  Kết quả bàn giao        Lưu mô tả kết quả, liên
                                                  kết hoặc tệp tham chiếu

  TSK-09                  Lịch sử                 Ghi nhận các lần thay
                                                  đổi quan trọng

  TSK-10                  Lọc và tìm kiếm         Lọc theo chiến dịch,
                                                  người phụ trách, trạng
                                                  thái và thời hạn
  -----------------------------------------------------------------------

## 4.4 Trạng thái nhiệm vụ

``` mermaid
stateDiagram-v2
    [*] --> Todo
    Todo --> InProgress
    InProgress --> Review
    Review --> Done
    Review --> InProgress: Yêu cầu chỉnh sửa
    Todo --> Cancelled
    InProgress --> Blocked
    Blocked --> InProgress
    InProgress --> Cancelled
```

Ý nghĩa:

-   `todo`: Chưa bắt đầu.
-   `in_progress`: Đang thực hiện.
-   `review`: Chờ kiểm tra kết quả.
-   `done`: Hoàn thành.
-   `blocked`: Bị chặn do phụ thuộc hoặc thiếu thông tin.
-   `cancelled`: Đã hủy.

## 4.5 Dữ liệu nghiệp vụ cần quản lý

  -----------------------------------------------------------------------
  Trường                              Ý nghĩa
  ----------------------------------- -----------------------------------
  id                                  Mã nhiệm vụ

  campaign_id                         Chiến dịch liên quan, có thể để
                                      trống nếu là nhiệm vụ độc lập

  title                               Tên nhiệm vụ

  description                         Mô tả và yêu cầu

  assignee_type                       Loại người phụ trách: nhân viên
                                      hoặc Agent

  assignee_id                         Mã người hoặc Agent phụ trách

  priority                            Mức độ ưu tiên

  status                              Trạng thái

  due_at                              Thời hạn hoàn thành

  estimated_effort                    Công sức dự kiến

  result_summary                      Tóm tắt kết quả

  created_by                          Người tạo

  created_at / updated_at             Thời điểm tạo và cập nhật
  -----------------------------------------------------------------------

## 4.6 Quy tắc nghiệp vụ

1.  Nhiệm vụ thuộc chiến dịch phải tham chiếu đến chiến dịch hợp lệ.
2.  Người dùng chỉ được xem và cập nhật nhiệm vụ theo phạm vi quyền.
3.  Chỉ người có quyền mới được phân công hoặc thay đổi người phụ trách.
4.  Không được chuyển nhiệm vụ sang `done` nếu quy trình yêu cầu kết quả
    bàn giao mà kết quả còn trống.
5.  Khi thay đổi người phụ trách, deadline hoặc trạng thái, hệ thống cần
    lưu lịch sử.
6.  Nhiệm vụ do AI đề xuất phải được phân biệt với nhiệm vụ đã được
    người dùng xác nhận.
7.  Không tự động giao việc cho Agent nếu Agent chưa được bật hoặc chưa
    có cấu hình cần thiết.

## 4.7 Màn hình dự kiến

-   Danh sách nhiệm vụ.
-   Chi tiết nhiệm vụ.
-   Tạo/chỉnh sửa nhiệm vụ.
-   Bảng Kanban theo trạng thái.
-   Danh sách nhiệm vụ theo chiến dịch.
-   Bộ lọc theo người phụ trách, độ ưu tiên và deadline.

## 4.8 Tiêu chí nghiệm thu

-   Có thể tạo, xem, sửa và hủy nhiệm vụ theo quyền.
-   Có thể gắn nhiệm vụ vào chiến dịch.
-   Có thể phân công cho nhân viên hoặc Agent.
-   Có thể thay đổi trạng thái theo quy tắc.
-   Có bộ lọc và tìm kiếm cơ bản.
-   Có lịch sử thay đổi đối với các trường quan trọng.
-   Có kiểm tra quyền truy cập dữ liệu.

------------------------------------------------------------------------

# 5. GIAI ĐOẠN 4 --- AI PROVIDER & AGENT REGISTRY

## 5.1 Mục tiêu

Tạo lớp quản lý tập trung cho các dịch vụ AI và các Agent chuyên môn. AI
Manager có thể lựa chọn provider/model và Agent phù hợp theo từng nhiệm
vụ.

## 5.2 AI Provider Management

### Chức năng

  -----------------------------------------------------------------------
  Mã                      Chức năng               Mô tả
  ----------------------- ----------------------- -----------------------
  PRV-01                  Thêm Provider           Khai báo nhà cung cấp
                                                  AI

  PRV-02                  Cấu hình kết nối        Lưu endpoint, model và
                                                  tham số cần thiết

  PRV-03                  Quản lý API key         Lưu khóa truy cập dưới
                                                  dạng mã hóa

  PRV-04                  Kiểm tra kết nối        Kiểm tra khả năng kết
                                                  nối với provider

  PRV-05                  Bật/tắt Provider        Kiểm soát provider có
                                                  được sử dụng hay không

  PRV-06                  Chọn model              Chọn model mặc định
                                                  hoặc model theo tác vụ

  PRV-07                  Theo dõi lỗi            Ghi nhận lỗi kết nối và
                                                  lỗi phản hồi
  -----------------------------------------------------------------------

### Thông tin Provider

-   Tên hiển thị.
-   Loại provider.
-   Base URL hoặc endpoint.
-   Model mặc định.
-   API key đã mã hóa.
-   Trạng thái hoạt động.
-   Thời điểm kiểm tra gần nhất.
-   Kết quả kiểm tra kết nối.
-   Người tạo và người cập nhật.

### Quy tắc bảo mật

1.  Không hiển thị API key đầy đủ sau khi lưu.
2.  Không ghi API key vào log.
3.  Chỉ vai trò được cấp quyền mới được thêm hoặc thay đổi cấu hình.
4.  Khi xóa hoặc vô hiệu hóa Provider, phải kiểm tra các Agent đang phụ
    thuộc.
5.  Mọi lần sử dụng Provider cần có thông tin phục vụ theo dõi chi phí
    và lỗi nếu provider hỗ trợ.

## 5.3 Agent Registry

### Mục tiêu

Agent Registry là danh mục các AI Agent được hệ thống cho phép sử dụng.
Mỗi Agent có vai trò, phạm vi nhiệm vụ, hướng dẫn, đầu vào và đầu ra kỳ
vọng.

### Danh sách Agent khởi điểm đề xuất

  -----------------------------------------------------------------------
  Agent                   Vai trò                 Đầu ra chính
  ----------------------- ----------------------- -----------------------
  Marketing Strategist    Phân tích mục tiêu và   Định hướng và kế hoạch
                          đề xuất chiến lược      Marketing

  SEO Specialist          Lập kế hoạch SEO và đề  Bộ từ khóa, cấu trúc
                          xuất nội dung           bài và brief SEO

  Content Writer          Soạn nội dung Marketing Bản nháp bài viết, nội
                                                  dung quảng cáo

  Social Media Specialist Lập kế hoạch nội dung   Lịch đăng và nội dung
                          mạng xã hội             từng kênh

  Ads Specialist          Đề xuất cấu trúc chiến  Đề xuất nhóm quảng cáo,
                          dịch quảng cáo          thông điệp và ngân sách

  Research Analyst        Nghiên cứu thị trường   Báo cáo nghiên cứu
                          và đối thủ              

  Data Analyst            Phân tích số liệu       Báo cáo và nhận định
                          Marketing               

  Brand Specialist        Kiểm tra tính nhất quán Đánh giá và đề xuất
                          thương hiệu             chỉnh sửa

  Marketing QA            Kiểm tra chất lượng đầu Kết quả kiểm tra và
                          ra                      danh sách lỗi
  -----------------------------------------------------------------------

Danh sách này là cấu hình khởi điểm; doanh nghiệp có thể thêm, sửa hoặc
vô hiệu hóa Agent.

### Cấu hình của một Agent

  Trường                Ý nghĩa
  --------------------- ------------------------------
  name                  Tên Agent
  code                  Mã định danh duy nhất
  role                  Vai trò chuyên môn
  description           Mô tả nhiệm vụ
  system_instructions   Hướng dẫn hệ thống cho Agent
  provider_id           Provider được phép sử dụng
  model                 Model ưu tiên
  input_schema          Cấu trúc dữ liệu đầu vào
  output_schema         Cấu trúc kết quả đầu ra
  capabilities          Danh sách năng lực
  enabled               Trạng thái hoạt động
  version               Phiên bản cấu hình

## 5.4 Nguyên tắc lựa chọn Agent

AI Manager lựa chọn Agent dựa trên:

-   Loại mục tiêu Marketing.
-   Loại đầu việc cần xử lý.
-   Năng lực được khai báo của Agent.
-   Provider/model đang hoạt động.
-   Giới hạn chi phí và quyền sử dụng.
-   Dữ liệu tham chiếu có sẵn trong Knowledge Base.

Không nên chỉ lựa chọn Agent dựa trên tên gọi. Cần có mô tả năng lực và
tiêu chí lựa chọn rõ ràng.

## 5.5 Tiêu chí nghiệm thu

-   Có thể khai báo và quản lý Provider.
-   API key được bảo vệ và không xuất hiện trong response/log.
-   Có thể kiểm tra kết nối Provider.
-   Có thể thêm, sửa, bật và tắt Agent.
-   Agent có vai trò, hướng dẫn và cấu trúc đầu vào/đầu ra.
-   AI Manager chỉ được lựa chọn Provider và Agent đang hoạt động.
-   Có nhật ký thay đổi cấu hình quan trọng.

------------------------------------------------------------------------

# 6. GIAI ĐOẠN 5 --- AI MANAGER & APPROVAL WORKFLOW

## 6.1 Mục tiêu

AI Manager tiếp nhận mục tiêu Marketing bằng ngôn ngữ tự nhiên, phân
tích bối cảnh, tạo kế hoạch đề xuất và chia kế hoạch thành các nhiệm vụ
có thể quản lý.

Trước khi tạo nhiệm vụ chính thức hoặc thực hiện hành động có tác động
bên ngoài, hệ thống phải áp dụng quy trình phê duyệt phù hợp.

## 6.2 Luồng xử lý tổng quát

``` mermaid
flowchart TD
    A[Người dùng nhập mục tiêu Marketing] --> B[AI Manager tiếp nhận yêu cầu]
    B --> C[Kiểm tra thông tin và Knowledge Base]
    C --> D[Phân tích mục tiêu]
    D --> E[Lập kế hoạch chiến dịch]
    E --> F[Chia thành nhiệm vụ]
    F --> G[Chọn Agent phù hợp]
    G --> H[Tạo bản đề xuất]
    H --> I[Người dùng xem xét]
    I -->|Phê duyệt| J[Tạo nhiệm vụ chính thức]
    I -->|Yêu cầu chỉnh sửa| K[AI Manager cập nhật đề xuất]
    K --> H
    I -->|Từ chối| L[Đóng đề xuất]
    J --> M[Theo dõi tiến độ]
```

## 6.3 Đầu vào của AI Manager

Thông tin có thể bao gồm:

-   Mục tiêu kinh doanh hoặc Marketing.
-   Sản phẩm/dịch vụ cần quảng bá.
-   Khách hàng mục tiêu.
-   Khu vực thị trường.
-   Kênh Marketing mong muốn.
-   Thời gian thực hiện.
-   Ngân sách dự kiến.
-   KPI hoặc chỉ số thành công.
-   Tài liệu thương hiệu và thông tin sản phẩm.
-   Các ràng buộc hoặc điều không được phép thực hiện.

Nếu thiếu thông tin quan trọng, AI Manager cần hỏi lại hoặc ghi rõ giả
định. Không tự bịa ngân sách, dữ liệu thị trường, kết quả kinh doanh hay
thông tin sản phẩm.

## 6.4 Cấu trúc kế hoạch đầu ra

Một kế hoạch đề xuất nên có:

1.  Tóm tắt mục tiêu.
2.  Phân tích bối cảnh và giả định.
3.  Khách hàng mục tiêu.
4.  Thông điệp chính.
5.  Kênh triển khai.
6.  Các giai đoạn thực hiện.
7.  Danh sách nhiệm vụ.
8.  Agent hoặc vai trò đề xuất cho từng nhiệm vụ.
9.  Thời hạn dự kiến.
10. Ngân sách dự kiến nếu có dữ liệu.
11. KPI và cách đo lường.
12. Rủi ro, phụ thuộc và nội dung cần con người xác nhận.

## 6.5 Approval Workflow

### Trạng thái phê duyệt

``` mermaid
stateDiagram-v2
    [*] --> Pending
    Pending --> Approved
    Pending --> Rejected
    Pending --> RevisionRequested
    RevisionRequested --> Pending
    Approved --> [*]
    Rejected --> [*]
```

### Các hành động

  Hành động          Ý nghĩa
  ------------------ ----------------------------------
  Approve            Đồng ý với đề xuất
  Reject             Từ chối đề xuất
  Request Revision   Yêu cầu AI chỉnh sửa
  Comment            Gửi nhận xét
  View Details       Xem toàn bộ kế hoạch và nhiệm vụ

### Quy tắc phê duyệt

1.  Người tạo đề xuất không mặc nhiên có quyền phê duyệt.
2.  Người phê duyệt phải có quyền phù hợp với loại đề xuất.
3.  Khi yêu cầu chỉnh sửa, phải lưu nhận xét và phiên bản đề xuất.
4.  Khi phê duyệt, lưu người duyệt và thời điểm duyệt.
5.  Không tạo nhiệm vụ chính thức từ đề xuất đang chờ duyệt.
6.  Đề xuất bị từ chối không được tự động chạy lại.
7.  Các hành động có chi phí hoặc tác động bên ngoài cần cấp phê duyệt
    riêng.
8.  Mọi quyết định phải được ghi vào Audit Log.

## 6.6 AI Run Management

Mỗi lần AI Manager hoặc Agent xử lý một yêu cầu cần có bản ghi AI Run.

Thông tin cần lưu:

-   Mã lần chạy.
-   Loại tác vụ.
-   Chiến dịch liên quan.
-   Agent được sử dụng.
-   Provider/model được sử dụng.
-   Tóm tắt đầu vào.
-   Kết quả đầu ra hoặc tham chiếu đến kết quả.
-   Trạng thái: pending, running, succeeded, failed, cancelled.
-   Thời gian bắt đầu và kết thúc.
-   Thông tin lỗi đã được làm sạch dữ liệu nhạy cảm.
-   Token/chi phí nếu provider cung cấp.
-   Người yêu cầu.
-   Mã phiên bản cấu hình Agent.

Không lưu API key hoặc dữ liệu bí mật trong nội dung log.

## 6.7 Phân biệt đề xuất và thực thi

  -----------------------------------------------------------------------
  Hoạt động                           Giai đoạn 5
  ----------------------------------- -----------------------------------
  Phân tích mục tiêu                  Có

  Lập kế hoạch                        Có

  Chia nhỏ nhiệm vụ                   Có

  Đề xuất Agent                       Có

  Lưu lịch sử AI Run                  Có

  Gửi đề xuất chờ duyệt               Có

  Tạo nhiệm vụ sau khi duyệt          Có

  Agent tự viết và bàn giao nội dung  Chưa thuộc phạm vi bắt buộc
  hoàn chỉnh                          

  Tự đăng bài lên mạng xã hội         Chưa

  Tự chạy quảng cáo                   Chưa

  Tự chi ngân sách                    Không được phép nếu chưa có quy
                                      trình riêng
  -----------------------------------------------------------------------

## 6.8 Tiêu chí nghiệm thu

-   Người dùng có thể nhập mục tiêu Marketing.
-   AI Manager trả về kế hoạch theo cấu trúc thống nhất.
-   Kế hoạch có danh sách nhiệm vụ cụ thể.
-   Có thể xem và chỉnh sửa đề xuất trước khi duyệt.
-   Có thể phê duyệt, từ chối hoặc yêu cầu chỉnh sửa.
-   Chỉ đề xuất được duyệt mới tạo nhiệm vụ chính thức.
-   Có lịch sử AI Run và lịch sử phê duyệt.
-   Lỗi từ Provider được ghi nhận và hiển thị an toàn.
-   Có giới hạn quyền và kiểm soát chi phí phù hợp.

------------------------------------------------------------------------

# 7. YÊU CẦU PHI CHỨC NĂNG

## 7.1 Bảo mật

-   Xác thực người dùng.
-   Phân quyền theo vai trò và phạm vi dữ liệu.
-   Mã hóa thông tin nhạy cảm.
-   Không trả API key về frontend.
-   Kiểm tra quyền ở backend cho mọi thao tác.
-   Ghi Audit Log cho thao tác quan trọng.
-   Có chính sách lưu trữ và xóa dữ liệu.

## 7.2 Độ tin cậy

-   Có timeout khi gọi AI Provider.
-   Có xử lý lỗi và thông báo rõ ràng.
-   Có cơ chế retry có giới hạn cho lỗi tạm thời.
-   Tránh tạo trùng nhiệm vụ khi người dùng gửi lại yêu cầu.
-   Lưu trạng thái để có thể theo dõi các lần chạy bị gián đoạn.

## 7.3 Khả năng mở rộng

-   Thêm Provider mà không thay đổi nghiệp vụ cốt lõi.
-   Thêm Agent thông qua cấu hình.
-   Có thể chuyển các tác vụ AI dài sang hàng đợi.
-   Có thể bổ sung nhiều loại workflow và tích hợp bên ngoài.

## 7.4 Khả năng quan sát

-   Theo dõi số lần chạy AI.
-   Theo dõi tỷ lệ thành công/thất bại.
-   Theo dõi thời gian phản hồi.
-   Theo dõi token và chi phí nếu có dữ liệu.
-   Truy vết từ chiến dịch đến nhiệm vụ, AI Run và quyết định phê duyệt.

------------------------------------------------------------------------

# 8. PHÂN QUYỀN ĐỀ XUẤT

  -----------------------------------------------------------------------
  Vai trò     Campaign    Task        Provider    Agent       Approval
  ----------- ----------- ----------- ----------- ----------- -----------
  System      Toàn quyền  Toàn quyền  Quản lý     Quản lý     Toàn quyền
  Admin                                                       

  Marketing   Quản lý     Quản lý     Xem theo    Xem         Phê duyệt
  Manager                             quyền                   theo phạm
                                                              vi

  Marketing   Xem/phối    Công việc   Không       Không       Gửi đề
  Staff       hợp         được giao                           xuất/nhận
                                                              xét

  Approver    Xem         Xem         Không       Không       Phê duyệt
                                                              theo phạm
                                                              vi

  AI Manager  Đọc dữ liệu Đề xuất     Sử dụng cấu Điều phối   Tạo yêu cầu
              được cấp    nhiệm vụ    hình được               phê duyệt
                                      phép                    

  AI Agent    Chỉ dữ liệu Nhiệm vụ    Không quản  Không quản  Không tự
              được cấp    được giao   trị         trị         phê duyệt
  -----------------------------------------------------------------------

Bảng này là định hướng; quyền thực tế cần được chi tiết hóa theo từng
hành động và phạm vi dữ liệu.

------------------------------------------------------------------------

# 9. KẾ HOẠCH TÀI LIỆU CẦN HOÀN THIỆN

  --------------------------------------------------------------------------
  Mã                      Tài liệu                   Nội dung
  ----------------------- -------------------------- -----------------------
  DOC-01                  `PROJECT_OVERVIEW.md`      Tổng quan sản phẩm, mục
                                                     tiêu và phạm vi

  DOC-02                  `SYSTEM_ARCHITECTURE.md`   Kiến trúc và sơ đồ
                                                     thành phần

  DOC-03                  `DATABASE_SCHEMA.md`       ERD, bảng và quan hệ dữ
                                                     liệu

  DOC-04                  `TASK_MANAGEMENT.md`       Đặc tả nghiệp vụ giai
                                                     đoạn 3

  DOC-05                  `AI_PROVIDER_AGENT.md`     Đặc tả Provider và
                                                     Agent giai đoạn 4

  DOC-06                  `AI_MANAGER_APPROVAL.md`   Đặc tả AI Manager và
                                                     phê duyệt giai đoạn 5

  DOC-07                  `API_SPECIFICATION.md`     Endpoint, request,
                                                     response và lỗi

  DOC-08                  `UI_UX_SPECIFICATION.md`   Màn hình và luồng thao
                                                     tác

  DOC-09                  `SECURITY_PERMISSION.md`   Bảo mật, phân quyền và
                                                     Audit Log

  DOC-10                  `DEVELOPMENT_ROADMAP.md`   Thứ tự triển khai và
                                                     tiêu chí nghiệm thu
  --------------------------------------------------------------------------

------------------------------------------------------------------------

# 10. RỦI RO VÀ BIỆN PHÁP KIỂM SOÁT

  -----------------------------------------------------------------------
  Rủi ro                  Ảnh hưởng               Biện pháp
  ----------------------- ----------------------- -----------------------
  AI tạo kế hoạch sai     Kế hoạch không khả thi  Bắt buộc hiển thị giả
  hoặc thiếu dữ liệu                              định và cho phép chỉnh
                                                  sửa

  API Provider gián đoạn  Không tạo được kết quả  Timeout, retry có giới
                                                  hạn và provider dự
                                                  phòng

  Chi phí AI tăng cao     Vượt ngân sách          Giới hạn token, ngân
                                                  sách và số lần chạy

  Lộ API key              Rủi ro bảo mật          Mã hóa, phân quyền và
                                                  che dữ liệu

  Agent chọn sai nhiệm vụ Kết quả không phù hợp   Khai báo capability và
                                                  kiểm tra đầu ra

  Tạo nhiệm vụ trùng      Sai lệch tiến độ        Idempotency và kiểm tra
                                                  bản ghi

  AI tự thực hiện hành    Thiệt hại tài           Human approval và quyền
  động nhạy cảm           chính/thương hiệu       thực thi riêng

  Thiếu dữ liệu đo lường  Không đánh giá được     Chuẩn hóa KPI và nguồn
                          hiệu quả                dữ liệu
  -----------------------------------------------------------------------

------------------------------------------------------------------------

# 11. THỨ TỰ ƯU TIÊN ĐỀ XUẤT

1.  Chốt mô hình dữ liệu và quyền truy cập.
2.  Hoàn thiện đặc tả Task Management.
3.  Hoàn thiện đặc tả Provider và Agent Registry.
4.  Chuẩn hóa cấu trúc đầu vào/đầu ra của AI Manager.
5.  Hoàn thiện quy trình phê duyệt và phiên bản đề xuất.
6.  Đặc tả AI Run, Audit Log và theo dõi chi phí.
7.  Hoàn thiện API Specification.
8.  Hoàn thiện UI/UX.
9.  Rà soát tiêu chí nghiệm thu trước khi chuyển sang triển khai.

------------------------------------------------------------------------

## 12. ĐIỀU KIỆN CHUYỂN SANG GIAI ĐOẠN TRIỂN KHAI

Chỉ chuyển tài liệu sang đội phát triển khi:

-   Phạm vi nghiệp vụ được xác nhận.
-   Vai trò và quyền hạn được thống nhất.
-   ERD và quy tắc dữ liệu được rà soát.
-   API contract được thống nhất.
-   Luồng UI/UX được duyệt.
-   Các trạng thái và quy tắc chuyển trạng thái được định nghĩa.
-   Tiêu chí nghiệm thu có thể kiểm thử.
-   Các hành động có rủi ro/chi phí có quy trình phê duyệt rõ ràng.

**Kết luận:** Giai đoạn 3 tạo nền tảng quản lý công việc; giai đoạn 4
tạo lớp quản trị AI Provider và Agent; giai đoạn 5 đưa AI Manager vào
quy trình lập kế hoạch có con người phê duyệt. Ba giai đoạn này tạo nền
tảng trước khi phát triển khả năng Agent tự thực thi các nghiệp vụ
Marketing chuyên sâu.
