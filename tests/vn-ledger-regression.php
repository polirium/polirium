<?php

use Illuminate\Database\Capsule\Manager;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Facade;
use Illuminate\Validation\ValidationException;
use Polirium\Modules\Accounting\Services\VietnamLedger;

require dirname(__DIR__) . '/vendor/autoload.php';
require_once dirname(__DIR__) . '/platform/modules/accounting/src/Services/VietnamLedger.php';

$app = new Illuminate\Foundation\Application(dirname(__DIR__));
$app->register(Illuminate\Translation\TranslationServiceProvider::class);
$app->register(Illuminate\Validation\ValidationServiceProvider::class);
$capsule = new Manager($app);
$app->instance('files', new Illuminate\Filesystem\Filesystem());
$app['config']['app.locale'] = 'vi';
$app['config']['app.fallback_locale'] = 'en';
$capsule->addConnection(['driver' => 'sqlite', 'database' => ':memory:', 'foreign_key_constraints' => true]);
$app->instance('db', $capsule->getDatabaseManager());
$app->bind('db.schema', fn () => DB::connection()->getSchemaBuilder());
Facade::setFacadeApplication($app);

function verify(bool $ok): void
{
    if (! $ok) {
        throw new RuntimeException('Ledger check failed at ' . debug_backtrace()[0]['line']);
    }
}

function rejected(callable $fn): void
{
    try {
        $fn();
    } catch (ValidationException|UniqueConstraintViolationException|Illuminate\Database\RecordNotFoundException $e) {
        return;
    }

    throw new RuntimeException('Unexpected write at ' . debug_backtrace()[0]['line']);
}

verify(DB::connection()->getDatabaseName() === ':memory:');
$compiler = new Illuminate\View\Compilers\BladeCompiler($app['files'], sys_get_temp_dir());
$template = file_get_contents(dirname(__DIR__) . '/platform/modules/accounting/resources/views/ledger.blade.php');
$compiled = $compiler->compileString(str_replace(['<x-ui.layouts::app>', '</x-ui.layouts::app>'], '', $template));
token_get_all($compiled, TOKEN_PARSE);
verify($app['validator']->make(['ym' => '2026-01'], [
    'ym' => ['required', 'date_format:Y-m', 'after_or_equal:2026-01', 'before:2100-01'],
])->passes());
$migration = require dirname(__DIR__) . '/platform/modules/accounting/database/migrations/2026_12_14_120000_create_vn_accounting_books.php';
$extension = require dirname(__DIR__) . '/platform/modules/accounting/database/migrations/2026_12_14_150000_extend_vn_journal.php';
require_once dirname(__DIR__) . '/platform/modules/accounting/src/Services/JournalReport.php';
$openingSchema = require dirname(__DIR__) . '/platform/modules/accounting/database/migrations/2026_12_14_180000_create_vn_openings.php';
require_once dirname(__DIR__) . '/platform/modules/accounting/src/Services/OpeningBalances.php';
$migration->up();
$extension->up();
$openingSchema->up();
$openingSchema->down();
$extension->down();
$migration->down();
DB::statement('CREATE TABLE product_payments (id INTEGER PRIMARY KEY, branch_id INTEGER, code TEXT, value INTEGER, status TEXT, created_at TEXT)');
DB::table('product_payments')->insert(['branch_id' => 101, 'code' => 'TEST-SALE', 'value' => 45000, 'status' => 'success', 'created_at' => '2031-01-31 23:59:59']);
$migration->up();
$extension->up();
$openingSchema->up();
$ledger = new VietnamLedger();
$ledger->open(101, 2031, 'Demo A', 'TT99', 77);
$ledger->open(102, 2031, 'Demo B', 'TT152', 77);
$a = $ledger->book(101, 2031);
$b = $ledger->book(102, 2031);
$p = $ledger->period($a, 1)->first();
verify($ledger->differences($a, $p)->count() === 1);
verify($ledger->differences($a, $p)->paginate(10, ['*'], 'sales', 1)->total() === 1);
verify($ledger->differences($b, $ledger->period($b, 1)->first())->count() === 0);
$row = ['description' => 'Test', 'reference' => 'TEST-1', 'date' => '2031-01-31', 'kind' => 'sale',
    'amount' => 45000, 'debit' => '131', 'credit' => '511', 'sale_id' => 1];
