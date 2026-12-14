<?php

use Illuminate\Support\Facades\DB;
use Polirium\Modules\Accounting\Services\VietnamLedger;
use Polirium\Modules\Hrm\Payroll;
use Polirium\Modules\Hrm\Workflow;

require __DIR__.'/vn-ledger-regression.php';
$root = dirname(__DIR__).'/platform/modules/hrm/';
require_once $root.'src/Payroll.php';
require_once $root.'src/Workflow.php';
$hr = require $root.'database/migrations/2026_12_14_220000_create_hrm_tables.php';
$hr->up();
$hr->down();
foreach ([$migration,$extension,$openingSchema,$sources,$profiles] as $schema) {
    $schema->up();
}
$ledger = new VietnamLedger();
$ledger->open(201,2026,'Fictional Test','TT133',77);
$hr->up();
foreach (glob($root.'resources/views/*.blade.php') as $file) {
    $html = str_replace(['<x-ui.layouts::app>', '</x-ui.layouts::app>'], '', file_get_contents($file));
    token_get_all($compiler->compileString($html), TOKEN_PARSE);
}
verify(Payroll::tax(0)===0 && Payroll::tax(10000000)===500000 && Payroll::tax(30000000)===2500000);
verify(Payroll::tax(60000000)===8500000 && Payroll::tax(100000000)===20500000 && Payroll::tax(101000000)===20850000);
$w = new Workflow(201,'2026-01');
$w->change('staff',['name'=>'Employee X','joined'=>'2026-01-01','department'=>'Dept A','position'=>'Office','code'=>'STAFF-X'],77);
$id = $w->staff()->value('id');
$w->change('shift',['shift'=>'A','start'=>'08:00','end'=>'17:00'],77);
$w->change('schedule',['staff_id'=>$id,'shift'=>'A','days'=>[2]],77);
rejected(fn ()=>$w->change('lock',[],77));
$day=['staff_id'=>$id,'type'=>'work','shift'=>'A','day'=>'2026-01-02','start'=>'08:05','end'=>'17:00','break'=>60,'overtime'=>0];
Illuminate\Support\Carbon::setTestNow('2026-01-02 08:00:00');
$w->change('arrive',['staff_id'=>$id],77);
rejected(fn ()=>$w->change('arrive',['staff_id'=>$id],77));
rejected(fn ()=>$w->change('lock',[],78));
Illuminate\Support\Carbon::setTestNow('2026-01-02 17:00:00');
$w->change('depart',['staff_id'=>$id,'break'=>60,'overtime'=>0],77);
verify($w->month('time')->first()['minutes']===480);
Illuminate\Support\Carbon::setTestNow('2026-03-05 10:00:00');
$w->change('time',$day,77);
verify($w->month('time')->count()===1);
rejected(fn ()=>(new Workflow(202,'2026-01'))->change('time',$day,77));
$w->change('lock',[],78);
rejected(fn ()=>$w->change('time',$day,77));
rejected(fn ()=>$w->change('prepare',[],77));
$c=['staff_id'=>$id,'number'=>'TEST','mode'=>'month','rate'=>25000000,'until'=>null,'children'=>0,'expense'=>'6422',
    'allowance'=>0,'commission'=>100,'social_base'=>10000000,'job_base'=>10000000,'health_base'=>10000000];
$w->change('contract',$c,77);
$w->change('policy',['days'=>1,'personal'=>15500000,'dependent'=>6200000]+Payroll::RATES,77);
$w->change('input',['staff_id'=>$id,'advance'=>500000,'sales'=>10000000],77);
$w->change('prepare',[],77);
$v=json_decode($w->run()->value('snapshot'),true)['people'][$id]['amounts'];
verify($v['minutes']===475 && $v['late']===5 && $v['tax']===427500);
verify($v['net']===23122500 && $v['cost']===27450000);
rejected(fn ()=>$w->change('approve',[],77));
$w->change('reject',[],78);
$w->change('prepare',[],77);
DB::table('vn_periods')->where('month',1)->update(['closed_at'=>now()]);
rejected(fn ()=>$w->change('approve',[],78));
verify($w->run()->value('status')==='prepared');
DB::table('vn_periods')->where('month',1)->update(['closed_at'=>null]);
$w->change('approve',[],78);
rejected(fn ()=>$w->change('approve',[],78));
rejected(fn ()=>$w->change('payment',['account'=>'112','date'=>'2026-01-01','reference'=>'EARLY'],77));
$w->change('payment',['account'=>'112','date'=>'2026-02-02','reference'=>'TEST-TX'],77);
rejected(fn ()=>$w->change('confirm',[],77));
$w->change('confirm',[],78);
rejected(fn ()=>$w->change('confirm',[],78));
verify(DB::table('vn_entries')->whereNotNull('posted_at')->count()===2);
verify($w->run()->value('status')==='paid');
verify(DB::table('vn_entry_lines')->where('credit','3385')->count()===2);
verify(!DB::table('vn_entry_lines')->where('credit','3386')->exists());
verify(DB::table('vn_entries')->where('date','2026-02-02')->value('period_id')==$ledger->period($ledger->book(201,2026),2)->value('id'));
Illuminate\Support\Carbon::setTestNow();
echo "HR payroll OK\n";
