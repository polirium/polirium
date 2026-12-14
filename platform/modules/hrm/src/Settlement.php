<?php

namespace Polirium\Modules\Hrm;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

final class Settlement
{
    public static function banks(Workflow $w): array
    {
        return $w->month('bank')->mapWithKeys(fn ($r)=>[$r['staff_id']=>
            json_decode(Crypt::decryptString($r['encrypted']),true)+[
                'actor'=>$r['actor'],'approved'=>$r['approved'] ?? null,'version'=>hash('sha256',$r['encrypted']),
            ]])->all();
    }

    public static function batch(Workflow $w, array $snap): array
    {
        $banks = self::banks($w);
        $rows = [];
        foreach ($snap['people'] as $id=>$p) {
            $amount = $p['amounts']['net'];
            if (!$amount) {
                continue;
            }
            $b = $banks[$id] ?? [];
            $code = $p['staff']['code'];
            Payroll::check(!empty($b['approved']), "$code chưa duyệt tài khoản nhận lương.");
            $rows[] = [$code,$b['bank'],$b['number'],$b['holder'],(int)$amount,"LUONG $w->ym $code",
                "HR-$w->branch-$w->ym-$id-".substr($b['version'],0,12)];
        }
        Payroll::check((bool)$rows, 'Không có khoản cần chi.');

        return $rows;
    }

    public static function verify(array $rows, string $path): void
    {
        $expected = array_column($rows,null,6);
        $file = new \SplFileObject($path);
        $file->setCsvControl(',', '"', '');
        $header = $file->fgetcsv();
        $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', $header[0] ?? '');
        Payroll::check($header===['reference','account','amount','status'], 'Sai tiêu đề tệp kết quả.');
        while (!$file->eof()) {
            $line = $file->fgetcsv();
            if (!$line || $line===[null]) {
                continue;
            }
            $ref = $line[0];
            $row = $expected[$ref] ?? null;
            Payroll::check($row && $line===[$ref,$row[2],(string)$row[4],'SUCCESS'], 'Giao dịch trùng, chưa thành công hoặc lệch dữ liệu.');
            unset($expected[$ref]);
        }
        Payroll::check(!$expected, 'Chưa đủ giao dịch trong lô.');
    }

    public static function annual(Workflow $w): array
    {
        $year = substr($w->ym,0,4);
        $result = [];
        foreach (DB::table('hr_runs')->where(['branch_id'=>$w->branch,'status'=>'paid'])->where('ym','<=',$w->ym)->orderBy('ym')->cursor() as $past) {
            $snap = json_decode($past->snapshot,true);
            $month = substr($snap['payment']['date'] ?? '',0,7);
            if ($month<$year.'-01' || $month>$w->ym) {
                continue;
            }
            foreach ($snap['people'] as $id=>$p) {
                $result[$id] ??= ['months'=>0,'gross'=>0,'employee'=>0,'employer'=>0,'tax'=>0,'taxable'=>0,'annual_basis'=>0];
                $v = $p['amounts'];
                foreach (['gross','employee','employer','tax','taxable'] as $k) {
                    $result[$id][$k] += $v[$k];
                }
                $result[$id]['annual_basis'] += $v['gross']-$v['exempt']-$v['employee'];
                $deductions[$id][$month] = $snap['policy']['personal']+$snap['policy']['dependent']*$p['contract']['children'];
            }
        }
        foreach ($result as $id=>&$r) {
            $r['months'] = count($deductions[$id]);
            $r['annual_basis'] = max(0,$r['annual_basis']-array_sum($deductions[$id]));
            if ($r['months']===12) {
                $r['annual_tax'] = Payroll::tax($r['annual_basis'],12);
                $r['difference'] = $r['annual_tax']-$r['tax'];
            }
        }

        return $result;
    }

    public static function workbook(array $header, array $rows, string $name)
    {
        $excel = new Spreadsheet();
        $sheet = $excel->getActiveSheet();
        $sheet->fromArray($header);
        foreach (array_values($rows) as $i=>$row) {
            foreach (array_values($row) as $j=>$value) {
                $sheet->setCellValueExplicit([$j+1,$i+2],$value,is_int($value)?'n':'s');
            }
        }
        $sheet->freezePane('B2');
        $sheet->getDefaultColumnDimension()->setWidth(26);
        $sheet->getStyle('A1:'.$sheet->getHighestColumn().'1')->getFont()->setBold(true);

        return response()->streamDownload(fn ()=>(new Xlsx($excel))->save('php://output'),$name.'.xlsx',['Cache-Control'=>'private, no-store']);
    }
}