rejected(fn () => $ledger->change($a, 1, 77, 'close', []));
rejected(fn () => $ledger->change($b, 1, 77, 'draft', $row));
rejected(fn () => $ledger->change($a, 1, 77, 'draft', ['amount' => 123] + $row));
rejected(fn () => $ledger->change($a, 2, 77, 'draft', $row));
$ledger->change($a, 1, 77, 'draft', $row);
rejected(fn () => $ledger->change($a, 1, 77, 'draft', ['reference' => 'TEST-2'] + $row));
rejected(fn () => $ledger->change($a, 1, 77, 'post', ['entry' => 1]));
rejected(fn () => $ledger->change($b, 1, 78, 'post', ['entry' => 1]));
$ledger->change($a, 1, 78, 'post', ['entry' => 1]);
verify($ledger->differences($a, $p)->count() === 0);
DB::table('product_payments')->update(['status' => 'cancel']);
verify($ledger->differences($a, $p)->count() === 1);
$ledger->change($a, 1, 77, 'reverse', ['reference' => 'TEST-R', 'entry' => 1] + $row);
$ledger->change($a, 1, 78, 'post', ['entry' => 2]);
verify($ledger->entries($p->id)->where('id', 2)->value('debit') === '511');
verify($ledger->differences($a, $p)->count() === 0);
DB::table('product_payments')->update(['status' => 'success']);
rejected(fn () => $ledger->change($a, 1, 78, 'close', []));
$ledger->change($a, 1, 77, 'draft', ['reference' => 'TEST-NEW'] + $row);
DB::table('product_payments')->update(['value' => 46000]);
rejected(fn () => $ledger->change($a, 1, 78, 'post', ['entry' => 3]));
DB::table('product_payments')->update(['value' => 45000]);
$ledger->change($a, 1, 78, 'post', ['entry' => 3]);
verify($ledger->differences($a, $p)->count() === 0);
$ledger->change($a, 1, 78, 'close', []);
rejected(fn () => $ledger->change($a, 1, 77, 'draft', ['kind' => 'other'] + $row));
$ledger->change($b, 1, 77, 'draft', ['kind' => 'receipt'] + $row);
rejected(fn () => $ledger->change($b, 1, 78, 'close', []));
$ledger->change($b, 1, 77, 'discard', ['entry' => 4]);
$ledger->change($b, 1, 78, 'close', []);
DB::statement('CREATE TABLE vendor_purchases (id INTEGER PRIMARY KEY, branch_id INTEGER, code TEXT, need_pay INTEGER, status TEXT, created_at TEXT)');
DB::table('vendor_purchases')->insert(['branch_id' => 101, 'code' => 'TEST-P', 'need_pay' => 11000, 'status' => 'success', 'created_at' => '2031-02-05 08:01:00']);
$multi=['date' => '2031-02-05', 'reference' => 'MULTI', 'description' => 'Demo', 'partner' => 'Demo',
    'kind' => 'purchase', 'purchase_id' => 1, 'amount' => 11000, 'lines' => [
        ['debit' => '156', 'credit' => '331', 'amount' => 10000],
        ['debit' => '133', 'credit' => '331', 'amount' => 1000],
    ]];
$feb=$ledger->period($a, 2)->first();
rejected(fn () => $ledger->change($a, 2, 78, 'close', []));
rejected(fn () => $ledger->change($a, 2, 77, 'draft', ['amount' => 12000] + $multi));
$ledger->change($a, 2, 77, 'draft', $multi);
$ledger->change($a, 2, 78, 'post', ['entry' => 5]);
verify($ledger->differences($a, $feb, true)->count() === 0);
$report=new Polirium\Modules\Accounting\Services\JournalReport($ledger);
$figures=$report->forMonth($a, $feb, 'accounts', '331');
verify($figures['running'] === '-11000' && $figures['balances'][131]['opening'] === '45000');
verify($figures['partners'][331]['Demo']['credit'] === '11000');
$ledger->change($a, 2, 77, 'reverse', ['reference' => 'R2', 'entry' => 5] + $multi);
$ledger->change($a, 2, 78, 'post', ['entry' => 6]);
verify($report->forMonth($a, $feb, 'accounts', '331')['running'] === '0');
verify($ledger->differences($a, $feb, true)->count() === 1);
$openings=new Polirium\Modules\Accounting\Services\OpeningBalances($ledger);
$ledger->open(103, 2031, 'Example Co', 'TT133', 77);
$ledger->open(103, 2032, 'Example Co', 'TT133', 77);
$first=$ledger->book(103, 2031);
$next=$ledger->book(103, 2032);
$input=['rows' => "111;900;0\n131;300;0;A\n131;0;200;B\n411;0;1000", 'reason' => 'Test'];
rejected(fn () => $openings->change($first, 77, 'submit', ['rows' => '111;200;0'] + $input));
rejected(fn () => $openings->change($first, 77, 'submit', ['rows' => "131;200;0\n411;0;200"] + $input));
rejected(fn () => $openings->change($first, 77, 'submit', ['rows' => "111;200;0\n111;0;200"] + $input));
$openings->change($first, 77, 'submit', $input);
rejected(fn () => $openings->change($first, 77, 'approve', ['batch' => 1]));
rejected(fn () => $openings->change($next, 78, 'approve', ['batch' => 1]));
rejected(fn () => $ledger->change($first, 1, 78, 'close', []));
$jan=$ledger->period($first, 1)->first();
verify($report->forMonth($first, $jan, 'cash', null)['running'] === '0');
$openings->change($first, 78, 'approve', ['batch' => 1]);
$initial=$report->forMonth($first, $jan, 'cash', null);
verify($initial['running'] === '900' && $initial['cash']['in'] === '0');
[$trial,$sum]=$openings::trial($initial['positions']);
verify($sum['startDr'] === '1200' && $sum['startCr'] === '1200' && $sum['debit'] === '0');
verify($trial[131]['endDr'] === '300' && $trial[131]['endCr'] === '200');
$openings->change($first, 77, 'submit', $input);
$openings->change($first, 78, 'reject', ['batch' => 2]);
verify(count($openings::approved($first->id)) === 4);
rejected(fn () => $openings->change($next, 77, 'carry', []));
foreach (range(1, 12) as $month) {
    $ledger->change($first, $month, 78, 'close', []);
}
rejected(fn () => $openings->change($first, 77, 'submit', $input));
$openings->change($next, 77, 'carry', []);
$openings->change($next, 78, 'approve', ['batch' => 3]);
verify($report->forMonth($next, $ledger->period($next, 1)->first(), 'accounts', '131')['running'] === '100');
DB::table('vn_entry_lines')->delete();
DB::table('vn_entries')->delete();
$openingSchema->down();
$extension->down();
$migration->down();
verify(DB::table('product_payments')->count() === 1);
echo "Vietnam ledger OK\n";
