<?php

namespace Polirium\Modules\VnAccounting\Services;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class InvoiceDraft
{
    private static function check(bool $ok, string $message): void
    {
        if (!$ok) {
            throw ValidationException::withMessages(['ledger'=>$message]);
        }
    }

    public static function payload(object $config, object $sale, iterable $items, int $rate, string $uuid): array
    {
        self::check(in_array($rate,[0,5,8,10],true) && preg_match('/^[0-9-]{10,20}$/D',$config->tax_id),'Kiểm tra MST hoặc thuế suất.');
        self::check(!$sale->company || ($sale->vat && $sale->address),'Thiếu MST hoặc địa chỉ doanh nghiệp.');
        $rows = [];
        $total = $tax = 0;
        foreach ($items as $item) {
            self::check($item->name && $item->amount>0 && $item->total>0 && !$item->discount_value
                && $item->value*$item->amount==$item->total && $item->total<=999999999999,'Chỉ hỗ trợ dòng hàng nguyên giá, chưa giảm giá.');
            $gross = (int)$item->total;
            $net = intdiv($gross*100+intdiv(100+$rate,2),100+$rate);
            $tax += $gross-$net;
            $total += $gross;
            $rows[] = ['lineNumber'=>count($rows)+1,'selection'=>1,'itemCode'=>$item->code,'itemName'=>$item->name,
                'quantity'=>(int)$item->amount,'unitPrice'=>round($net/$item->amount,6),'itemTotalAmountWithoutTax'=>$net,
                'taxPercentage'=>$rate,'taxAmount'=>$gross-$net,'itemTotalAmountWithTax'=>$gross];
        }
        self::check($rows && $total==$sale->value,'Thiếu dòng hoặc tổng không khớp phiếu bán.');
        return ['generalInvoiceInfo'=>['invoiceType'=>'1','templateCode'=>$config->template,'invoiceSeries'=>$config->series,
            'currencyCode'=>'VND','adjustmentType'=>'1','transactionUuid'=>$uuid,'paymentStatus'=>false,'cusGetInvoiceRight'=>true],
            'sellerInfo'=>['sellerTaxCode'=>$config->tax_id],
            'buyerInfo'=>['buyerLegalName'=>$sale->company ?? '', 'buyerName'=>$sale->name ?: 'Khách lẻ',
                'buyerTaxCode'=>$sale->vat ?? '','buyerAddressLine'=>$sale->address ?? ''],
            'payments'=>[['paymentMethodName'=>'TM/CK']],'itemInfo'=>$rows,
            'taxBreakdowns'=>[['taxPercentage'=>$rate,'taxableAmount'=>$total-$tax,'taxAmount'=>$tax]],
            'summarizeInfo'=>['sumOfTotalLineAmountWithoutTax'=>$total-$tax,'totalAmountWithoutTax'=>$total-$tax,
                'totalTaxAmount'=>$tax,'totalAmountWithTax'=>$total,'totalAmountWithTaxInWords'=>'','discountAmount'=>0]];
    }

    public function send(int $branch, int $payment, int $rate, int $actor): void
    {
        $origin = rtrim((string)config('modules.vnaccounting.invoice.sandbox_origin'),'/');
        self::check((bool)preg_match('~^https://[a-z0-9.-]+\.viettel\.vn(:[0-9]{2,5})?$~D',$origin)
            && parse_url($origin,PHP_URL_HOST)!=='api-vinvoice.viettel.vn','Cần địa chỉ thử nghiệm HTTPS do Viettel cấp.');
        $settings = DB::table('vn_invoice_settings')->where('branch_id',$branch)->first();
        self::check($settings && $settings->provider==='viettel' && $settings->environment==='sandbox' && $settings->credential,'Cần cấu hình thử nghiệm Viettel.');
        $sale = DB::table('product_payments as p')->leftJoin('customers as c',function ($q) {
            $q->on('p.customer_id','=','c.id')->on('c.branch_id','=','p.branch_id');
        })->where(['p.id'=>$payment,'p.branch_id'=>$branch,'p.status'=>'success'])->first(['p.value','c.name','c.company','c.vat','c.address']);
        self::check((bool)$sale,'Phiếu bán không hợp lệ.');
        $items = DB::table('product_payment_products as i')->leftJoin('products as p','p.id','=','i.product_id')
            ->where('i.product_payment_id',$payment)->orderBy('i.id')->get(['i.amount','i.total','i.value','i.discount_value','p.name','p.code']);
        $uuid = (string)Str::uuid();
        $payload = self::payload($settings,$sale,$items,$rate,$uuid);
        $client = static fn()=>Http::withoutRedirecting()->connectTimeout(5)->timeout(60)->acceptJson();
        try {
            $login = $client()->post($origin.'/auth/login',['username'=>$settings->account,'password'=>Crypt::decryptString($settings->credential)]);
            $token = $login->successful() ? $login->json('access_token') : null;
        } catch (\Throwable) {
            $token = null;
        }
        self::check(is_string($token) && preg_match('/^[\w.=-]+$/D',$token),'Không đăng nhập được Viettel. Kiểm tra cấu hình thử.');
        $record = DB::table('vn_invoice_attempts');
        self::check($record->insertOrIgnore(['branch_id'=>$branch,'payment_id'=>$payment,'actor'=>$actor,'uuid'=>$uuid,
            'status'=>'sending','digest'=>hash('sha256',json_encode($payload,JSON_THROW_ON_ERROR)),'created_at'=>now(),'updated_at'=>now()])===1,
            'Đã có yêu cầu gửi. Kiểm tra trên Viettel trước khi thao tác lại.');
        $status = 'unknown';
        try {
            $response = $client()->withHeaders(['Cookie'=>'access_token='.$token])->post(
                $origin.'/services/einvoiceapplication/api/InvoiceAPI/InvoiceWS/createOrUpdateInvoiceDraft/'.$settings->tax_id,$payload);
            $data = $response->json();
            if ($response->successful() && is_array($data) && array_key_exists('errorCode',$data)
                && in_array($data['errorCode'],[null,''],true) && isset($data['result'])) {
                $status = 'sent';
            }
        } catch (\Throwable) {
            // A timeout does not establish whether Viettel created the draft.
        }
        $record->where('uuid',$uuid)->update(['status'=>$status,'updated_at'=>now()]);
        self::check($status==='sent',"Chưa xác minh được bản nháp. Đối chiếu mã $uuid với Viettel, không gửi lại.");
    }
}
