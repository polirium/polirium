<?php

$list = [['name' => 'Nhân sự và tiền lương', 'flag' => 'hrm']];
foreach ([
    'view' => 'Xem hồ sơ và biến động', 'manage' => 'Cập nhật hồ sơ nhân sự',
    'time' => 'Chấm công, phân ca', 'lock' => 'Duyệt bảng công',
    'salary' => 'Xem hợp đồng và tiền lương', 'prepare' => 'Lập bảng lương, hợp đồng và chính sách',
    'approve' => 'Duyệt bảng lương', 'pay' => 'Xác nhận thanh toán lương', 'export' => 'Xuất dữ liệu lương',
] as $key => $name) {
    $list[] = ['flag' => 'hrm.' . $key, 'parent_flag' => 'hrm', 'name' => $name];
}

return $list;
