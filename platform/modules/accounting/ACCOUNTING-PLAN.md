# Kế toán Việt Nam | Kế hoạch triển khai và nghiệm thu

Phạm vi bản demo ngày 14/12/2026 là sổ quản trị nội bộ theo chi nhánh, năm và tháng. Không tự ghi dữ liệu vào kho, phát hành hóa đơn hoặc gửi tờ khai. Chỉ dùng dữ liệu giả lập khi nghiệm thu.

## 1. Không gian làm việc

Từ menu Kế toán mở trực tiếp màn hình cần dùng. Trong sổ, bộ chọn phân hệ giữ nguyên tháng và chỉ ra vị trí hiện tại. Khi đổi chi nhánh phải tải lại, máy chủ từ chối ghi từ biểu mẫu của chi nhánh trước.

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

## 4. Rà soát luồng ghi sổ, in và hóa đơn điện tử

| Luồng | Đã kiểm tra | Còn thiếu hoặc phải xác minh trước vận hành |
|---|---|---|
| Thiết lập | Hồ sơ đơn vị theo năm, quyền quản lý, khóa chỉnh sửa sau kỳ khóa đầu tiên | Lưu phiên bản hồ sơ tại thời điểm từng lần ký, lưu hồ sơ đính kèm |
| Bán và mua | Lập thủ công, lập lô, kiểm tra trạng thái, trả hàng, tách GTGT do người nhập xác định | Tự đối chiếu hóa đơn gốc với từng dòng trả, thanh toán ngay, bù trừ, phân bổ chiết khấu và công nợ theo hạn |
| Kho | So thẻ với tồn hiện tại, giá tại giao dịch, phát hiện bất nhất | Đối chiếu giá trị tồn với sổ cái, chi phí mua, trả hàng theo giá gốc và các phiếu thiếu lịch sử. Chặn khóa với phiếu trả có giá trị dương và giá vốn có thẻ kho chưa ghi sổ. Hóa đơn không có thẻ kho cần phân biệt dịch vụ và thiếu lịch sử bằng kiểm tra riêng |
| Quỹ, ngân hàng | Phiếu thu chi, sổ tiền, chứng từ đảo, kiểm kê số dư quỹ và đối chiếu sao kê CSV theo tài khoản | Tự ghép giao dịch khác mã, tra soát chênh lệch, tài khoản ngân hàng riêng và ngoại tệ |
| Tổng hợp | Nhật ký, cân đối, kết chuyển, báo cáo nội bộ, hồ sơ hộ | Kiểm tra tính đầy đủ theo chế độ, phân bổ, khấu hao, điều chỉnh lương, đối chiếu thuế, điều chỉnh liên kỳ, số so sánh và biểu mẫu nộp |
| In và lưu | PDF sổ tháng và phiếu đã duyệt. Quyền xuất riêng. Chỉ phiếu tiền mặt đơn giản dùng tiêu đề phiếu thu hoặc phiếu chi cho doanh nghiệp | Chưa có lưu bản bất biến, ký số và biểu mẫu thuế đã nghiệm thu. Đối chiếu bản in với chứng từ gốc trước khi ký |
| Hóa đơn điện tử | Rà soát phiếu bán thành công theo chi nhánh, kiểm tra sơ bộ thông tin người mua và số dòng hàng | Chưa xác thực với nhà cung cấp, chưa ký, gửi, tra cứu, điều chỉnh hay thay thế |

### Lộ trình tích hợp hóa đơn

