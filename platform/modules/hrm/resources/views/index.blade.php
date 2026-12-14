<x-ui.layouts::app>
@php
    $money=fn($n)=>number_format((int)$n,0,',','.');
    $link=fn($key)=>route('hrm.'.$key,['ym'=>$ym]);
    $payroll=\Polirium\Modules\Hrm\Payroll::class;
    $statuses=\Polirium\Modules\Hrm\Workflow::STATUS;
    $locked=$state!=='open';
    $frozen=!in_array($state,['open','locked']);
    $eventsLabel=['transfer'=>'Điều chuyển','award'=>'Khen thưởng','discipline'=>'Kỷ luật','leave'=>'Nghỉ việc','note'=>'Ghi nhận'];
    $actions=['lock'=>'Duyệt và khóa công','unlock'=>'Mở lại bảng công','prepare'=>'Tính và trình duyệt','reject'=>'Trả lại bảng lương','approve'=>'Duyệt và ghi sổ','payment'=>'Lập xác nhận chi','cancel_payment'=>'Hủy đề nghị chi','confirm'=>'Xác nhận đã chi và ghi sổ'];
    $types=['work'=>'Đi làm','paid'=>'Nghỉ hưởng lương','unpaid'=>'Nghỉ không lương'];
    $selectStaff=fn()=>view('modules/hrm::selector',['active'=>$active]);
@endphp
<style>
.hr-area{font-variant-numeric:tabular-nums;min-width:0}
.hr-area .card{margin-bottom:16px}
.hr-area .card-header{gap:12px;flex-wrap:wrap}
.hr-area .table td,.hr-area .table th{white-space:nowrap;vertical-align:middle}
.hr-area .table-responsive{max-height:68vh}
.hr-area .table thead th{position:sticky;top:0;z-index:1;background:var(--tblr-bg-surface-secondary)}
.hr-area summary{cursor:pointer;color:var(--tblr-primary);font-weight:600}
.hr-area .hr-actions{display:flex;align-items:center;gap:10px;flex-wrap:wrap}
.hr-area .hr-actions>*{max-width:100%}
.hr-area .hr-value{font-size:1.45rem;font-weight:600;overflow-wrap:anywhere}
.hr-area .hr-metric{border-left:3px solid var(--tblr-primary);padding-left:14px}
.hr-area label{display:block}
.hr-area input,.hr-area select{margin-top:5px}
.hr-area .hr-step{display:flex;gap:12px;align-items:center;padding:14px 0;border-bottom:1px solid var(--tblr-border-color)}
.hr-area .hr-step:last-child{border:0}
</style>
<section class="hr-area">
    <div class="hr-actions mb-3">
        <form class="hr-actions" method="get">
            <select aria-label="Chuyên mục" class="form-select w-auto mt-0" onchange="location.href=this.value">
                @foreach($pages as $key=>$item)<option value="{{ $link($key) }}" @selected($page===$key)>{{ $item[0] }}</option>@endforeach
            </select>
            <input class="form-control w-auto mt-0" name="ym" aria-label="Kỳ lương" type="month" min="2026-01" max="2099-12" value="{{ $ym }}" required onchange="this.form.requestSubmit()">
        </form>
        <span class="text-secondary">Chi nhánh #{{ $branch }}</span>
        <span class="badge bg-blue-lt">{{ $statuses[$state] }}</span>
        @if(isset($pages['pay']) && $page!=='pay')<a class="btn btn-primary ms-auto" href="{{ $link('pay') }}">Bảng lương {!! tabler_icon('arrow-right') !!}</a>@endif
    </div>
    @if(session('hr_ok'))<div class="alert alert-success">{{ session('hr_ok') }}</div>@endif
    @foreach($errors->all() as $err)<div class="alert alert-danger">{{ $err }}</div>@endforeach
    @if($page==='home')
        <div class="card card-body"><div class="row g-3">
            @foreach(['Nhân viên trong kỳ'=>$active->count(),'Phòng ban'=>$active->pluck('department')->unique()->count(),'Vào làm'=>$staff->filter(fn($s)=>str_starts_with($s->joined,$ym))->count(),'Nghỉ việc'=>$staff->filter(fn($s)=>str_starts_with($s->left_on??'',$ym))->count()] as $label=>$count)
                <div class="col-6 col-lg-3"><div class="hr-metric"><div class="text-secondary">{{ $label }}</div><div class="hr-value">{{ $count }}</div></div></div>
            @endforeach
        </div></div>
        <div class="row g-3"><div class="col-lg-7"><div class="card card-body">
            <h3>Quy trình tháng {{ substr($ym,5) }}</h3>
            @foreach(['people'=>'Tạo hồ sơ và liên kết tài khoản bán hàng','contracts'=>'Chốt mức lương, căn cứ bảo hiểm và người phụ thuộc','shifts'=>'Tạo ca và phân lịch','time'=>'Đối chiếu công, phép và duyệt ngày làm','policy'=>'Kiểm tra chính sách và công chuẩn','inputs'=>'Nhập phụ cấp bổ sung, doanh số và tạm ứng','pay'=>'Tính lương, duyệt và ghi nhận chi','reports'=>'Đối chiếu chi phí theo phòng ban'] as $k=>$hint)
                @if(isset($pages[$k]))<a class="hr-step" href="{{ $link($k) }}"><span class="avatar bg-blue-lt">{!! tabler_icon($pages[$k][1]) !!}</span><span><b>{{ $pages[$k][0] }}</b><small class="d-block text-secondary">{{ $hint }}</small></span>{!! tabler_icon('chevron-right') !!}</a>@endif
            @endforeach
        </div></div><div class="col-lg-5"><div class="card card-body"><h3>Cơ cấu phòng ban</h3>
            @forelse($active->groupBy('department') as $name=>$team)
                <div class="d-flex justify-content-between mt-3"><span>{{ $name }}</span><b>{{ $team->count() }}</b></div>
                <div class="progress mt-2"><div class="progress-bar" style="width:{{ 100*$team->count()/$active->count() }}%"></div></div>
            @empty<p>Chưa có nhân viên trong kỳ.</p>@endforelse
        </div></div></div>
    @elseif(in_array($page,['people','history','shifts','time']))
        @include('modules/hrm::work')
    @elseif(in_array($page,['contracts','policy','inputs']))
        @include('modules/hrm::terms')
    @else
        @include('modules/hrm::pay')
    @endif
</section>
</x-ui.layouts::app>
