<?php

use Illuminate\Support\Facades\Route;
use Polirium\Modules\Hrm\HrmController;

Route::prefix(admin_prefix() . '/hrm')->name('hrm.')->middleware(['web', 'auth'])->group(function () {
    foreach (require __DIR__ . '/../config/pages.php' as $page => [,, $permission]) {
        Route::get($page, [HrmController::class, 'index'])->defaults('page', $page)
            ->name($page)->middleware('can:hrm.' . $permission);
    }
    Route::post('save', [HrmController::class, 'save'])->name('save');
    Route::get('export', [HrmController::class, 'export'])->name('export')->middleware(['can:hrm.salary', 'can:hrm.export']);
});
