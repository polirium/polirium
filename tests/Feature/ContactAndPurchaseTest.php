<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Polirium\Modules\Product\Http\Livewire\Payment\PaymentComponent;
use Polirium\Modules\Product\Http\Livewire\Payment\PaymentV2Component;
use Polirium\Modules\Vendor\Http\Livewire\Purchase\OrderComponent;
use Polirium\Modules\Vendor\Http\Livewire\Purchase\RefundComponent;
use Polirium\Modules\Vendor\Http\Model\Refund\Refund;
use Tests\TestCase;

class ContactAndPurchaseTest extends TestCase
{
    public function test_both_pos_screens_match_pasted_numbers_and_secondary_contacts(): void
    {
        require_once platform_path('modules/product/helpers/common.php');
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        DB::statement('CREATE TEMPORARY TABLE customers (id INTEGER, name TEXT, code TEXT, email TEXT, phone TEXT, phone2 TEXT)');
        DB::table('customers')->insert([
            [ 'id' => 1, 'name' => 'Fictional A', 'code' => 'TEST-A', 'email' => 'a@example.invalid', 'phone' => '0100.000-001', 'phone2' => '+84 100 000 002' ],
            [ 'id' => 2, 'name' => 'Fictional B', 'code' => 'TEST-B', 'email' => null, 'phone' => '0100000003', 'phone2' => null ],
        ]);
        foreach ([new PaymentComponent(), new PaymentV2Component()] as $pos) {
            foreach (['0100000001', " +84\u{00A0}100 000 001 ", '(0100) 000-002', 'TEST-A', 'a@example.invalid', 'Fictional A'] as $term) {
                $pos->search = ['customer' => $term];
                $this->assertSame([1], $pos->customers()->modelKeys(), $term);
            }
            $pos->search = ['customer' => '0100000099'];
            $this->assertCount(0, $pos->customers());
        }
    }

    public function test_bulk_and_individual_livewire_updates_recalculate_purchases_and_returns(): void
    {
        require_once platform_path('modules/product/helpers/common.php');
        $order = new OrderComponent();
        $order->products = [
            1 => ['amount' => 2, 'price' => 100, 'discount_value' => 10, 'discount_type' => 'percent'],
            2 => ['amount' => 0, 'price' => 50, 'discount_value' => 5, 'discount_type' => 'number'],
        ];
        $order->updatedProducts($order->products, null);
        $this->assertEquals(225, $order->state['total']);
        $order->products[1]['amount'] = 3;
        $order->updatedProducts(3, '1.amount');
        $this->assertEquals(315, $order->state['total']);
        $order->updatedState($order->state);
        $refund = new RefundComponent();
        $refund->refund = new Refund();
        $refund->products = [1 => ['price' => 100, 'amount' => 1]];
        $refund->importProducts([1 => ['price' => 100, 'amount' => 3, 'value' => 300]]);
        $refund->updatedProducts($refund->products, null);
        $this->assertEquals(300, $refund->refund->total);
    }
}
