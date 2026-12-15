<?php

return [
    ['name' => 'Kế toán Việt Nam', 'flag' => 'vnaccounting'],
    ['name' => 'Xem sổ và đối chiếu bán hàng', 'flag' => 'vnaccounting.ledger.view', 'parent_flag' => 'vnaccounting'],
    ['name' => 'Mở sổ năm', 'flag' => 'vnaccounting.ledger.manage', 'parent_flag' => 'vnaccounting'],
    ['name' => 'Lập chứng từ kế toán', 'flag' => 'vnaccounting.ledger.create', 'parent_flag' => 'vnaccounting'],
    ['name' => 'Duyệt ghi sổ và loại bản nháp', 'flag' => 'vnaccounting.ledger.post', 'parent_flag' => 'vnaccounting'],
    ['name' => 'Khóa sổ tháng', 'flag' => 'vnaccounting.ledger.close', 'parent_flag' => 'vnaccounting'],
    ['name' => 'Xuất nhật ký kế toán', 'flag' => 'vnaccounting.ledger.export', 'parent_flag' => 'vnaccounting'],
    ['name' => 'Giá vốn và hoàn giá vốn', 'flag' => 'vnaccounting.cogs', 'parent_flag' => 'vnaccounting'],
    ['name' => 'Hóa đơn điện tử', 'flag' => 'vnaccounting.invoices', 'parent_flag' => 'vnaccounting'],
];
