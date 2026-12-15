@php
    $sum=fn($key)=>array_sum(array_map(fn($p)=>($p['amounts'][$key]??0),$people));
    $canExport=in_array($state,['approved','paying','paid'])&&auth()->user()->can('hrm.export');
    $export=fn($id=null)=>route('hrm.export',['ym'=>$ym,'branch'=>$branch,'staff'=>$id]);
@endphp
@if($page==='pay')
<div class="card card-body">
    <div class="hr-actions mb-2">
        <h3 class="m-0">{{ $statuses[$state] }} · {{ $ym }}</h3>
        @foreach($entries as $ref=>$entryDate)
            @can('vnaccounting.ledger.view')<a class="badge bg-blue-lt" href="{{ route('vnaccounting.ledger',['ym'=>substr($entryDate,0,7),'tab'=>'journal','q'=>$ref]) }}">{{ $ref }}</a>@endcan
        @endforeach
    </div>
    @if($state==='open')
        <p>Kiểm tra hồ sơ, hợp đồng, ca và ngày nghỉ. Duyệt công trước khi trình bảng lương.</p>
        @if(isset($pages['time']))<a href="{{ $link('time') }}">Xem bảng công</a>@endif
    @elseif($state==='locked')
        <p>Đối chiếu tiền tăng ca, khoản miễn thuế, doanh số và căn cứ bảo hiểm. Chỉ dùng cho trường hợp tính thuế lũy tiến theo tháng.</p>
        @can('hrm.prepare')@include('modules/hrm::action',['action'=>'prepare'])@endcan
    @elseif($state==='prepared')
        <p>Duyệt sẽ ghi chứng từ tổng hợp vào sổ doanh nghiệp {{ $ym }}. Người duyệt phải khác người lập. Kiểm tra tài khoản, khoản ứng và thuế trước khi ghi.</p>
        @can('hrm.approve')
            @include('modules/hrm::action',['action'=>'approve'])
            @include('modules/hrm::action',['action'=>'reject'])
        @endcan
    @elseif($state==='approved')
        @can('hrm.pay')
        <p>Ghi nhận khi đã trả đủ lương từ cuối tháng trở đi. Chứng từ ghi vào kỳ của ngày chi. Không gửi lệnh chuyển tiền đến ngân hàng.</p>
        @include('modules/hrm::bank')
        <form class="hr-actions" enctype="multipart/form-data" method="post" action="{{ route('hrm.save') }}">
            @include('modules/hrm::context')
            <label>Nguồn chi<select class="form-select" name="account"><option value="112">112 · Ngân hàng</option><option value="111">111 · Tiền mặt</option></select></label>
            <label>Ngày chi<input type="date" class="form-control" name="date" required></label>
            <label>Mã giao dịch<input class="form-control" name="reference" required></label>
            <label>Kết quả lô chuyển khoản CSV<input type="file" name="result" class="form-control" accept=".csv"></label>
            <button class="btn btn-primary" name="action" value="payment">Trình xác nhận chi</button>
        </form>
        @endcan
    @else
        @if(!empty($payment['result_hash']))<p>Đã đối chiếu đủ giao dịch theo tệp CSV.</p>@endif
        <p>Giao dịch {{ $payment['reference'] }} · {{ $payment['date'] }} · TK {{ $payment['account'] }} · {{ $money($sum('net')) }} ₫</p>
        @if($state==='paying')
            @can('hrm.pay')
                @can('hrm.approve')@include('modules/hrm::action',['action'=>'confirm'])@endcan
                @include('modules/hrm::action',['action'=>'cancel_payment'])
            @endcan
        @endif
    @endif
    <details><summary>Lịch sử xử lý</summary>
        @foreach($events as $event)<div class="py-1">{{ $event->created_at }} · {{ $actions[$event->action] }} · #{{ $event->actor }}</div>@endforeach
    </details>
