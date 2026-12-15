<?php

use Illuminate\Support\Facades\DB;
use Polirium\Modules\VnAccounting\Services\Operations;
use Polirium\Modules\VnAccounting\Services\AnnualTax;
use Polirium\Modules\VnAccounting\Services\InvoiceDraft;

require __DIR__.'/hrm-regression.php';
$base = dirname(__DIR__).'/platform/modules/vnaccounting/';
foreach (['Operations','AnnualTax','InvoiceDraft'] as $service) {
    require_once $base.'src/Services/'.$service.'.php';
}
foreach (['operations','annual','assistant','navigation','reports','statements'] as $view) {
    token_get_all($compiler->compileString(file_get_contents($base.'resources/views/ledger/'.$view.'.blade.php')),TOKEN_PARSE);
}
$schema = require $base.'database/migrations/2026_12_15_020000_create_vn_operations.php';
$schema->up();
$schema->down();
$schema->up();
$ledger->open(301,2026,'Fictional Workshop','TT133',1);
$book = $ledger->book(301,2026);
$service = new Operations($ledger);
$post = function ($type,$month) use ($service,$ledger,$book) {
    $entry = $service::records($book,$type)->get()->last();
    $ledger->change($book,$month,2,'post',['entry'=>$entry->entry_id]);
    return $entry;
};
foreach (['assets','tools'] as $type) {
    $v = ['code'=>'X','type'=>$type,'name'=>'Machine','step'=>'new','amount'=>10000001,'months'=>2,'date'=>'2026-01-18','credit'=>'111','expense'=>'6422'];
    $service->create($book,1,1,$v);
    rejected(fn()=>$service->create($book,1,1,$v));
    $first=$post($type,1);
    $charge=['code'=>'X','type'=>$type,'step'=>'charge'];
    rejected(fn()=>$service->create($book,2,1,$charge));
    rejected(fn()=>$ledger->change($book,1,2,'close',[]));
    $sum=0;
    foreach ([1,2,3] as $month) {
        $service->create($book,$month,1,$charge);
        rejected(fn()=>$service->create($book,$month,1,$charge));
        $sum += $post($type,$month)->amount;
    }
    verify($sum===10000001);
    rejected(fn()=>$ledger->change($book,1,2,'reverse',['date'=>'2026-01-31','reference'=>'X','description'=>'X','entry'=>$first->entry_id]));
}
verify(!Operations::due($book,'2026-04'));
$ledger->open(301,2027,'Fictional Workshop','TT133',1);
$nextBook=$ledger->book(301,2027);
$service->create($book,12,1,['code'=>'YEAR','type'=>'tools','name'=>'Tool','step'=>'new','amount'=>10001,'months'=>2,'date'=>'2026-12-01','credit'=>'153','expense'=>'6422']);
verify(Operations::due($nextBook,'2027-01')['tools']['YEAR']['pending']);
$post('tools',12);
$charge=['code'=>'YEAR','type'=>'tools','step'=>'charge'];
$service->create($book,12,1,$charge);
$post('tools',12);
verify(Operations::due($nextBook,'2027-01')['tools']['YEAR']['amount']===5000);
$service->create($nextBook,1,1,$charge);
$ledger->change($nextBook,1,2,'post',['entry'=>Operations::records($nextBook,'tools')->get()->last()->entry_id]);
verify(!Operations::due($nextBook,'2027-01'));
$service->create($book,4,1,['type'=>'assets','code'=>'X','step'=>'retire','date'=>'2026-04-02']);
verify($post('assets',4)->amount==10000001);
rejected(fn()=>$service->create($book,4,1,['type'=>'assets','code'=>'X','step'=>'retire','date'=>'2026-04-02']));
$fx = ['code'=>'F','type'=>'forex','name'=>'Company X','step'=>'new','currency'=>'USD','foreign'=>'100.50','rate'=>'25000','debit'=>'131','credit'=>'511','date'=>'2026-03-01'];
$service->create($book,3,1,$fx);
verify($post('forex',3)->amount==2512500);
$settle=['step'=>'settle','type'=>'forex','code'=>'F','date'=>'2026-03-02','rate'=>'25100'];
$service->create($book,3,1,$settle);
verify(json_decode($post('forex',3)->details,true)['difference']===10050);
rejected(fn()=>$service->create($book,3,1,$settle));
$cost=['code'=>'P','type'=>'costing','name'=>'Item X','step'=>'new','date'=>'2026-03-30','opening'=>100,'material'=>300,'labour'=>200,'overhead'=>100,'ending'=>50,'recovery'=>20,'units'=>3];
rejected(fn()=>$service->create($book,3,1,$cost));
$ledger->change($book,3,1,'draft',['kind'=>'other','reference'=>'COST','description'=>'Test','date'=>'2026-03-01','debit'=>'154','credit'=>'111','amount'=>700]);
$ledger->change($book,3,2,'post',['entry'=>DB::table('vn_entries')->where('reference','COST')->value('id')]);
$service->create($book,3,1,$cost);
verify($post('costing',3)->amount==630);
rejected(fn()=>Operations::productCost(['ending'=>800]+$cost));
verify(!AnnualTax::rows(301,2026)['people']);
verify(count(AnnualTax::rows(201,2026)['payments'])===1);
verify(AnnualTax::workbook(201,2026)->getSheetCount()===3);
$cfg=(object)['template'=>'TEST','series'=>'X','tax_id'=>'0000000000'];
$sale=(object)['company'=>null,'name'=>'Test','value'=>108000];
$item=(object)['name'=>'Item','code'=>'X','value'=>54000,'amount'=>2,'total'=>108000,'discount_value'=>0];
$payload=InvoiceDraft::payload($cfg,$sale,[$item],8,'fictional-test');
verify($payload['summarizeInfo']['totalTaxAmount']===8000);
rejected(fn()=>InvoiceDraft::payload($cfg,$sale,[],8,'test'));
$invoiceSchema->up();
DB::statement('ALTER TABLE product_payments ADD customer_id INTEGER');
DB::statement('CREATE TABLE customers (id INTEGER PRIMARY KEY, branch_id INTEGER, name TEXT, company TEXT, vat TEXT, address TEXT)');
DB::statement('CREATE TABLE product_payment_products (id INTEGER PRIMARY KEY, product_payment_id INTEGER,product_id INTEGER, amount INTEGER, total INTEGER, value INTEGER, discount_value INTEGER)');
DB::table('products')->insert(['id'=>909,'code'=>'X','name'=>'Test item']);
foreach ([900,901] as $id) {
    DB::table('product_payments')->insert(['id'=>$id,'branch_id'=>301,'value'=>108000,'status'=>'success']);
    DB::table('product_payment_products')->insert(['product_payment_id'=>$id,'product_id'=>909,'amount'=>2,'total'=>108000,'value'=>54000,'discount_value'=>0]);
}
DB::table('vn_invoice_settings')->insert((array)$cfg+['branch_id'=>301,'provider'=>'viettel','environment'=>'sandbox',
    'account'=>'test','credential'=>Illuminate\Support\Facades\Crypt::encryptString('test'),'updated_by'=>1,'updated_at'=>now()]);
