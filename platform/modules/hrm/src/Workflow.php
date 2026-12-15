<?php

namespace Polirium\Modules\Hrm;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Polirium\Modules\VnAccounting\Services\VietnamLedger;

final class Workflow
{
    public const STATUS = ['open'=>'Đang chấm công','locked'=>'Đã duyệt công','prepared'=>'Chờ duyệt lương',
        'approved'=>'Đã ghi nhận lương','paying'=>'Chờ xác nhận chi','paid'=>'Đã ghi nhận chi'];

    public function __construct(public int $branch, public string $ym)
    {
    }

    public function staff()
    {
        return DB::table('hr_staff')->where('branch_id', $this->branch);
    }

    public function active()
    {
        return $this->staff()->where('joined', '<=', date('Y-m-t', strtotime($this->ym.'-01')))
            ->where(fn ($q) => $q->whereNull('left_on')->orWhere('left_on','>=',$this->ym.'-01'));
    }

    public function records(string $kind)
    {
        return DB::table('hr_records')->where(['branch_id'=>$this->branch,'kind'=>$kind]);
    }

    public function month(string $kind)
    {
        return $this->records($kind)->where('ym',$this->ym)->orderBy('slot')->get()
            ->map(fn ($r) => json_decode($r->data, true) + ['staff_id'=>$r->staff_id,'actor'=>$r->actor]);
    }

    public function effective(string $kind)
    {
        return $this->records($kind)->where('ym','<=',$this->ym)->orderBy('ym')->get()
            ->keyBy('staff_id')->map(fn ($r) => json_decode($r->data, true) + ['since'=>$r->ym]);
    }

    public function run()
    {
        return DB::table('hr_runs')->where(['branch_id'=>$this->branch,'ym'=>$this->ym]);
    }

    private function put(string $kind, string $slot, ?int $id, array $data, int $actor): void
    {
        DB::table('hr_records')->updateOrInsert(['branch_id'=>$this->branch,'kind'=>$kind,'slot'=>$slot],
            ['ym'=>$this->ym,'staff_id'=>$id,'actor'=>$actor,'updated_at'=>now(),'data'=>json_encode($data, JSON_THROW_ON_ERROR)]);
    }

    private function workday(object $person, array $v, int $actor): void
    {
        $day = $v['day'];
        Payroll::check(substr($day,0,7)===$this->ym && $day >= $person->joined && (!$person->left_on || $day <= $person->left_on),
            'Ngày công ngoài kỳ hoặc ngoài thời gian làm việc.');
        $v['minutes'] = $v['late'] = $v['early'] = 0;
        if ($v['type']==='work') {
            $shift = $this->records('shift')->where('slot',$v['shift'] ?? '')->first();
            Payroll::check((bool)$shift, 'Cần chọn ca cho ngày làm việc.');
            $s = json_decode($shift->data,true);
            $v = Attendance::measure($v,$s) + $v;
            foreach ([-1,1] as $offset) {
                $date = date('Y-m-d',strtotime("$day $offset day"));
                $row = $this->records('time')->where('slot',"$person->id-$date")->lockForUpdate()->first();
                if ($row && ($other=json_decode($row->data,true))['type']==='work') {
                    [$before,$after] = $offset<0 ? [$other,$v] : [$v,$other];
                    Payroll::check(empty($before['overnight']) || $before['end']<=$after['start'], 'Trùng giờ với ca liền kề.');
                }
            }
        } else {
            Payroll::check(!$v['overtime'], 'Không cộng giờ tăng ca vào ngày nghỉ.');
            $v['shift'] = $v['start'] = $v['end'] = null;
        }
        $this->records('punch')->where('slot',"$person->id-$day")->delete();
        $this->put('time',"$person->id-$day",$person->id,$v,$actor);
    }

    public function sales(int $user): int
    {
        $start = $this->ym.'-01';
        return (int) DB::table('product_payments')->where(['branch_id'=>$this->branch,'user_id'=>$user,'status'=>'success'])
            ->where('created_at','>=',$start)->where('created_at','<',date('Y-m-d',strtotime($start.' +1 month')))->sum('value');
    }

