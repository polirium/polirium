<?php

namespace Polirium\Modules\Hrm;

final class Attendance
{
    public static function measure(array $v, array $shift): array
    {
        $minute = static fn ($t) => (int)substr($t,0,2)*60 + (int)substr($t,3,2);
        Payroll::check(!empty($v['start']) && !empty($v['end']) && $v['start']!==$v['end'], 'Kiểm tra giờ vào và ra.');
        $overnight = $v['end'] < $v['start'];
        $planned = $shift['end'] < $shift['start'];
        Payroll::check(!$overnight || $planned, 'Giờ ra hôm sau cần ca qua đêm.');
        $start = $minute($v['start']);
        $end = $minute($v['end']) + ($overnight ? 1440 : 0);
        $span = $end - $start;
        $minutes = $span - $v['break'];
        Payroll::check($minutes>0 && $span+$v['overtime']<=1440, 'Kiểm tra giờ nghỉ và tăng ca.');
        $night = max(0,min(360,$end)-$start) + max(0,min(1800,$end)-max(1320,$start));
        Payroll::check(!$v['break'] || !$night || $night===$span || isset($v['night_break']),
            'Ca có cả giờ ngày và giờ đêm. Nhập số phút nghỉ ban đêm, kể cả khi bằng 0.');
        $rest = $v['night_break'] ?? ($night===$span ? $v['break'] : 0);
        Payroll::check($rest>=0 && $rest<=$v['break'] && $rest<=$night && $night-$rest<=$minutes, 'Kiểm tra phần nghỉ trong khung giờ đêm.');
        $night -= $rest;
        $late = max(0,$start-$minute($shift['start']));
        $early = max(0,$minute($shift['end'])+($planned?1440:0)-$end);

        return compact('minutes','late','early','night','overnight');
    }

    public static function csv(string $path): array
    {
        $file = new \SplFileObject($path);
        $file->setCsvControl(',', '"', '');
        $header = $file->fgetcsv();
        $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', $header[0] ?? '');
        Payroll::check($header===['code','timestamp','event','shift','break','night_break','overtime'], 'Sai tiêu đề tệp chấm công.');
        $pending = $rows = [];
        for ($i=2; !$file->eof(); $i++) {
            $cells = $file->fgetcsv();
            if (!$cells || $cells===[null]) {
                continue;
            }
            $error = "Kiểm tra dòng $i của tệp chấm công.";
            Payroll::check($i<=2001 && count($cells)===7, $error);
            [$code,$stamp,$event,$shift,$rest,$night,$ot] = array_map('trim',$cells);
            $dt = \DateTimeImmutable::createFromFormat('!Y-m-d H:i',$stamp);
            Payroll::check($code!=='' && $dt && $dt->format('Y-m-d H:i')===$stamp, $error);
            if ($event==='IN') {
                Payroll::check(!isset($pending[$code]) && $shift!=='', $error);
                $pending[$code] = [$dt,$shift];
                continue;
            }
            Payroll::check($event==='OUT' && isset($pending[$code]), $error);
            [$in,$name] = $pending[$code];
            unset($pending[$code]);
            $day = $in->format('Y-m-d');
            $key = "$code|$day";
            Payroll::check(!isset($rows[$key]) && $dt>$in && $dt->getTimestamp()-$in->getTimestamp()<86400 && (!$shift || $shift===$name), $error);
            foreach ([$rest,$night,$ot] as $value) {
                Payroll::check(ctype_digit($value) && $value<=720, $error);
            }
            $rows[$key] = compact('code','day')+['type'=>'work','shift'=>$name,'start'=>$in->format('H:i'),
                'end'=>$dt->format('H:i'),'break'=>(int)$rest,'night_break'=>(int)$night,'overtime'=>(int)$ot];
        }
        Payroll::check(!$pending && $rows, 'Không có công hoặc thiếu giờ ra.');

        return $rows;
    }
}