$app->instance('config',new Illuminate\Config\Repository($app['config']->toArray()));
$app['config']['modules.vnaccounting.invoice.sandbox_origin']='https://fictional-test.viettel.vn';
$client = new Illuminate\Http\Client\Factory();
Illuminate\Support\Facades\Http::swap($client);
$client->preventStrayRequests();
$sent = 0;
$client->fake(function ($request) use (&$sent) {
    if (str_ends_with($request->url(),'/auth/login')) {
        return Illuminate\Http\Client\Factory::response(['access_token'=>'mock-token']);
    }
    verify(str_contains($request->url(),'createOrUpdateInvoiceDraft/') && $request->hasHeader('Cookie','access_token=mock-token'));
    $sent++;
    return $sent===1 ? Illuminate\Http\Client\Factory::response(['errorCode'=>null,'result'=>[]])
        : Illuminate\Http\Client\Factory::response([],504);
});
$gateway = new InvoiceDraft();
$gateway->send(301,900,8,1);
rejected(fn()=>$gateway->send(301,900,8,1));
rejected(fn()=>$gateway->send(301,901,8,1));
rejected(fn()=>$gateway->send(301,901,8,1));
verify($sent===2 && DB::table('vn_invoice_attempts')->orderBy('id')->pluck('status')->all()===['sent','unknown']);
DB::table('vn_invoice_settings')->update(['environment'=>'live']);
rejected(fn()=>$gateway->send(301,900,8,1));
try {
    $schema->down();
    verify(false);
} catch (RuntimeException $e) {
    verify(str_contains($e->getMessage(),'Không thể gỡ'));
}
echo "Accounting operations OK\n";
