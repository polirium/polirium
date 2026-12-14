<?php

use Illuminate\Database\Capsule\Manager;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Schema;

require dirname(__DIR__) . '/vendor/autoload.php';

$db = new Manager();
$db->addConnection(['driver' => 'sqlite', 'database' => ':memory:']);
$app = $db->getContainer();
$app->instance('db', $db->getDatabaseManager());
$app->bind('db.schema', fn () => DB::connection()->getSchemaBuilder());
Facade::setFacadeApplication($app);
$migration = require dirname(__DIR__) . '/platform/modules/customer/database/migrations/2026_12_14_170000_allow_shared_customer_emails.php';

foreach ([false, true] as $upgrade) {
    Schema::create('customers', function (Blueprint $table) {
        $table->id();
        $table->string('email')->nullable()->unique();
        $table->string('phone')->unique();
        $table->string('code')->unique();
    });
    $first = ['email' => 'billing@example.test', 'code' => 'DEMO-A', 'phone' => 'test-a'];
    if ($upgrade) {
        DB::table('customers')->insert($first);
    }
    $migration->up();
    if (! $upgrade) {
        DB::table('customers')->insert($first);
    }
    DB::table('customers')->insert(['email' => null, 'code' => 'DEMO-B', 'phone' => 'test-b']);
    DB::table('customers')->where('code', 'DEMO-B')->update(['email' => $first['email']]);
    DB::table('customers')->insert(['email' => $first['email'], 'code' => 'DEMO-C', 'phone' => 'test-c']);
    foreach (['phone', 'code'] as $key) {
        try {
            DB::table('customers')->insert([$key => $first[$key]] + ['code' => 'DEMO-D', 'phone' => 'test-d']);

            throw new LogicException('Duplicate ' . $key . ' allowed');
        } catch (UniqueConstraintViolationException) {
        }
    }

    try {
        $migration->down();

        throw new LogicException('Rollback allowed shared emails');
    } catch (RuntimeException $e) {
        if (get_class($e) !== RuntimeException::class) {
            throw $e;
        }
    }
    if (DB::table('customers')->where('email', $first['email'])->count() !== 3) {
        throw new LogicException('Data changed');
    }
    DB::table('customers')->where('code', '<>', 'DEMO-A')->update(['email' => null]);
    $migration->down();
    if (! Schema::hasIndex('customers', 'customers_email_unique', 'unique')) {
        throw new LogicException('Unique index missing');
    }
    Schema::drop('customers');
}
echo "Shared email OK\n";