    private function freeze(): array
    {
        $attendance = $this->month('time')->groupBy('staff_id');
        $people = [];
        foreach ($this->active()->orderBy('code')->get() as $staff) {
            $days = $attendance->get($staff->id);
            Payroll::check($days !== null, "Chưa có công hoặc nghỉ phép cho $staff->code.");
            $people[$staff->id] = ['staff'=>(array)$staff, 'attendance'=>[
                'days'=>$days->where('type','work')->count(), 'paid'=>$days->where('type','paid')->count(),
                'night'=>$days->sum('night'), 'unpaid'=>$days->where('type','unpaid')->count(), 'minutes'=>$days->sum('minutes'),
                'overtime'=>$days->sum('overtime'), 'late'=>$days->sum('late'),'early'=>$days->sum('early'),
            ]];
        }
        Payroll::check((bool)$people, 'Chưa có nhân viên trong kỳ.');

        return ['people'=>$people];
    }

    private function prepare(array $snap): array
    {
        $contracts = $this->effective('contract');
        $inputs = $this->month('input')->keyBy('staff_id');
        $workDates = $this->month('time')->groupBy('staff_id');
        $policy = $this->effective('policy')->first();
        Payroll::check((bool)$policy, 'Cần lưu chính sách lương trước khi tính.');
        foreach ($snap['people'] as $id => &$p) {
            $code = $p['staff']['code'];
            $c = $contracts->get($id);
            Payroll::check($c && (!$c['until'] || $c['until'] >= $this->ym.'-01'), "$code thiếu hợp đồng còn hiệu lực.");
            $a = $p['attendance'];
            $dates = $workDates->get($id,collect());
            Payroll::check(!$c['until'] || $dates->max('day') <= $c['until'], "$code có công sau ngày hết hạn hợp đồng.");
            if ($c['mode'] === 'month') {
                Payroll::check($a['days']+$a['paid'] <= $policy['days'], "$code vượt ngày công chuẩn. Kiểm tra công và tăng ca.");
            }
            $input = $inputs->get($id, []);
            if ($c['commission'] && $p['staff']['user_id'] && empty($input['manual_sales'])) {
                $input['sales'] = $this->sales($p['staff']['user_id']);
            }
            $p['contract'] = $c;
            try {
                $p['amounts'] = Payroll::calculate($c,$a,$input,$policy);
            } catch (ValidationException $e) {
                Payroll::check(false, $code.' · '.collect($e->errors())->flatten()->first());
            }
        }
        $snap['policy'] = $policy;

        return $snap;
    }

    private function journal(array $snap, int $maker, int $signer, ?array $payment = null): int
    {
        Payroll::check(class_exists(VietnamLedger::class), 'Cần bật module Kế toán Việt Nam.');
        $ledger = app(VietnamLedger::class);
        $postingMonth = $payment ? substr($payment['date'],0,7) : $this->ym;
        $book = $ledger->book($this->branch,(int)substr($postingMonth,0,4));
        Payroll::check($book && $book->regime!=='TT152','Cần mở sổ doanh nghiệp cùng chi nhánh và năm.');
        $month = (int)substr($postingMonth,5);
        if ($payment !== null) {
            $accrual = $this->run()->value('accrual_id');
            DB::table('vn_entries')->where('id',$accrual)->lockForUpdate()->firstOrFail();
            Payroll::check(!DB::table('vn_entries')->where('reversal_of',$accrual)->whereNull('discarded_at')->exists(), 'Bút toán lương đã có chứng từ đảo.');
        }
        $period = $ledger->period($book,$month)->lockForUpdate()->firstOrFail();
        Payroll::check(!$ledger->entries($period->id)->where('source_key','closing:'.$period->id)->exists(), 'Tháng đã có kết chuyển.');
        $lines = Payroll::lines($snap['people'],$payment['account'] ?? null,$book->regime);
        $ref = ($payment?'CTL-':'BL-').$this->ym.'-'.bin2hex(random_bytes(3));
        $ledger->change($book,$month,$maker,'draft',[
            'kind'=>'other','date'=>$payment['date'] ?? date('Y-m-t',strtotime($this->ym.'-01')),
            'reference'=>$ref,'description'=>($payment?'Thanh toán lương ':'Chi phí lương và các khoản trích ').$this->ym.($payment?' · '.$payment['reference']:''),
            'lines'=>$lines,'amount'=>array_reduce($lines,fn ($a,$l)=>bcadd($a,$l['amount'],0),'0'),
        ]);
        $id = $ledger->entries($period->id)->where('reference',$ref)->value('id');
        $ledger->change($book,$month,$signer,'post',['entry'=>$id]);

        return $id;
    }

