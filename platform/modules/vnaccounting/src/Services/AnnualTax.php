<?php

namespace Polirium\Modules\VnAccounting\Services;

use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Polirium\Modules\Hrm\Settlement;
use Polirium\Modules\Hrm\Workflow;

final class AnnualTax
{
    public static function rows(int $branch, int $year): array
    {
        $totals = Settlement::annual(new Workflow($branch,"$year-12"));
        $people = $payments = [];
        foreach (DB::table('hr_runs')->where(['branch_id'=>$branch,'status'=>'paid'])->where('ym','<=',"$year-12")->orderBy('ym')->cursor() as $run) {
            $snap = json_decode($run->snapshot,true);
            $date = $snap['payment']['date'] ?? '';
            if (substr($date,0,4)!==(string)$year) {
                continue;
            }
            foreach ($snap['people'] as $id=>$person) {
                $a = $person['amounts'];
                $s = $person['staff'];
                $people[$id] ??= ['code'=>$s['code'],'name'=>$s['name'],'exempt'=>0,'paid'=>0]+$totals[$id];
                $people[$id]['exempt'] += $a['exempt'];
                $people[$id]['paid']++;
                $payments[] = [$s['code'],$s['name'],$run->ym,$date,$a['gross'],$a['exempt'],$a['employee'],$a['tax'],$person['contract']['children']];
            }
        }
        foreach ($people as &$row) {
            $row['income'] = $row['gross']-$row['exempt'];
            $row['review'] = $row['months']!==12 || $row['paid']!==12;
            if ($row['review']) {
                unset($row['annual_tax'],$row['difference']);
            }
        }

        return compact('people','payments');
    }

    public static function workbook(int $branch, int $year): Spreadsheet
    {
        ['people'=>$people,'payments'=>$payments] = self::rows($branch,$year);
        $file = new Spreadsheet();
        $summary = [['Đối chiếu 05/QTT-TNCN',"$year · Chi nhánh $branch"],['Phạm vi','Lương thực chi tại chi nhánh, biểu lũy tiến'],
            ['Trạng thái','Bản làm việc, chưa ký và chưa nộp'],['Số người nhận',count($people)],
            ['Thu nhập chịu thuế',array_sum(array_column($people,'income'))],['Thuế đã tính trên lương',array_sum(array_column($people,'tax'))],
            ['Cần rà soát','MST, ủy quyền, giảm trừ, khoản ngoài lương, số đã nộp và mẫu HTKK áp dụng']];
        $detail = [['Mã','Họ tên','Tháng chi','Tổng thu nhập','Miễn thuế','Chịu thuế','BH cá nhân','Cơ sở ước tính','Thuế trên lương','Thuế năm dự tính','Chênh lệch','Cần kiểm tra']];
        foreach ($people as $p) {
            $detail[] = [$p['code'],$p['name'],$p['months'],$p['gross'],$p['exempt'],$p['income'],$p['employee'],$p['annual_basis'],$p['tax'],
                $p['annual_tax'] ?? '',$p['difference'] ?? '',$p['review']?'Lịch chi và giảm trừ':'Ủy quyền và giảm trừ'];
        }
        array_unshift($payments,['Mã','Họ tên','Tháng lương','Ngày chi','Tổng thu nhập','Miễn thuế','BH cá nhân','Thuế trên lương','Số người phụ thuộc']);
        foreach (['Tổng hợp'=>$summary,'Lũy tiến'=>$detail,'Chi trả'=>$payments] as $name=>$rows) {
            $sheet = $name==='Tổng hợp' ? $file->getActiveSheet() : $file->createSheet();
            $sheet->setTitle($name);
            foreach ($rows as $i=>$row) {
                foreach ($row as $j=>$cell) {
                    $sheet->setCellValueExplicit([$j+1,$i+1],$cell,is_int($cell)?'n':'s');
                }
            }
            $sheet->getDefaultColumnDimension()->setWidth(23);
            $sheet->getColumnDimension('B')->setWidth($name==='Tổng hợp'?90:30);
            $sheet->getStyle('A1:'.$sheet->getHighestColumn().'1')->getFont()->setBold(true);
            $sheet->freezePane('C2');
            if ($name!=='Tổng hợp' && count($rows)>1) {
                $sheet->setAutoFilter($sheet->calculateWorksheetDimension());
                $sheet->getStyle('E2:'.$sheet->getHighestColumn().count($rows))->getNumberFormat()->setFormatCode('#,##0');
            }
        }

        return $file;
    }

    public static function export(int $branch, int $year)
    {
        $file = self::workbook($branch,$year);

        return response()->streamDownload(fn ()=>(new Xlsx($file))->save('php://output'),"doi-chieu-TNCN-$year.xlsx",['Cache-Control'=>'private, no-store']);
    }
}
