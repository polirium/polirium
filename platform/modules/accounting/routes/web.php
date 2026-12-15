<?php

use Illuminate\Support\Facades\Route;

Route::prefix(admin_prefix())
    ->middleware(['web', 'auth'])
    ->namespace('Polirium\Modules\Accounting\Http\Controllers')
    ->group(function () {
        Route::prefix('accountings')->name('accountings.')->group(function () {
            Route::get('invoice-provider', 'VietnamLedgerController@provider')
                ->name('provider')->middleware('can:settings.edit');
            Route::post('invoice-provider', 'VietnamLedgerController@saveProvider')
                ->name('provider.save')->middleware('can:settings.edit');
            Route::get('ledger', 'VietnamLedgerController@index')->name('ledger')->middleware('can:accountings.ledger.view');
            foreach (require __DIR__ . '/../config/ledger_sections.php' as $section => $item) {
                Route::get('ledger/' . $section, 'VietnamLedgerController@section')
                    ->defaults('section', $section)->name('ledger.' . $section)->middleware('can:accountings.ledger.view');
            }
            Route::post('ledger/operation', 'VietnamLedgerController@operation')->name('ledger.operation')
                ->middleware(['can:accountings.ledger.view','can:accountings.ledger.create']);
            Route::get('ledger/annual-tax', 'VietnamLedgerController@annual')->name('ledger.annual.export')
                ->middleware(['can:accountings.ledger.view','can:accountings.ledger.export','can:hrm.salary','can:hrm.export']);
            Route::post('ledger/invoice-draft', 'VietnamLedgerController@invoiceDraft')->name('ledger.invoice-draft')
                ->middleware(['can:accountings.ledger.view','can:accountings.ledger.manage','can:accountings.payments']);
            Route::post('ledger/opening', 'VietnamLedgerController@opening')->name('ledger.opening')->middleware('can:accountings.ledger.view');
            Route::post('ledger/company', 'VietnamLedgerController@company')->name('ledger.company.save')
                ->middleware(['can:accountings.ledger.view', 'can:accountings.ledger.manage']);
            Route::get('ledger/pdf', 'VietnamLedgerController@pdf')->name('ledger.pdf')
                ->middleware(['can:accountings.ledger.view', 'can:accountings.ledger.export']);
            Route::get('ledger/export', 'VietnamLedgerController@export')->name('ledger.export')
                ->middleware(['can:accountings.ledger.view', 'can:accountings.ledger.export']);
            Route::post('ledger', 'VietnamLedgerController@store')->name('ledger.store')->middleware('can:accountings.ledger.view');
            Route::get('', 'AccountingController@index')->name('index')->middleware('can:accountings.index');
            Route::get('invoices', 'AccountingController@invoice')->name('invoice')->middleware('can:accountings.invoices');

            Route::prefix('payment')->name('payment.')->group(function () {
                Route::get('', 'AccountingController@paymentIndex')->name('index')->middleware('can:accountings.payments');
                Route::get('refund', 'AccountingController@paymentRefund')->name('refund')->middleware('can:accountings.refunds');
                Route::get('refund/{id}', 'AccountingController@paymentRefundDetail')->name('refund.detail')->middleware('can:accountings.refunds');
                Route::get('export/{id}', 'AccountingController@exportInvoice')->name('export')->middleware('can:accountings.payments');
                Route::get('copy/{id}', 'AccountingController@copyInvoice')->name('copy')->middleware('can:accountings.payments');
                Route::get('{id}', 'AccountingController@show')->name('show')->where('id', '[0-9]+')->middleware('can:accountings.payments');
            });
            Route::prefix('report')->name('report.')->group(function () {
                Route::get('sales', 'AccountingController@salesReport')->name('sales')->middleware('can:accountings.payments');
            });
        });
    });
