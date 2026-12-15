# Kế toán Việt Nam

Module `vnaccounting` có menu cấp cao nhất, quyền, bộ định tuyến và migration riêng. Module `accounting` tiếp tục quản lý sổ quỹ và chức năng cũ. Có thể bật từng module độc lập.

## Nâng cấp từ phiên bản tích hợp

1. Sao lưu cơ sở dữ liệu. Kiểm tra lịch sử migration trước khi bật module. Các tệp tạo bảng `vn_*` giữ nguyên tên và nội dung. Nếu đã có bảng nhưng thiếu bản ghi migration tương ứng, dừng để đối chiếu lịch sử cài đặt. Không chạy lại migration tạo bảng bằng tay.
2. Vào Quản lý module, quét lại danh sách và bật **Kế toán Việt Nam**. Không gỡ cài đặt module cũ và không rollback bảng đã có dữ liệu. Nếu chỉ tắt module mới, dữ liệu vẫn nằm trong các bảng cũ.
3. Cấp quyền theo vai trò ở nhóm **Kế toán Việt Nam**. Không tự cấp thêm quyền cho người dùng có quyền sổ quỹ. Chuyển từng quyền `accountings.ledger.*` sang `vnaccounting.ledger.*` tương ứng gồm view, manage, create, post, close, export. Quyền giá vốn là `vnaccounting.cogs`, quyền truy cập hóa đơn điện tử là `vnaccounting.invoices`. Cấu hình nhà cung cấp vẫn yêu cầu `settings.edit`.
4. Đổi liên kết đã lưu từ `/admin/accountings/ledger` sang `/admin/vnaccounting/ledger` với tiền tố quản trị của từng máy. Đối chiếu sổ, kỳ khóa và chứng từ cũ theo từng chi nhánh. Kiểm tra người lập và người duyệt bằng hai tài khoản khác nhau.
5. HRM ghi sổ qua module mới. Cần bật module và cấp quyền lập hoặc duyệt tương ứng. Báo cáo TNCN dùng dữ liệu HRM. Đối chiếu mua bán, giá vốn và hóa đơn điện tử cần các bảng nguồn liên quan. Mã loại chứng từ trả hàng lịch sử được giữ để đọc thẻ kho cũ.

## Kiểm thử

- `php tests/vn-module.php` kiểm tra đăng ký độc lập và đồng thời.
- `php tests/accounting-operations.php` kiểm tra sổ, nhân sự, tài sản, giá thành, ngoại tệ, thuế và kết nối hóa đơn giả lập.

Xem [hướng dẫn nghiệp vụ](OPERATIONS.md) và [phạm vi nghiệm thu](ACCOUNTING-PLAN.md).