</div>
@endif
@if($people)
<div class="card card-body"><div class="row g-3">
    @foreach(['gross'=>'Tổng thu nhập','employee'=>'BH người lao động','tax'=>'Thuế TNCN','net'=>'Thực nhận sau ứng','cost'=>'Chi phí doanh nghiệp'] as $k=>$label)
        <div class="col-sm"><div class="hr-metric"><small>{{ $label }}</small><div class="hr-value">{{ $money($sum($k)) }}</div></div></div>
    @endforeach
</div></div>
@if($page==='reports')
<div class="card"><div class="card-header"><h3 class="card-title">Chi phí và doanh số theo phòng ban</h3></div><div class="table-responsive">
<table class="table"><thead><tr><th>Phòng</th><th>Nhân sự</th><th>Ngày làm</th><th>Chi phí</th><th>Doanh số tính thưởng</th><th>Doanh số / người</th></tr></thead>
<tbody>
@foreach(collect($people)->groupBy('staff.department') as $dept=>$team)
<tr><td>{{ $dept }}</td><td>{{ $team->count() }}</td><td>{{ $team->sum('amounts.days') }}</td><td>{{ $money($team->sum('amounts.cost')) }}</td><td>{{ $money($team->sum('amounts.sales')) }}</td><td>{{ $money($team->avg('amounts.sales')) }}</td></tr>
@endforeach
</tbody></table></div></div>
@endif
@php
    $cols=$page==='insurance'?$payroll::LABELS+['taxable'=>'Tính thuế','tax'=>'Thuế TNCN']:
        ['days'=>'Công','paid'=>'Nghỉ có lương','night'=>'Phút đêm','minutes'=>'Phút làm','overtime'=>'Tăng ca (phút)']+$payroll::FIELDS+$payroll::INPUTS;
@endphp
<div class="card">
    <div class="card-header"><h3 class="card-title">Chi tiết {{ count($people) }} nhân viên · VND</h3>
        @if($canExport)<a class="btn ms-auto" href="{{ $export() }}">Tải Excel</a>@endif
    </div>
    <div class="table-responsive">
        <table class="table table-striped"><thead><tr><th>Nhân viên</th><th>TK</th>@foreach($cols as $title)<th class="text-end">{{ $title }}</th>@endforeach</tr></thead>
        <tbody>@foreach($people as $id=>$p)
            <tr><td>{{ $p['staff']['name'] }} @if($canExport)<a href="{{ $export($id) }}" target="_blank" rel="noopener">Phiếu PDF</a>@endif</td>
            <td>{{ $p['contract']['expense'] }}</td>
            @foreach($cols as $key=>$title)<td class="text-end">{{ $money(($p['amounts'][$key]??0)) }}</td>@endforeach</tr>
        @endforeach</tbody>
        <tfoot><tr><th colspan="2">Tổng</th>@foreach($cols as $key=>$title)<th class="text-end">{{ $money($sum($key)) }}</th>@endforeach</tr></tfoot></table>
    </div>
</div>
@else
    <p class="text-secondary">Chưa có bảng lương đã tính cho kỳ {{ $ym }}.</p>
@endif
@if($page==='insurance')
<div class="card"><div class="card-header">Lũy kế theo tháng thực chi đến {{ $ym }} · Ước tính nội bộ
@can('hrm.export')<a class="btn ms-auto" href="{{ route('hrm.export',['branch'=>$branch,'ym'=>$ym,'report'=>'annual']) }}">Excel đối chiếu</a>@endcan</div>
<div class="table-responsive"><table class="table"><thead><tr><th>Nhân viên</th><th>Số tháng</th><th>Thu nhập</th><th>BH cá nhân</th><th>BH và công đoàn DN</th><th>Thuế đã tính</th><th>Tổng cơ sở tính thuế tháng</th><th>Cơ sở lũy kế</th><th>Thuế ước tính đủ năm</th><th>Chênh lệch</th></tr></thead>
<tbody>@foreach($yearly as $id=>$totals)<tr><td>{{ $staff[$id]->name }}</td>@foreach($totals as $n)<td>{{ $money($n) }}</td>@endforeach @if($totals['months']!==12)<td colspan="2">Chưa đủ 12 tháng</td>@endif</tr>@endforeach</tbody></table></div></div>
@endif
