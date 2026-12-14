<?php

$items = [['id' => 'module_hrm', 'name' => 'Nhân sự', 'route' => null, 'icon' => 'users', 'sort' => 35]];
foreach (require __DIR__ . '/pages.php' as $key => [$label, $icon, $permission]) {
    $items[] = [
        'id' => 'hrm_' . $key, 'parent' => 'module_hrm', 'name' => $label,
        'route' => 'hrm.' . $key, 'icon' => $icon, 'sort' => count($items), 'permission' => 'hrm.' . $permission,
    ];
}

return $items;
