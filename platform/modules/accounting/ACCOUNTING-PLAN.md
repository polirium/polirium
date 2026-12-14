# Kế toán Việt Nam | Kế hoạch triển khai và nghiệm thu

Phạm vi bản demo ngày 14/12/2026 là sổ quản trị nội bộ theo chi nhánh, năm và tháng. Không tự ghi dữ liệu vào kho, phát hành hóa đơn hoặc gửi tờ khai. Chỉ dùng dữ liệu giả lập khi nghiệm thu.

## 1. Không gian làm việc

Từ menu Kế toán mở trực tiếp màn hình cần dùng. Trong sổ, thanh bên giữ nguyên tháng và chỉ ra vị trí hiện tại. Trên điện thoại dùng bộ chọn phân hệ. Khi đổi chi nhánh phải tải lại, máy chủ từ chối ghi từ biểu mẫu của chi nhánh trước.

| Nhóm | Luồng đã triển khai | Điều kiện kiểm thử |
|---|---|---|
| Điều hành | Tổng quan → chờ duyệt → nhật ký → chi tiết | Tìm chứng từ, xem từng định khoản, chặn tự duyệt |
| Bán hàng | Bán hàng → khách trả hàng → công nợ | Đúng ngày, chi nhánh, số tiền và phần thuế nhập riêng |
| Mua hàng | Nhập hàng → trả hàng nhập → công nợ | Đối chiếu phải trả và giá trị trả sau giảm giá |
| Kho hàng | Nhập xuất tồn → giá vốn → hoàn giá vốn | Dùng giá tại giao dịch, chặn giá bất nhất, nhận diện đứt thẻ kho |
| Tiền và công nợ | Thu, chi → sổ tiền → đối chiếu | Kiểm tra đối tượng, theo dõi 131 và 331 riêng |
| Sổ và báo cáo | Sổ cái, cân đối, kết quả, tài chính, thuế, sổ hộ | Chỉ lấy bút toán đã duyệt, kiểm tra kỳ và lũy kế, tách số dư theo đối tượng |
| Cuối kỳ | Kết chuyển → duyệt → khóa → chuyển số dư năm | Chặn nguồn thay đổi và chứng từ đang chờ, đảo khi có điều chỉnh |

## 2. Kịch bản nghiệm thu demo

1. Mở sổ thử từng chế độ. Nhập số dư cân bằng và duyệt bằng người thứ hai. Kiểm tra tài khoản và đối tượng trên bảng cân đối.
2. Dùng phiếu bán 1.100, tách thuế 100, giá vốn 600. Ghi nhận trả hàng 100 và hoàn giá vốn 300. Nhập hàng 500, trả nhà cung cấp 50. Kết quả kỳ thử là 600 nếu không ghi nhận thêm thuế hoặc chi phí.
3. Chọn nhiều dòng. Thay đổi một nguồn trước lúc gửi để kiểm tra cả lô bị từ chối. Thử tạo trùng, loại nháp rồi tạo lại. Thử sửa giá trên dữ liệu thử sau lúc lập và trước khi duyệt.
4. So sánh thẻ kho với tồn hiện tại và kiểm tra lịch sử các dòng bị đứt. Chỉ dùng phiếu kiểm kê đã duyệt để xử lý lệch thực tế. Kiểm tra phiếu gốc, hàng khuyến mại, hàng combo và các lần đổi trả trước khi duyệt giá vốn.
5. Kiểm tra số dư 911, kết quả trước và sau kết chuyển, sau đảo và sau khóa. Khóa kỳ là thao tác vĩnh viễn, chỉ thử trong cơ sở dữ liệu tách biệt.
6. Kiểm thử từ chối theo vai trò, điều hướng trên máy tính và điện thoại, xuất CSV và in. Đối chiếu sổ tháng đã chốt với kế toán phụ trách trước khi cân nhắc production.

## 3. Hạng mục còn lại trước khi dùng chính thức

| Thứ tự | Hạng mục | Đầu ra và điều kiện hoàn thành |
|---|---|---|
| P0 | Chính sách từng đơn vị | Kế toán duyệt sơ đồ tài khoản, phương pháp tồn kho, phương pháp thuế, kỳ tài chính, quy tắc hoàn trả, ghi nhận công nợ và xử lý thông tin thiếu |
| P0 | Kiểm soát nguồn | Liên kết phiếu gốc và thanh toán từng phần, phân bổ thuế và giảm giá, kiểm tra chứng từ bị hủy, thiếu giá, thiếu phiếu trả hoặc chưa ghi giá vốn, đối chiếu cả chứng từ cũ nhập tay |
| P0 | Kho và công nợ | Đối chiếu giá trị TK 156 với sổ chi tiết, tuổi nợ từng hóa đơn, chuẩn hóa mã đối tượng, thử tải nhiều năm và phân quyền xem số liệu nhạy cảm |
| P1 | Ngân hàng, quỹ | Nhập sao kê chống trùng, ghép dòng, phân bổ thanh toán, xác nhận số dư từng ngân hàng và từng quỹ |
| P1 | Tài sản, công cụ, lương | Thẻ tài sản, lịch khấu hao, phân bổ trả trước, bảng lương và bảo hiểm, kiểm tra tổng chi tiết bằng sổ cái |
| P1 | Báo cáo và thuế | Ánh xạ chỉ tiêu, số so sánh, lưu chuyển tiền tệ, thuyết minh, sổ hộ theo nhóm ngành và phương pháp thuế, so khớp bộ mẫu với kế toán và văn bản đang áp dụng |
| P2 | Tích hợp | Chọn nhà cung cấp hóa đơn, chữ ký số, môi trường thử và tài khoản được ủy quyền. Thử gửi, nhận trạng thái, chống gửi lặp và lưu vết |
| P2 | Vận hành | Thử khôi phục bản sao, chạy song song một kỳ, có biên bản đối chiếu, phê duyệt triển khai và phương án quay lui |

## 4. Giới hạn của bản demo

Đề xuất định khoản theo công nợ, chưa tự suy ra thuế suất hoặc tách thanh toán. Đơn giá thẻ kho lúc trả có thể khác giá xuất ban đầu. Nhân viên cần kiểm tra độc lập. Kết chuyển tính trên phát sinh tháng và tập tài khoản đã hỗ trợ. Báo cáo tình hình tài chính nhóm theo đầu tài khoản, chưa ánh xạ thành bộ biểu mẫu nộp. Sổ hộ tách bán, mua, trả, thu và chi. Không sử dụng các bảng này thay hồ sơ khai thuế.
