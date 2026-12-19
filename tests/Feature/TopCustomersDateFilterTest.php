<?php

namespace Tests\Feature;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Polirium\Core\Base\Http\Models\User;
use Polirium\Modules\Product\Widgets\TopCustomersWidget;
use Tests\TestCase;

class TopCustomersDateFilterTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->app['view']->addNamespace('modules/product', base_path('platform/modules/product/resources/views'));
        Carbon::setTestNow('2026-12-04 12:00:00');
        config([
            'database.default' => 'top_customers_test',
            'database.connections.top_customers_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
        ]);
        $user = new User();
        $user->id = 1;
        $this->actingAs($user);
        session()->put('user_branch_1', 1);
        DB::statement('CREATE TABLE customers (id INTEGER PRIMARY KEY, name TEXT, phone TEXT)');
        DB::statement('CREATE TABLE product_payments (id INTEGER PRIMARY KEY, customer_id INTEGER, branch_id INTEGER, status TEXT, created_at TEXT, completed_at TEXT, value INTEGER, total_cost INTEGER)');
        DB::statement('CREATE TABLE product_payment_products (id INTEGER PRIMARY KEY, product_payment_id INTEGER, amount INTEGER, total INTEGER)');
        foreach ([1, 2, 3] as $id) {
            DB::table('customers')->insert(['id' => $id, 'name' => 'Demo customer ' . $id, 'phone' => '']);
        }
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public static function periods(): array
    {
        return [
            'today' => ['today', '2026-12-04'],
            'week' => ['week', '2026-11-30'],
            'month' => ['month', '2026-12-01'],
            'year' => ['year', '2026-01-01'],
        ];
    }

    #[DataProvider('periods')]
    public function test_ranking_uses_sale_creation_date_and_keeps_branch_and_status_filters(string $period, string $start): void
    {
        $inside = Carbon::parse($start)->addHours(1)->toDateTimeString();
        $outside = Carbon::parse($start)->subDay()->toDateTimeString();
        $rows = [
            // An older sale completed today must stay in its original period.
            [1, 2, 1, 'success', $outside, now()->toDateTimeString(), 3000000],
            // Completing a sale later must not move it out of its sales period.
            [2, 1, 1, 'success', $inside, now()->addDay()->toDateTimeString(), 100000],
            [3, 1, 1, 'success', $inside, null, 50000],
            [4, 3, 2, 'success', $inside, null, 9000000],
            [5, 2, 1, 'cancel', $inside, null, 8000000],
        ];
        foreach ($rows as [$id, $customer, $branch, $status, $created, $completed, $value]) {
            DB::table('product_payments')->insert([
                'id' => $id, 'customer_id' => $customer, 'branch_id' => $branch, 'status' => $status,
                'created_at' => $created, 'completed_at' => $completed, 'value' => $value, 'total_cost' => $value,
            ]);
            DB::table('product_payment_products')->insert([
                'id' => $id, 'product_payment_id' => $id, 'amount' => 2, 'total' => $value,
            ]);
        }

        $widget = new TopCustomersWidget();
        $widget->setPeriod($period);
        $data = $widget->render()->getData();

        $this->assertSame(1, $data['totalCustomers']);
        $this->assertSame([1], $data['customers']->pluck('id')->all());
        $this->assertEquals(150000, $data['customers']->first()->total_spent);
        $this->assertEquals(2, $data['customers']->first()->total_orders);
        $this->assertEquals(4, $data['customers']->first()->total_quantity);
    }
}
