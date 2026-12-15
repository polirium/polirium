<?php

$shortcuts = [];
foreach (require __DIR__ . '/ledger_sections.php' as $section => [$label, $icon]) {
    $shortcuts[] = [
        'id' => 'module_vnaccounting_' . $section,
        'name' => $label,
        'route' => 'vnaccounting.ledger.' . $section,
        'parent' => 'module_vnaccounting',
        'icon' => $icon,
        'sort' => 8 + count($shortcuts),
        'permission' => 'vnaccounting.ledger.view',
    ];
}

return [
    ...$shortcuts,
    [
        'id' => 'module_vnaccounting_invoice_provider',
        'name' => 'Nhà cung cấp hóa đơn điện tử',
        'route' => 'vnaccounting.provider',
        'parent' => 'core.setting',
        'icon' => 'receipt',
        'sort' => 45,
        'permission' => 'settings.edit',
    ],
    [
        'id' => 'module_vnaccounting',
        'name' => 'Kế toán Việt Nam',
        'route' => null,
        'icon' => 'book',
        'sort' => 34,
        'permission' => 'vnaccounting.ledger.view',
    ],
];
