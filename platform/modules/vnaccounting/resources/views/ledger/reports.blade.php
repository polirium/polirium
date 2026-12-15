@php
    $endBalance = fn ($v) => bcsub(bcadd($v['opening']??0,$v['debit']??0,0),$v['credit']??0,0);
    $accountName = fn ($code) => $accounts[$code] ?? (($accounts[substr($code,0,3)]??'Tài khoản').' · '.$code);
@endphp
@if($tab==='periods')
    <div class="sheet pad">
        <div class="line"><h2>Kỳ kế toán {{ $year }}</h2><span class="pill">{{ $book->regime }}</span></div>
        <div class="tools my-3">
            @foreach($periods as $p)
                <a class="vbtn {{ $p->month==$month?'primary':'' }}" @if($p->month==$month) aria-current="date" @endif href="{{ $url('periods',['ym'=>sprintf('%04d-%02d',$year,$p->month)]) }}">
                    {!! tabler_icon($p->closed_at?'lock':'calendar') !!} Tháng {{ $p->month }}
                </a>
            @endforeach
        </div>
        <h2>Kiểm tra trước khi khóa tháng {{ $month }}</h2>
        @php $payrollIssue=app(\Polirium\Modules\VnAccounting\Services\VietnamLedger::class)->payrollIssue($book,$month); @endphp
        @if($book->regime!=='TT152' && \Illuminate\Support\Facades\Schema::hasTable('hr_runs'))
            <div class="task {{ $payrollIssue?'negative':'' }}">Đối chiếu công và lương
                <strong>{{ $payrollIssue ?? 'Không có vướng mắc' }}</strong>
                @if(Route::has('hrm.pay') && auth()->user()->can('hrm.salary'))
                    <a href="{{ route('hrm.pay',['ym'=>sprintf('%04d-%02d',$year,$month)]) }}">Bảng lương</a>
                @endif
            </div>
        @endif
        @php $cashIssue=app(\Polirium\Modules\VnAccounting\Services\CashReview::class)->issue($book,$period); @endphp
        @if($book->regime!=='TT152')
            <a class="task {{ $cashIssue?'negative':'' }}" href="{{ $url('cash') }}">Kiểm kê quỹ và sao kê<strong>{{ $cashIssue ?? 'Xem đối chiếu từng tài khoản' }}</strong></a>
        @endif
        @php
            $closingPlan=$book->regime==='TT152' ? [] : app(\Polirium\Modules\VnAccounting\Services\BookStatements::class)->closing($book,$period);
            $needsClosing=!empty($closingPlan['lines']) || !empty($closingPlan['blocked']);
        @endphp
        @if($closingPlan)
            <a class="task {{ $needsClosing?'negative':'' }}" href="{{ $url('closing') }}">Kết chuyển doanh thu và chi phí<strong>{{ $needsClosing?'Còn phát sinh cần xử lý':'Đã cân đối' }}</strong></a>
        @endif
        @php $unfinished=app(\Polirium\Modules\VnAccounting\Services\JournalAutomation::class)->unfinished($book,$period); @endphp
        @foreach($unfinished as $kind=>$count)
            @if(isset($tabs[$kind]))
                <a class="task negative" href="{{ $url($kind) }}">{{ $tabs[$kind] }} cần đối chiếu<strong>{{ $count }}</strong></a>
            @else
                <div class="task negative">Cần người có quyền giá vốn kiểm tra chứng từ kho</div>
            @endif
        @endforeach
        @if($openingPending)
            <a class="task negative" href="{{ $url('balance') }}">Số dư đầu năm đang chờ duyệt</a>
        @elseif(!$openingApproved && $book->regime!=='TT152')
            <a class="task negative" href="{{ $url('balance') }}">Chưa có số dư đầu năm. Khóa tháng sẽ chặn nhập số dư cho cả năm.</a>
        @endif
        <a class="task" href="{{ $url('journal',['status'=>'pending']) }}">Chứng từ còn chờ duyệt<strong>{{ $pending }}</strong></a>
        <a class="task" href="{{ $url('match') }}">Chênh lệch bán hàng<strong>{{ $counts['sale']??'Chưa kết nối' }}</strong></a>
        <a class="task" href="{{ $url('match',['source'=>'purchase']) }}">Chênh lệch nhập hàng<strong>{{ $counts['purchase']??'Chưa kết nối' }}</strong></a>
        @if(!$period->closed_at)
            @can('vnaccounting.ledger.close')
                <form action="{{ $store }}" method="post" onsubmit="return confirm('Khóa vĩnh viễn kỳ {{ $ym }}?')">
                    @csrf
                    <input type="hidden" name="branch" value="{{ $branch }}"><input type="hidden" name="ym" value="{{ $ym }}">
                    <label class="notice d-block"><input type="checkbox" name="confirm" required> Tôi đã kiểm tra số dư, hàng tồn và thuế. Khóa vĩnh viễn sổ tháng này vẫn cho phép thay đổi chứng từ nguồn.</label>
                    <button class="vbtn primary" name="action" value="close" @disabled(!empty($due) || $unfinished || $needsClosing || $cashIssue || $payrollIssue || $openingPending || $pending || $counts['total'] || $counts['sale']===null)>Khóa tháng {{ $month }}</button>
                </form>
            @endcan
        @endif
    </div>