1. Chọn nhà cung cấp và môi trường thử. Xác nhận loại hóa đơn, mẫu, ký hiệu, MST, quyền ký, chính sách số hóa đơn và thông tin đơn vị. Tách cấu hình từng đơn vị, lưu bí mật ngoài mã nguồn.
2. Dùng một cấu trúc chung cho bên bán, bên mua, thời điểm, dòng hàng, đơn vị, số lượng, đơn giá, chiết khấu, thuế suất từng dòng, tiền thuế và tiền thanh toán. Đối chiếu tổng trước khi gửi. Không suy ngược thuế suất từ tổng tiền hoặc dùng mặc định.
3. Tách bộ kết nối cho từng dịch vụ. Tạo bản nháp, xem trước, duyệt phát hành, ký và tra cứu. Khóa yêu cầu theo đơn vị, môi trường, loại thao tác và chứng từ. Khi mất kết nối phải tra cứu mã giao dịch trước khi gửi lại.
4. Lưu lịch sử yêu cầu, trạng thái, mã tra cứu, XML đã ký và bản thể hiện PDF. Xử lý thông báo từ nhà cung cấp sau khi xác thực. Chứng từ đảo nội bộ không tự hủy hóa đơn đã phát hành.
5. Thử trùng lệnh, timeout sau khi nhà cung cấp đã nhận, trả hàng từng phần, điều chỉnh, thay thế, sai thuế và phân quyền chéo. Chỉ bật thật sau đối chiếu và phê duyệt.

Tài liệu tham khảo gồm [Viettel S-Invoice](https://solutions.viettel.vn/vi/hoa-don-dien-tu/ke-khai-hoa-don-dien-tu.html), [MISA meInvoice](https://doc.meinvoice.vn/itg/), [Nghị định 254/2026/NĐ-CP](https://vanban.chinhphu.vn/?classid=0&docid=218689&pageid=27160) và [Thông tư 91/2026/TT-BTC](https://vanban.chinhphu.vn/?docid=219006&pageid=27160).

## 5. Giới hạn của bản demo

Đề xuất định khoản theo công nợ, chưa tự suy ra thuế suất hoặc tách thanh toán. Đơn giá thẻ kho lúc trả có thể khác giá xuất ban đầu. Nhân viên cần kiểm tra độc lập. Kết chuyển tính trên phát sinh tháng và tập tài khoản đã hỗ trợ. Báo cáo tình hình tài chính nhóm theo đầu tài khoản, chưa ánh xạ thành bộ biểu mẫu nộp. Sổ hộ tách bán, mua, trả, thu và chi. Không sử dụng các bảng này thay hồ sơ khai thuế.

## Quy trình kiểm tra cuối tháng

1. Chọn đúng chi nhánh, năm và tháng. Kiểm tra số dư đầu năm trước lần khóa đầu tiên. Xử lý chứng từ chờ duyệt, đối chiếu bán hàng, mua hàng, trả hàng, kho, giá vốn và thuế.
2. Hoàn tất bảng công và duyệt ghi nhận chi phí lương. Khoản chi lương thuộc tháng thanh toán. Duyệt khoản đã chi tại Nhân sự. Trang Kỳ kế toán kiểm tra chứng từ gốc và các dòng định khoản với dữ liệu lương đã duyệt.
3. Mở Sổ tiền và chọn từng tài khoản chi tiết. Nhập mã biên bản cùng số dư kiểm kê cuối tháng cho quỹ. Với ngân hàng, chuẩn hóa tệp CSV UTF-8 theo tiêu đề date,reference,amount. Dùng ngày YYYY-MM-DD, mã chứng từ kế toán và số tiền nguyên có dấu, một dòng cho mỗi dòng phát sinh trên tài khoản. Bảo quản sao kê gốc tại đơn vị.
4. Người lập có quyền tạo chứng từ. Người khác có quyền ghi sổ kiểm tra bản gốc và xác nhận. Hồ sơ mới thay thế hiệu lực hồ sơ trước. Nếu sổ thay đổi, đối chiếu lại. Bước đối chiếu quỹ và sao kê chỉ chặn khi có hồ sơ đã lập nhưng còn chờ hoặc lệch. Tài khoản chưa lập hồ sơ cần được kiểm tra riêng.
5. Kiểm tra mục Kết chuyển của doanh nghiệp, xử lý tài khoản còn vướng, trình bút toán và nhờ người khác duyệt. Chỉ khóa khi không còn phát sinh cần kết chuyển. Sau khóa không thể sửa trong kỳ. Kiểm tra kỹ trước khi xác nhận.
