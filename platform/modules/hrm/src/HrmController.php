<?php

namespace Polirium\Modules\Hrm;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\Rule;

final class HrmController
{
    private function scope(Request $request): Workflow
    {
        $request->validate(['ym'=>'sometimes|required|date_format:Y-m|after_or_equal:2026-01|before:2100-01']);
        $branch = (int) user_branch();
        $u = auth()->user();
        abort_unless($branch && ($u->super_admin || $u->branches()->wherePivot('branch_id',$branch)->exists()),403);
        if ($request->isMethod('post') || $request->has('branch')) {
            abort_unless((string)$request->input('branch') === (string)$branch,409);
        }

        return new Workflow($branch,$request->input('ym',now()->format('Y-m')));
    }

    public function index(Request $request, string $page)
    {
        $w = $this->scope($request);
        $pages = array_filter(require __DIR__.'/../config/pages.php',fn ($p)=>Gate::allows('hrm.'.$p[2]));
        abort_unless(isset($pages[$page]),403);
        page_title()->setTitle($pages[$page][0]);
        $branch = $w->branch;
        $ym = $w->ym;
        $run = $w->run()->first();
        $state = $run->status ?? 'open';
        $staff = $w->staff()->orderBy('code')->get(['id','name','code','department','position','joined','left_on'])->keyBy('id');
        $active = $w->active()->orderBy('code')->get(['id','code','name','department','position'])->keyBy('id');
        $data = compact('branch','ym','page','pages','state','staff','active');
        if (in_array($page,['people','home','history'])) {
            $data['history'] = $w->month('history');
            if ($page==='people') {
                $data['staff'] = $w->staff()->orderBy('code')->get()->keyBy('id');
            }
        }
        if (in_array($page,['shifts','time'])) {
            $data['shifts'] = $w->records('shift')->get()->map(fn ($s)=>json_decode($s->data,true));
            $data['punches'] = $w->month('punch');
            $data['days'] = $w->month($page==='time'?'time':'schedule')->sortByDesc('day');
        }
        if (in_array($page,['contracts','policy','pay','inputs','insurance','reports'])) {
            $snap = json_decode($run->snapshot ?? '{}',true);
            $data['run'] = $run;
            $data['people'] = isset($snap['policy']) ? $snap['people'] : [];
            $data['policy'] = $snap['policy'] ?? $w->effective('policy')->first();
            if ($page==='contracts') {
                $data['versions'] = $w->records('contract')->where('ym','<=',$ym)->orderByDesc('ym')->get();
            }
            $data['contracts'] = $w->effective('contract');
            $data['inputs'] = $w->month('input')->keyBy('staff_id');
            $data['payment'] = $snap['payment'] ?? [];
            $data['events'] = DB::table('hr_events')->where(['branch_id'=>$branch,'ym'=>$ym])
                ->whereIn('action',['lock','prepare','approve','payment','confirm','reject','unlock','cancel_payment'])->orderByDesc('id')->get();
            $data['entries'] = $run?->accrual_id && \Illuminate\Support\Facades\Route::has('vnaccounting.ledger') && \Illuminate\Support\Facades\Schema::hasTable('vn_entries') ? DB::table('vn_entries')->whereIn('id',[$run->accrual_id,$run->payment_id])->pluck('date','reference') : [];
            if ($page==='insurance') {
                $data['yearly'] = Settlement::annual($w);
            }
            $data['banks'] = $page==='pay' && Gate::allows('hrm.pay') ? Settlement::banks($w) : [];
        }

        return response()->view('modules/hrm::index',$data)->header('Cache-Control','private, no-store');
    }

