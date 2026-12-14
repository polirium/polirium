<?php

namespace Polirium\Modules\Hrm;

use Illuminate\Validation\ValidationException;

final class Payroll
{
    public const MODES = ['month'=>'Tháng','day'=>'Ngày','hour'=>'Giờ','piece'=>'Sản phẩm'];
    public const RATES = [
        'social'=>800, 'health'=>150, 'job'=>100, 'company_social'=>1750,
        'company_health'=>300, 'company_job'=>100, 'union'=>200,
    ];
    public const LABELS = [
        'social'=>'BHXH', 'health'=>'BHYT', 'job'=>'BHTN', 'company_social'=>'BHXH + TNLĐ doanh nghiệp',
        'company_health'=>'BHYT doanh nghiệp', 'company_job'=>'BHTN doanh nghiệp', 'union'=>'Kinh phí công đoàn',
    ];
    public const INPUTS = [
        'units'=>'Sản phẩm', 'sales'=>'Doanh số đối chiếu', 'kpi'=>'Thưởng KPI', 'bonus'=>'Thưởng khác',
        'extra'=>'Tiền tăng ca đã duyệt', 'exempt'=>'Phần miễn thuế trong tổng thu nhập',
        'advance'=>'Tạm ứng đã chi qua TK 334', 'deduct'=>'Thu hồi khoản phải thu TK 1388',
        'leave_pay'=>'Tiền nghỉ hưởng lương ngoài công đã tính',
    ];
    public const FIELDS = [
        'base'=>'Lương công', 'night_pay'=>'Phụ trội ca đêm', 'allowance'=>'Phụ cấp', 'commission'=>'Hoa hồng', 'gross'=>'Tổng thu nhập',
        'employee'=>'BH người lao động', 'taxable'=>'Thu nhập tính thuế', 'tax'=>'Thuế TNCN',
        'employer'=>'BH và công đoàn doanh nghiệp', 'cost'=>'Chi phí', 'net'=>'Còn trả',
    ];

    public static function check(bool $ok, string $message): void
    {
        if (! $ok) {
            throw ValidationException::withMessages(['hr' => $message]);
        }
    }

    public static function portion(int $amount, int $factor, int $divisor = 10000): int
    {
        $result = bcdiv(bcadd(bcmul($amount, $factor, 0), intdiv($divisor, 2), 0), $divisor, 0);
        self::check(strlen($result) <= 15, 'Số tiền vượt giới hạn tính lương.');

        return (int) $result;
    }

    public static function tax(int $income, int $months = 1): int
    {
        $out = $from = 0;
        foreach ([10=>5, 30=>10, 60=>20, 100=>30, 1000000000=>35] as $million => $rate) {
            $to = $million * 1000000 * $months;
            $out += self::portion(max(0, min($income, $to) - $from), $rate, 100);
            if ($income <= $to) {
                break;
            }
            $from = $to;
        }

        return $out;
    }

    public static function calculate(array $c, array $a, array $input, array $policy): array
    {
        $input += array_fill_keys(array_keys(self::INPUTS), 0);
        $days = $a['days'];
        $base = match ($c['mode']) {
            'month' => self::portion($c['rate'], min($policy['days'], $days + $a['paid']), $policy['days']),
            'day' => self::portion($c['rate'], $days, 1),
            'hour' => self::portion($c['rate'], $a['minutes'], 60),
            'piece' => self::portion($c['rate'], $input['units'], 1),
        };
        $commission = self::portion($input['sales'], $c['commission']);
        $hour = ($input['night_rate'] ?? 0) ?: ($c['mode']==='hour' ? $c['rate'] : 0);
        $night = $a['night'] ?? 0;
        self::check(!$night || $hour>0, 'Nhập đơn giá giờ thường để tính phụ trội ca đêm.');
        $night_pay = self::portion($hour, $night * ($policy['night_percent'] ?? 30), 6000);
        $coverage = $input['coverage'] ?? 'auto';
        self::check(($a['unpaid'] ?? 0)<14 || $coverage!=='auto', 'Nghỉ không lương từ 14 ngày. Cần rà soát căn cứ bảo hiểm.');
        self::check($coverage==='auto' || trim($input['reason'] ?? '')!=='', 'Ghi rõ lý do áp dụng bảo hiểm.');
        if ($coverage==='adjust') {
            foreach (['social_base','health_base','job_base'] as $field) {
                self::check(isset($input[$field]), 'Nhập đủ ba căn cứ bảo hiểm điều chỉnh.');
                $c[$field] = $input[$field];
            }
        }
        $gross = $night_pay + $base + $c['allowance'] + $commission + $input['kpi'] + $input['bonus'] + $input['extra'] + $input['leave_pay'];
        self::check($input['exempt'] <= $gross, 'Phần miễn thuế vượt tổng thu nhập.');
        self::check(! $a['overtime'] || $input['extra'] > 0, 'Cần nhập tiền tăng ca đã duyệt.');
        self::check($c['mode'] !== 'month' || ! $input['leave_pay'], 'Lương tháng đã tính công nghỉ hưởng lương.');
        self::check($c['mode'] === 'month' || ! $a['paid'] || $input['leave_pay'] > 0, 'Thiếu tiền nghỉ hưởng lương.');
        $parts = [];
        foreach (self::RATES as $key => $default) {
            $basis = match ($key) {
                'job','company_job' => $c['job_base'],
                'health','company_health' => $c['health_base'],
                default => $c['social_base'],
            };
            $parts[$key] = self::portion($basis, $policy[$key]);
        }
        $employee = $parts['social'] + $parts['health'] + $parts['job'];
        $employer = array_sum($parts) - $employee;
        $taxable = max(0, $gross - $input['exempt'] - $employee - $policy['personal'] - $c['children'] * $policy['dependent']);
        $tax = self::tax($taxable);
        $net = $gross - $employee - $tax - $input['advance'] - $input['deduct'];
        self::check($net >= 0, 'Thực nhận âm. Kiểm tra bảo hiểm, tạm ứng và công.');
        $cost = $gross + $employer;

        return compact('base','night_pay','commission','gross','employee','taxable','tax','net','employer','cost')
            + ['allowance'=>$c['allowance']] + $parts + $input + $a;
    }

    public static function lines(array $people, ?string $payment = null, string $regime = 'TT99'): array
    {
        $totals = [];
        $add = function ($dr, $cr, $amount) use (&$totals) {
            if ($amount) {
                $key = "$dr-$cr";
                $totals[$key] ??= ['debit'=>(string)$dr,'credit'=>(string)$cr,'amount'=>'0'];
                $totals[$key]['amount'] = bcadd($totals[$key]['amount'], $amount, 0);
            }
        };
        foreach ($people as $p) {
            $v = $p['amounts'];
            if ($payment !== null) {
                $add('334', $payment, $v['net']);
                continue;
            }
            $expense = $p['contract']['expense'];
            $add($expense, '334', $v['gross']);
            foreach (['social'=>'3383','health'=>'3384','job'=>($regime==='TT133'?'3385':'3386')] as $key=>$account) {
                $add('334', $account, $v[$key]);
                $add($expense, $account, $v['company_'.$key]);
            }
            $add($expense, '3382', $v['union']);
            $add('334', '3335', $v['tax']);
            $add('334', '1388', $v['deduct']);
        }
        self::check((bool)$totals, 'Không có số tiền để tạo chứng từ.');

        return array_values($totals);
    }
}
