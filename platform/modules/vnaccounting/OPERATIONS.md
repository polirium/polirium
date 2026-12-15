# Nghiệp vụ kế toán trên Polirium

## Trước khi nhập

Sao lưu cơ sở dữ liệu demo rồi chạy migration của module Kế toán Việt Nam (vnaccounting). Mở sổ doanh nghiệp, chọn đúng chi nhánh và tháng. Người lập cần quyền xem và tạo chứng từ. Người khác có quyền ghi sổ duyệt trong **Chờ duyệt**. Mở lại nhật ký từ mã phiếu để kiểm tra định khoản. Không nhập giao dịch đã hạch toán ở luồng mua hoặc bán khác.

## Tài sản và công cụ

1. Chọn Tài sản cố định hoặc Công cụ dụng cụ. Nhập mã thẻ duy nhất, tên, ngày sử dụng, giá trị phân bổ bằng đồng, số tháng, tài khoản nguồn và tài khoản chi phí. Nếu Có 331, nhập tên nhà cung cấp thống nhất với sổ công nợ.
2. Xác minh điều kiện ghi nhận, thời gian sử dụng và tài khoản trước khi trình. Hệ thống tạo Nợ 211 hoặc 242. Màn hình này dùng cho giá trị đã xác định và không tự tách VAT.
3. Sau khi duyệt, lập kỳ phân bổ sớm nhất còn thiếu. Đối chiếu Nợ chi phí và Có 214 hoặc 242. Phân bổ đường thẳng tính từ ngày đưa vào sử dụng, làm tròn lũy kế đến đồng. Ví dụ 12 triệu, 12 tháng, bắt đầu ngày 16/04 thì kỳ đầu là 500.000 đồng.
4. Để nối sang năm tiếp theo, mở sổ cùng tên đơn vị, chi nhánh và chế độ. Đối chiếu số dư đầu kỳ. Lịch phân bổ không tự chuyển số dư sổ cái.
5. Ghi giảm tài sản đã khấu hao hết sau khi có quyết định ngừng sử dụng. Doanh thu thanh lý, thuế, ghi giảm trước hạn và thay đổi ước tính cần xử lý riêng. Chỉ đảo cùng tháng mở, từ nghiệp vụ gần nhất về trước.

## Giá thành

Tập hợp chi phí trên TK 154. Chọn Giá thành, nhập mã lô và một loại thành phẩm. Tổng giá thành bằng dở dang đầu kỳ cộng vật liệu, nhân công và chi phí chung, trừ dở dang cuối kỳ và thu hồi. Đối chiếu với chi tiết lô. Hệ thống kiểm tra số dư tổng hợp TK 154 khi lập và duyệt, chưa tách số dư từng lô. Bút toán Nợ 155 Có 154 chỉ ghi giá trị. Lập phiếu nhập kho vật lý riêng và tránh hạch toán trùng.

## Ngoại tệ

Dùng cho phải thu bán hàng hoặc phải trả mua hàng mới, chưa có thuế. Nhập nguyên tệ và tỷ giá bằng VND cho một đơn vị. Xác định tỷ giá theo chính sách áp dụng tại đơn vị. Khi tất toán toàn bộ, nhập tỷ giá nhận hoặc xuất ngoại tệ phù hợp. Đối chiếu TK 1122 và lãi lỗ 515, 635. Không dùng cho thanh toán từng phần, ứng trước hay đánh giá lại cuối năm.

## Quyết toán thuế

Trong Sổ kế toán chọn Quyết toán TNCN. Cần quyền xem lương. Tải Excel cần quyền xuất cả lương và kế toán. Đối chiếu thu nhập từng lần chi, số thuế trên lương và bảo hiểm. Kiểm tra lại mã số thuế, ủy quyền, người phụ thuộc, thu nhập khác và chứng từ đã nộp. Phạm vi từng chi nhánh, lương lũy tiến. File là bảng làm việc, chưa lập XML, ký hay nộp hồ sơ. Chọn mẫu đang áp dụng trên HTKK theo lộ trình chuyển tiếp.

## Viettel S-Invoice

Chỉ dùng trên demo với dữ liệu giả. Quản trị viên đặt SINVOICE_SANDBOX_ORIGIN trong môi trường máy chủ bằng địa chỉ HTTPS thử nghiệm do Viettel cấp, không kèm đường dẫn. Nạp lại cấu hình ứng dụng. Trong Cài đặt chọn Viettel và Thử nghiệm, nhập thông tin nhà cung cấp cấp riêng cho môi trường thử. Không ghi bí mật vào mã nguồn.

Trong Hóa đơn điện tử chọn phiếu, kiểm tra tên hàng và người mua, chọn một mức thuế chung, xác nhận giá đã gồm thuế rồi gửi nháp. Cần quyền quản lý sổ và xem thanh toán. Chưa hỗ trợ chiết khấu, nhiều mức thuế hoặc phiếu không khớp tổng. Đối chiếu bản nháp trên Viettel. Khi chưa rõ trạng thái, tra cứu theo mã giao dịch trước khi xử lý tiếp. Không xóa lịch sử để gửi lại. Chưa kết nối MISA hoặc ký phát hành chính thức.

## Kiểm thử và căn cứ

Chạy php tests/accounting-operations.php với PHP 8.4, SQLite, bcmath và phụ thuộc Composer. Kiểm thử dùng dữ liệu giả trong bộ nhớ, HTTP giả lập và không gửi dữ liệu đến Viettel.

- [Thông tư 99/2025/TT-BTC](https://congbao.chinhphu.vn/tai-ve-van-ban-so-99-2025-tt-btc-46529-59637?format=pdf)
- [Thông tư 30/2025/TT-BTC sửa đổi quy định khấu hao](https://chinhphu.vn/?docid=213853&pageid=27160)
- [Thông tư 89/2026/TT-BTC](https://vanban.chinhphu.vn/?classid=1&docid=218974&orggroupid=4&pageid=27160)
- [Tài liệu quy trình 05/QTT-TNCN](https://cdn.thuvienphapluat.vn/uploads/tintuc/2026/12/03/Tai-lieu-huong-dan-Cuc-Thue.pdf#page=27)
- [Mô tả API S-Invoice do bên tích hợp công bố](https://www.tlptech.vn/tai-lieu-mo-ta-webservice-hoa-don-dien-tu-viettel-api). Cần đối chiếu lại hợp đồng API được Viettel cấp trước nghiệm thu.