    public function save(Request $request)
    {
        $w = $this->scope($request);
        $request->validate(['ym'=>'required','action'=>'required|string']);
        $action = $request->input('action');
        [$target,$permissions] = match ($action) {
            'staff','profile' => ['people',['view','manage']],
            'history' => ['history',['view','manage']],
            'time','device','import','arrive','depart' => ['time',['time']],
            'shift','schedule' => ['shifts',['time']],
            'contract' => ['contracts',['salary','prepare']],
            'policy' => ['policy',['salary','prepare']],
            'input' => ['inputs',['salary','prepare']],
            'lock','unlock' => ['time',['time','lock']],
            'prepare' => ['pay',['salary','prepare']],
            'approve','reject' => ['pay',['salary','approve']],
            'bank_approve' => ['pay',['salary','pay','approve']],
            'bank','payment','cancel_payment' => ['pay',['salary','pay']],
            'confirm' => ['pay',['salary','approve','pay']],
            default => abort(404),
        };
        foreach ($permissions as $key) {
            Gate::authorize('hrm.'.$key);
        }
        if (in_array($action,['prepare','payment','approve','confirm'])) {
            Payroll::check(\Illuminate\Support\Facades\Route::has('vnaccounting.ledger'), 'Cần bật module Kế toán Việt Nam để ghi sổ.');
        }
        if (in_array($action,['prepare','payment'])) {
            Gate::authorize('vnaccounting.ledger.create');
        }
        if (in_array($action,['approve','confirm'])) {
            Gate::authorize('vnaccounting.ledger.post');
        }
        $money = 'required|integer|min:0|max:999999999999';
        $staff = ['staff_id'=>'required|integer|min:1'];
        $time = ['day'=>'required|date_format:Y-m-d','type'=>'required|in:work,paid,unpaid',
            'shift'=>'nullable|string|max:40','start'=>'nullable|date_format:H:i','end'=>'nullable|date_format:H:i',
            'break'=>'required|integer|min:0|max:720','overtime'=>'required|integer|min:0|max:720'];
        $rules = match ($action) {
            'staff'=>['code'=>['required','regex:/^[A-Za-z0-9._-]{1,40}$/D'],'name'=>'required|string|max:120',
                'joined'=>'required|date_format:Y-m-d','email'=>'nullable|email|max:150','phone'=>'nullable|string|max:30',
                'department'=>'required|string|max:100','position'=>'required|string|max:100',
                'user_id'=>['nullable','integer',Rule::exists('user_branches','user_id')->where('branch_id',$w->branch)]],
            'profile'=>$staff+['name'=>'required|string|max:120','email'=>'nullable|email|max:150','phone'=>'nullable|string|max:30',
                'user_id'=>['nullable','integer',Rule::exists('user_branches','user_id')->where('branch_id',$w->branch)]],
            'history'=>$staff+['day'=>'required|date_format:Y-m-d','event'=>'required|in:transfer,award,discipline,leave,note',
                'department'=>'required_if:event,transfer|nullable|string|max:100','position'=>'required_if:event,transfer|nullable|string|max:100',
                'note'=>'required|string|max:255'],
            'contract'=>$staff+['number'=>'required|string|max:60','mode'=>['required',Rule::in(array_keys(Payroll::MODES))],
                'rate'=>'required|integer|min:1|max:999999999','allowance'=>$money,'commission'=>'required|integer|between:0,10000',
                'until'=>'nullable|date_format:Y-m-d','social_base'=>$money,'health_base'=>$money,'job_base'=>$money,
                'children'=>'required|integer|between:0,30','expense'=>['required','regex:/^[16][0-9]{2,15}$/D'],
                'dependents'=>'nullable|string|max:500','appendix'=>'nullable|string|max:500'],
            'shift'=>['shift'=>'required|string|max:40','start'=>'required|date_format:H:i','end'=>'required|date_format:H:i|different:start'],
            'schedule'=>$staff+['days'=>'required|array|max:31','days.*'=>'integer|between:1,31|distinct','shift'=>'required|string|max:40'],
            'arrive'=>$staff,
            'device'=>['device_csv'=>'required|file|max:2048'],
            'depart'=>$staff+['night_break'=>'nullable|integer|between:0,720']+['break'=>'required|integer|min:0|max:720','overtime'=>'required|integer|min:0|max:720'],
            'time'=>$staff+$time+['night_break'=>'nullable|integer|between:0,720'],
            'import'=>['sheet'=>'required|string|max:250000'],
            'policy'=>['night_percent'=>'sometimes|integer|between:30,500','personal'=>$money,'dependent'=>$money,'days'=>'required|integer|between:1,31']
                +array_fill_keys(array_keys(Payroll::RATES),'required|integer|between:0,10000'),
            'input'=>$staff+array_fill_keys(array_keys(Payroll::INPUTS),$money)+[
                'manual_sales'=>'sometimes|accepted','night_rate'=>'nullable|integer|between:0,999999999',
                'coverage'=>'sometimes|in:auto,keep,adjust','reason'=>'nullable|string|max:300',
            ]+array_fill_keys(['social_base','health_base','job_base'],'required_if:coverage,adjust|nullable|integer|between:0,999999999999'),
            'bank'=>$staff+['bank'=>'required|string|max:80','number'=>['required','string','regex:/^[0-9]{5,30}$/D'],'holder'=>'required|string|max:120'],
            'bank_approve'=>$staff+['version'=>'required|string|size:64','confirm'=>'accepted'],
            'payment'=>['result'=>'nullable|file|max:2048','account'=>'required|in:111,112','date'=>'required|date_format:Y-m-d','reference'=>'required|string|max:80'],
            default=>['confirm'=>'accepted'],
        };
        if ($action==='bank') {
            $validator = validator($request->all(),$rules);
            if ($validator->fails()) {
                return back()->withErrors($validator);
            }
            $v = $validator->validated();
        } else {
            $v = $request->validate($rules);
        }
        if ($action==='device') {
            $v = Attendance::csv($v['device_csv']->getRealPath());
        }
        if ($action==='history') {
            Payroll::check(substr($v['day'],0,7)===$w->ym,'Ngày biến động ngoài tháng.');
        }
        if ($action==='import') {
            $lines = preg_split('/\R/u',trim($v['sheet']));
            Payroll::check(count($lines)<=1000, 'Tối đa 1.000 dòng mỗi lần nhập.');
            $v = [];
            foreach ($lines as $i=>$line) {
                $cells = array_map('trim',explode("\t",$line));
                Payroll::check(count($cells)===8,'Dòng '.($i+1).' cần đủ 8 cột.');
                $row = array_combine(['code',...array_keys($time)],array_map(fn ($x)=>$x===''?null:$x,$cells));
                $slot = $row['code'].'|'.$row['day'];
                Payroll::check(!isset($v[$slot]) && validator($row,['code'=>'required|string']+$time)->passes(),'Dòng '.($i+1).' sai định dạng hoặc trùng ngày.');
                $v[$slot]=$row;
            }
        }
        try {
            $w->change($action,$v,(int)auth()->id());
        } catch (UniqueConstraintViolationException) {
            return back()->withErrors(['hr'=>'Dữ liệu bị trùng. Kiểm tra mã hoặc tài khoản đã liên kết.']);
        }

        return redirect()->route('hrm.'.$target,['ym'=>$w->ym])->with('hr_ok','Đã cập nhật kỳ '.$w->ym.'.');
    }

