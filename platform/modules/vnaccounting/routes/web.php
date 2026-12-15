<?php

use Illuminate\Support\Facades\Route;

Route::prefix(admin_prefix())
    ->middleware(['web', 'auth'])
    ->namespace('Polirium\Modules\VnAccounting\Http\Controllers')
    ->group(function () {
        Route::prefix('vnaccounting')->name('vnaccounting.')->group(function () {
            Route::get('invoice-provider', 'VietnamLedgerController@provider')
                ->name('provider')->middleware('can:settings.edit');
            Route::post('invoice-provider', 'VietnamLedgerController@saveProvider')
                ->name('provider.save')->middleware('can:settings.edit');
            Route::get('ledger', 'VietnamLedgerController@index')->name('ledger')->middleware('can:vnaccounting.ledger.view');
            foreach (require __DIR__ . '/../config/ledger_sections.php' as $section => $item) {
                Route::get('ledger/' . $section, 'VietnamLedgerController@section')
                    ->defaults('section', $section)->name('ledger.' . $section)->middleware('can:vnaccounting.ledger.view');
            }
            Route::post('ledger/operation', 'VietnamLedgerController@operation')->name('ledger.operation')
                ->middleware(['can:vnaccounting.ledger.view','can:vnaccounting.ledger.create']);
            Route::get('ledger/annual-tax', 'VietnamLedgerController@annual')->name('ledger.annual.export')
                ->middleware(['can:vnaccounting.ledger.view','can:vnaccounting.ledger.export','can:hrm.salary','can:hrm.export']);
            Route::post('ledger/invoice-draft', 'VietnamLedgerController@invoiceDraft')->name('ledger.invoice-draft')
                ->middleware(['can:vnaccounting.ledger.view','can:vnaccounting.ledger.manage','can:vnaccounting.invoices']);
            Route::post('ledger/opening', 'VietnamLedgerController@opening')->name('ledger.opening')->middleware('can:vnaccounting.ledger.view');
            Route::post('ledger/company', 'VietnamLedgerController@company')->name('ledger.company.save')
                ->middleware(['can:vnaccounting.ledger.view', 'can:vnaccounting.ledger.manage']);
            Route::get('ledger/pdf', 'VietnamLedgerController@pdf')->name('ledger.pdf')
                ->middleware(['can:vnaccounting.ledger.view', 'can:vnaccounting.ledger.export']);
            Route::get('ledger/export', 'VietnamLedgerController@export')->name('ledger.export')
                ->middleware(['can:vnaccounting.ledger.view', 'can:vnaccounting.ledger.export']);
            Route::post('ledger', 'VietnamLedgerController@store')->name('ledger.store')->middleware('can:vnaccounting.ledger.view');
        });
    });
