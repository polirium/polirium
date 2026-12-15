# Nhân sự và tiền lương

Bật module hrm trong quản lý module sau khi cài module Kế toán Việt Nam (vnaccounting). Mở sổ doanh nghiệp cho năm phát sinh chi phí và năm thanh toán. Chạy php tests/hrm-regression.php với SQLite, bcmath và các phụ thuộc Composer để kiểm tra bằng dữ liệu giả lập.

## Phân quyền

- Hồ sơ cần hrm.view. Thêm hoặc sửa cần thêm hrm.manage.
- Chấm công cần hrm.time. Người khóa bảng công cần thêm hrm.lock.
- Quyền hrm.salary cho phép xem hợp đồng, lương, thuế và báo cáo trong chi nhánh được truy cập. Chỉ cấp cho người phụ trách lương.
- Lập bảng lương cần hrm.prepare và vnaccounting.ledger.create. Duyệt cần hrm.approve và vnaccounting.ledger.post.
- Người đề nghị ghi nhận chi cần hrm.pay và vnaccounting.ledger.create. Người xác nhận cần hrm.pay, hrm.approve và vnaccounting.ledger.post.
- Xuất Excel và phiếu lương cần hrm.salary cùng hrm.export. Quản trị viên toàn hệ thống có quyền rộng. Không cấp quyền này chỉ để xem một chi nhánh.

## Chạy một kỳ

1. Tạo nhân viên, chọn ngày vào làm và nhập mã tài khoản bán hàng nếu cần tính doanh số. Với từng hợp đồng, nhập đơn giá, TK chi phí, căn cứ bảo hiểm đã xét sàn trần và số người phụ thuộc đủ điều kiện. Hợp đồng và chính sách tính theo tháng hiệu lực. Thay đổi cùng tháng thay thế phiên bản tháng đó.
2. Chọn công chuẩn và tỷ lệ trong Chính sách lương. Kiểm tra lại chính sách tại ngày tính, đặc biệt các đối tượng được miễn, giảm, nghỉ dài ngày. Giá trị 100 tương ứng 1%.
3. Tạo ca, chọn nhân viên và ngày phân ca. Chấm giờ vào và ra hoặc dán 8 cột từ Excel. Mỗi người có một dòng mỗi ngày, nhập lại sẽ thay thế. Không nhập tăng ca vào cả giờ làm chính và phút tăng ca. Xác minh ca chưa hoàn thành, nghỉ lễ và nghỉ phép rồi khóa công.
4. Đối chiếu sản lượng, doanh số, thưởng KPI, phụ cấp, tạm ứng, thu hồi và miễn thuế. Doanh số tự động lấy hóa đơn thành công trước khi trừ hàng trả, có thể nhập tay số đã đối chiếu. Phụ cấp cố định tính đủ tháng. Tăng ca nhập số tiền đã tính riêng. Lương tháng tính theo ngày làm và nghỉ có lương trên công chuẩn. Lương giờ tính theo phút thực làm. Ngày nghỉ hưởng lương của các hình thức khác cần nhập tiền riêng.
5. Tính và trình duyệt. Người khác kiểm tra rồi duyệt hoặc trả lại. Nếu cần sửa công, trả bảng lương trước khi mở lại công. Duyệt ghi một bút toán tổng hợp cuối tháng. Đối chiếu số dư tài khoản 334 với khoản đã ứng trước khi trả.
6. Khi đã chi thực tế, nhập mã giao dịch và ngày chi từ cuối tháng lương trở đi. Người khác xác nhận sẽ ghi sổ theo ngày chi. Hệ thống không chuyển tiền. Mỗi kỳ hỗ trợ một lần thanh toán phần còn lại cho cả chi nhánh.
7. Tải Excel, in PDF cá nhân, đối chiếu báo cáo tổng hợp và lũy kế thuế. Không dùng bảng lũy kế thay tờ khai quyết toán.

## Ca đêm, bảo hiểm và chi lương

- Khai ca đêm có giờ kết thúc nhỏ hơn giờ bắt đầu. Chọn tháng của ngày vào ca. Tách phút nghỉ đêm trong tổng nghỉ, nhập riêng tăng ca và tiền tăng ca đã duyệt. Mẫu CSV máy chấm công nằm trong trang Chấm công. Mỗi nhân viên có một ca chính mỗi ngày. Nếu nghỉ cả trong và ngoài khung đêm, nhập rõ số phút nghỉ đêm.
- Đơn giá giờ thường lấy từ mục đầu vào hoặc hợp đồng tính giờ. Tỷ lệ phụ trội đêm nhập theo phần trăm, ví dụ 30. Kiểm tra riêng tiền tăng ca ban đêm theo [Điều 98 Bộ luật Lao động](https://datafiles.chinhphu.vn/cpp/files/vbpq/2026/02/18-vbhn-vpqh.pdf#page=38).
- Khi ghi nhận từ 14 ngày nghỉ không lương, rà soát lý do và căn cứ bảo hiểm. Chọn giữ nguyên hoặc nhập ba căn cứ riêng kỳ này. Xác minh từng trường hợp trước khi duyệt.
- Sau duyệt lương, nhập tài khoản từng người, người khác duyệt rồi tải Excel. Đối chiếu với mẫu ngân hàng trước khi chuyển. Tệp kết quả có bốn cột reference,account,amount,status. Cần khớp toàn bộ giao dịch với SUCCESS. Không tải tệp lên dịch vụ công cộng. Lưu chứng từ ngân hàng gốc riêng.
- Lũy kế theo tháng thực chi trong chi nhánh. Thuế năm chỉ ước tính khi đủ 12 tháng chi, mỗi tháng tính giảm trừ một lần. Xác minh riêng khi có nhiều kỳ cùng trả một tháng, thay đổi người phụ thuộc, tạm ứng, nhiều nơi trả thu nhập hoặc chi qua năm.

## Phạm vi kiểm thử

Áp dụng thử biểu lũy tiến theo tháng năm 2026 cho cá nhân cư trú. Không tự xác định tình trạng cư trú, miễn thuế, điều kiện tham gia bảo hiểm, thời gian giảm trừ hoặc tự nộp hồ sơ. Chưa tự phân bổ nhiều hợp đồng trong một tháng, chuyển công liên chi nhánh, ký chuyển khoản hàng loạt hay lập hồ sơ quyết toán chính thức. Điều chỉnh sau duyệt phải đối chiếu cả sổ kế toán, không tự đảo bảng lương.

Tham chiếu [thuế tiền lương](https://xaydungchinhsach.chinhphu.vn/thue-thu-nhap-ca-nhan-doi-voi-thu-nhap-tu-tien-luong-tien-cong-119260703141953435.htm), [bảo hiểm](https://chinhsachonline.chinhphu.vn/chu-ho-kinh-doanh-dong-bhxh-bat-buoc-muc-nao-90315.htm) và [kinh phí công đoàn](https://xaydungchinhsach.chinhphu.vn/toan-van-luat-cong-doan-119241217155547243.htm).