    public function export(Request $request)
    {
        $w = $this->scope($request);
        $request->validate(['branch'=>'required|integer','ym'=>'required','staff'=>'nullable|integer|min:1']);
        if ($request->input('report')==='annual') {
            $staff = $w->staff()->get()->keyBy('id');
            $rows = [];
            foreach (Settlement::annual($w) as $id=>$values) {
                $rows[] = [$staff[$id]->code,$staff[$id]->name,...array_values($values)];
            }

            return Settlement::workbook(['Mã','Họ tên','Tháng chi','Thu nhập','BH cá nhân','BH và KPCĐ DN','TNCN đã tính','Cơ sở tháng','Cơ sở lũy kế','Thuế ước tính','Chênh lệch'],$rows,'doi-chieu-'.$w->ym);
        }
        $run = $w->run()->whereIn('status',['approved','paying','paid'])->firstOrFail();
        $snapshot = json_decode($run->snapshot,true);
        if ($request->input('report')==='bank') {
            Gate::authorize('hrm.pay');
            abort_unless($run->status==='approved',409);

            return Settlement::workbook(['Mã','Ngân hàng','Số tài khoản','Chủ tài khoản','Số tiền','Nội dung','reference'],Settlement::batch($w,$snapshot),'chuyen-khoan-'.$w->ym);
        }
        $fields = Payroll::INPUTS + Payroll::FIELDS + Payroll::LABELS;
        if ($request->filled('staff')) {
            $p = $snapshot['people'][$request->integer('staff')] ?? abort(404);
            $pdf = new \Dompdf\Dompdf(new \Dompdf\Options(['isRemoteEnabled'=>false,'isJavascriptEnabled'=>false]));
            $pdf->setPaper('A4');
            $pdf->loadHtml(view('modules/hrm::slip',compact('p','fields','run'))->render(),'UTF-8');
            $pdf->render();

            return response($pdf->output(),200,['Content-Type'=>'application/pdf','Cache-Control'=>'private, no-store']);
        }
        $excel = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet = $excel->getActiveSheet();
        $sheet->fromArray(['Mã','Họ tên','Phòng ban','Kỳ',...array_values($fields)]);
        foreach ($snapshot['people'] as $p) {
            $row = $sheet->getHighestRow()+1;
            foreach (['A'=>'code','B'=>'name','C'=>'department'] as $col=>$key) {
                $sheet->setCellValueExplicit($col.$row,$p['staff'][$key],\PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            }
            $sheet->setCellValue('D'.$row,$w->ym);
            $sheet->fromArray(array_map(fn ($key)=>$p['amounts'][$key] ?? 0,array_keys($fields)),null,'E'.$row,true);
        }
        $sheet->freezePane('E2');
        $sheet->getStyle('A1:'.$sheet->getHighestColumn().'1')->getFont()->setBold(true);
        $sheet->getStyle('E2:'.$sheet->getHighestColumn().$sheet->getHighestRow())->getNumberFormat()->setFormatCode('#,##0');
        $sheet->getDefaultColumnDimension()->setWidth(24);

        return response()->streamDownload(fn ()=>(new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($excel))->save('php://output'),
            'luong-'.$w->ym.'.xlsx',['Cache-Control'=>'private, no-store']);
    }
}