    public function change(string $action, array $v, int $actor): void
    {
        DB::transaction(function () use ($action,$v,$actor) {
            DB::table('hr_runs')->insertOrIgnore(['branch_id'=>$this->branch,'ym'=>$this->ym,'status'=>'open','updated_at'=>now()]);
            $run = $this->run()->lockForUpdate()->firstOrFail();
            if (in_array($action,['time','arrive','depart','schedule','import','device','lock','prepare','input','payment'])
                && class_exists(VietnamLedger::class) && \Illuminate\Support\Facades\Schema::hasTable('vn_books')) {
                $ym = $action==='payment' ? substr($v['date'],0,7) : $this->ym;
                $ledger = app(VietnamLedger::class);
                $book = $ledger->book($this->branch,(int)substr($ym,0,4));
                if ($book && $book->regime!=='TT152') {
                    $period = $ledger->period($book,(int)substr($ym,5))->lockForUpdate()->firstOrFail();
                    Payroll::check(!$period->closed_at && !$ledger->entries($period->id)->where('source_key','closing:'.$period->id)->exists(),
                        'Kỳ kế toán đã khóa hoặc đang kết chuyển.');
                }
            }
            $state = $run->status;
            $snap = json_decode($run->snapshot ?? '{}',true);
            $next = [];
            $id = $v['staff_id'] ?? null;
            $staff = $id ? $this->staff()->where('id',$id)->lockForUpdate()->firstOrFail() : null;
            unset($v['staff_id']);
            $allowed = match ($action) {
                'staff','profile','history','shift','time','arrive','depart','device','import','schedule','lock' => ['open'],
                'contract','input','policy' => ['open','locked'],
                'unlock','prepare' => ['locked'],
                'reject','approve' => ['prepared'],
                'bank','bank_approve','payment' => ['approved'],
                'cancel_payment','confirm' => ['paying'],
                default => [],
            };
            Payroll::check(in_array($state,$allowed,true), 'Trạng thái kỳ đã thay đổi hoặc kỳ đã khóa.');
            switch ($action) {
                case 'staff':
                    $v['code'] = mb_strtoupper($v['code']);
                    Payroll::check(!$this->staff()->where('code',$v['code'])->exists(), 'Mã nhân viên đã tồn tại.');
                    $id = $this->staff()->insertGetId(['branch_id'=>$this->branch]+$v);
                    break;
                case 'profile':
                    $this->staff()->where('id',$id)->update($v);
                    break;
                case 'history':
                    if ($v['event']==='transfer') {
                        $this->staff()->where('id',$id)->update(['department'=>$v['department'],'position'=>$v['position']]);
                        $v['previous'] = $staff->department.' / '.$staff->position;
                    }
                    if ($v['event']==='leave') {
                        Payroll::check($v['day'] >= $staff->joined && !$staff->left_on && !$this->records('time')->where('staff_id',$id)->where('slot','>',"$id-".$v['day'])->exists(), 'Kiểm tra ngày nghỉ việc.');
                        $this->staff()->where('id',$id)->update(['left_on'=>$v['day']]);
                    }
                    $this->put('history',bin2hex(random_bytes(12)),$id,$v,$actor);
                    break;
                case 'contract':
                    Payroll::check(!$v['until'] || $v['until'] >= $this->ym.'-01', 'Ngày hết hạn không hợp lệ.');
                    $this->put('contract',"$id-$this->ym",$id,$v,$actor);
                    break;
                case 'policy':
                    $this->put('policy',$this->ym,null,$v,$actor);
                    break;
                case 'shift':
                    Payroll::check(!$this->records('shift')->where('slot',$v['shift'])->exists(), 'Tên ca đã tồn tại.');
                    $this->put('shift',$v['shift'],null,$v,$actor);
                    break;
                case 'schedule':
                    Payroll::check($this->records('shift')->where('slot',$v['shift'])->exists(), 'Ca không tồn tại.');
                    foreach ($v['days'] as $day) {
                        Payroll::check(checkdate((int)substr($this->ym,5),(int)$day,(int)substr($this->ym,0,4)), 'Ngày ngoài tháng.');
                        $date = sprintf('%s-%02d',$this->ym,$day);
                        $this->put('schedule',"$id-$date",$id,['day'=>$date,'shift'=>$v['shift']],$actor);
                    }
                    break;
                case 'arrive':
                    $day = now()->toDateString();
                    Payroll::check(substr($day,0,7)===$this->ym && $day >= $staff->joined && (!$staff->left_on || $day <= $staff->left_on), 'Chọn đúng tháng hiện tại và nhân viên đang làm việc.');
                    $slot = "$id-$day";
                    Payroll::check(!$this->records('punch')->where('staff_id',$id)->exists() && !$this->records('time')->where('slot',$slot)->exists(), 'Ngày này đã ghi nhận công hoặc giờ vào.');
                    $shift = $this->records('schedule')->where('slot',$slot)->first();
                    Payroll::check((bool)$shift, 'Cần phân ca hôm nay trước khi ghi giờ vào.');
                    $this->put('punch',$slot,$id,['day'=>$day,'start'=>now()->format('H:i'),'shift'=>json_decode($shift->data,true)['shift']],$actor);
                    break;
                case 'depart':
                    $day = $this->records('punch')->where('staff_id',$id)->where('ym',$this->ym)->value('slot');
                    $day = substr($day ?? '',-10);
                    Payroll::check(substr($day,0,7)===$this->ym,'Chọn đúng tháng hiện tại.');
                    $punch = $this->records('punch')->where('slot',"$id-$day")->lockForUpdate()->first();
                    Payroll::check((bool)$punch, 'Chưa có giờ vào hôm nay.');
                    $in = json_decode($punch->data,true);
                    $elapsed = now()->timestamp-strtotime($day.' '.$in['start']);
                    Payroll::check($elapsed>0 && $elapsed<86400, 'Ca phải ngắn hơn 24 giờ, vui lòng ghi bù.');
                    $this->workday($staff,$in+$v+['type'=>'work','end'=>now()->format('H:i')],$actor);
                    break;
                case 'time':
                    $this->workday($staff,$v,$actor);
                    break;
                case 'device':
                case 'import':
                    foreach ($v as $line) {
                        $person = $this->staff()->where('code',$line['code'])->first();
                        Payroll::check((bool)$person, 'Không tìm thấy mã nhân viên trong chi nhánh.');
                        if ($action==='device') {
                            Payroll::check(!$this->records('time')->where('slot',$person->id.'-'.$line['day'])->exists()
                                && !$this->records('punch')->where('slot',$person->id.'-'.$line['day'])->exists(), 'Ngày đã có công hoặc giờ vào.');
                        }
                        unset($line['code']);
                        $this->workday($person,$line,$actor);
                    }
                    break;
                case 'input':
                    $this->put('input',"$id-$this->ym",$id,$v,$actor);
                    break;
                case 'lock':
                    Payroll::check(!$this->records('punch')->where('ym',$this->ym)->exists(), 'Có ca chưa ghi giờ ra.');
                    $actual = $this->month('time')->mapWithKeys(fn ($r)=>[$r['staff_id'].'-'.$r['day']=>true]);
                    foreach ($this->month('schedule') as $plan) {
                        Payroll::check(isset($actual[$plan['staff_id'].'-'.$plan['day']]), 'Còn ngày đã phân ca chưa ghi công hoặc phép.');
                    }
                    $next = ['status'=>'locked','locked_by'=>$actor];
                    $snap = $this->freeze();
                    break;
                case 'unlock':
                    $next = ['status'=>'open','locked_by'=>null];
                    $snap = [];
                    break;
                case 'prepare':
                    $snap = $this->prepare($snap);
                    $next = ['status'=>'prepared','prepared_by'=>$actor];
                    break;
                case 'reject':
                    foreach ($snap['people'] as &$person) {
                        unset($person['amounts'],$person['contract']);
                    }
                    unset($snap['policy']);
                    $next = ['status'=>'locked','prepared_by'=>null];
                    break;
                case 'approve':
                    foreach ($snap['people'] as $person) {
                        $uid = $person['staff']['user_id'];
                        if ($uid && $person['contract']['commission'] && empty($person['amounts']['manual_sales'])) {
                            Payroll::check($this->sales($uid)==$person['amounts']['sales'],'Doanh số đã thay đổi. Trả bảng lương để tính lại.');
                        }
                    }
                    Payroll::check($run->prepared_by!=$actor, 'Cần người khác duyệt lương.');
                    Payroll::check(!collect($snap['people'])->contains(fn ($p)=>!empty($p['attendance']['night']) && !isset($p['amounts']['night_pay'])), 'Cần tính lại lương ca đêm.');
                    $next = ['status'=>'approved','approved_by'=>$actor,'accrual_id'=>$this->journal($snap,$run->prepared_by,$actor)];
                    break;
                case 'bank':
                    Payroll::check(isset($snap['people'][$id]), 'Nhân viên ngoài bảng lương.');
                    $this->put('bank',"$id-$this->ym",$id,[
                        'encrypted'=>\Illuminate\Support\Facades\Crypt::encryptString(json_encode($v,JSON_THROW_ON_ERROR)),
                    ],$actor);
                    break;
                case 'bank_approve':
                    $row = $this->records('bank')->where('slot',"$id-$this->ym")->lockForUpdate()->firstOrFail();
                    $data = json_decode($row->data,true);
                    Payroll::check($row->actor!=$actor, 'Cần người khác duyệt tài khoản.');
                    Payroll::check(!isset($data['approved']) && hash_equals(hash('sha256',$data['encrypted']),$v['version']), 'Dữ liệu đã thay đổi. Tải lại trang.');
                    $this->records('bank')->where('slot',$row->slot)->update(['data'=>json_encode($data+['approved'=>$actor]),'updated_at'=>now()]);
                    break;
                case 'payment':
                    if (!empty($v['result']) || ($v['account']==='112' && $this->month('bank')->isNotEmpty())) {
                        Payroll::check($v['account']==='112' && !empty($v['result']), 'Cần tệp kết quả cho lô chuyển khoản.');
                        Settlement::verify(Settlement::batch($this,$snap),$v['result']->getRealPath());
                        $v['result_hash'] = hash_file('sha256',$v['result']->getRealPath());
                    }
                    unset($v['result']);
                    Payroll::check($v['date'] >= date('Y-m-t',strtotime($this->ym.'-01')) && $v['date'] <= now()->toDateString(),
                        'Ngày chi phải từ ngày ghi nhận lương đến hôm nay. Khoản chi sớm hơn cần theo dõi tạm ứng.');
                    Payroll::lines($snap['people'],$v['account']);
                    $snap['payment'] = $v;
                    $next = ['status'=>'paying','payment_by'=>$actor];
                    break;
                case 'cancel_payment':
                    unset($snap['payment']);
                    $next = ['status'=>'approved','payment_by'=>null];
                    break;
                case 'confirm':
                    Payroll::check($run->payment_by!=$actor, 'Cần người khác xác nhận khoản chi.');
                    $next = ['status'=>'paid','payment_id'=>$this->journal($snap,$run->payment_by,$actor,$snap['payment'])];
                    break;
            }
            if ($next) {
                $this->run()->update($next+['updated_at'=>now(),'snapshot'=>json_encode($snap,JSON_THROW_ON_ERROR)]);
            }
            DB::table('hr_events')->insert(['branch_id'=>$this->branch,'ym'=>$this->ym,'action'=>$action,
                'actor'=>$actor,'detail'=>$id ? (string)$id : null,'created_at'=>now()]);
        });
    }
}