@else
    <p class="muted mb-3">{{ $openingApproved ? 'Đã cộng số dư đầu năm được duyệt.' : 'Chưa có số dư đầu năm. Chỉ tính phát sinh từ đầu năm.' }} Số âm thể hiện dư Có.</p>
    @if($tab==='accounts' && !$account)
        <div class="sheet pad line">
            @foreach(['revenue'=>'Doanh thu thuần','cost'=>'Giá vốn','expenses'=>'Chi phí bán hàng và quản lý'] as $k=>$label)
                <div><small>{{ $label }}</small><div class="h2 m-0">{{ $money($income[$k]) }}</div></div>
            @endforeach
            <div><small>Lãi gộp theo bút toán</small><div class="h2 m-0">{{ $money(bcsub($income['revenue'],$income['cost'],0)) }}</div></div>
        </div>
    @endif
    @if($tab==='cash' || $account)
        <div class="sheet">
            <div class="bar">
                <h2>{{ $account?$account.' · '.$accountName($account):'Tiền mặt và ngân hàng' }}</h2>
                @if($tab==='cash')
                    <div class="tools">
                        <a class="vbtn" href="{{ $url('cash') }}">Tổng hợp</a>
                        @foreach($balances as $code=>$v)
                            @if(in_array(substr($code,0,3),['111','112']))
                                <a class="vbtn {{ $account==$code?'primary':'' }}" href="{{ $url('cash',['account'=>$code]) }}">TK {{ $code }}</a>
                            @endif
                        @endforeach
                    </div>
                @else
                    <a href="{{ $url('accounts') }}">Tất cả tài khoản</a>
                @endif
            </div>
            @if($tab==='cash' && $book->regime!=='TT152' && \Illuminate\Support\Facades\Schema::hasTable('vn_cash_reviews'))
                @if($account && isset($balances[$account]))
                    @include('modules/vnaccounting::ledger.cash-review')
                @else
                    <div class="pad muted">Chọn tài khoản 111 để kiểm kê quỹ hoặc 112 để đối chiếu sao kê.</div>
                @endif
            @endif
            <div class="line pad"><span>Đầu kỳ <b>{{ $money($opening) }}</b></span><span>Cuối kỳ <b>{{ $money($running) }}</b></span></div>
            <div class="scroll"><table class="vn-table">
                <thead><tr><th>Ngày</th><th>Chứng từ</th><th>Diễn giải</th><th class="num">{{ $tab==='cash'?'Vào':'Nợ' }}</th><th class="num">{{ $tab==='cash'?'Ra':'Có' }}</th><th class="num">Số dư</th></tr></thead>
                <tbody>@forelse($movements as [$r,$in,$balance])
                    <tr><td>{{ $r->date }}</td><td><a href="{{ $url('journal',['q'=>$r->reference]) }}">{{ $r->reference }}</a></td>
                        <td class="wrap">{{ $r->description }}</td><td class="num positive">{{ $in?$money($r->amount):'—' }}</td>
                        <td class="num negative">{{ $in?'—':$money($r->amount) }}</td><td class="num">{{ $money($balance) }}</td></tr>
                @empty<tr><td class="empty" colspan="6">Không có phát sinh trong kỳ.</td></tr>@endforelse</tbody>
            </table></div>
        </div>
    @else
        @if($tab==='tax')
            <div class="notice">Theo dõi phát sinh thuế trên tài khoản 133 và 333. Cần kiểm tra điều kiện khấu trừ và tờ khai riêng trước khi nộp.</div>
        @endif
        @php
            $groups = $tab==='debts'
                ? ['Phải thu · 131'=>$partners[131]??[], 'Phải trả · 331'=>$partners[331]??[]]
                : [$tab==='tax'?'Tài khoản thuế':'Bảng phát sinh tài khoản'=>array_filter($balances,fn($code)=>$tab!=='tax'||in_array(substr($code,0,3),['133','333']),ARRAY_FILTER_USE_KEY)];
        @endphp
        @foreach($groups as $title=>$items)
            <div class="sheet">
                <div class="bar"><h2>{{ $title }}</h2><small>{{ count($items) }} dòng</small></div>
                <div class="scroll"><table class="vn-table">
                    <thead><tr><th>{{ $tab==='debts'?'Đối tượng':'Tài khoản' }}</th><th class="num">Đầu kỳ</th><th class="num">Phát sinh Nợ</th><th class="num">Phát sinh Có</th><th class="num">Cuối kỳ</th></tr></thead>
                    <tbody>@forelse($items as $code=>$v)
                        <tr><td>
                            @if($tab==='debts')
                                {{ $code }}
                            @else
                                <a href="{{ $url('accounts',['account'=>$code]) }}"><b>{{ $code }}</b> · {{ $accountName($code) }}</a>
                            @endif
                        </td>
                        <td class="num">{{ $money($v['opening']??0) }}</td><td class="num">{{ $money($v['debit']??0) }}</td>
                        <td class="num">{{ $money($v['credit']??0) }}</td><td class="num">{{ $money($endBalance($v)) }}</td></tr>
                    @empty<tr><td class="empty" colspan="5">Chưa có bút toán cho nhóm này.</td></tr>@endforelse</tbody>
                </table></div>
            </div>
        @endforeach
    @endif
@endif
