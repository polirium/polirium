@if($tab==='closing')
    @php
        $reconcileIssue=app(\Polirium\Modules\VnAccounting\Services\VietnamLedger::class)->payrollIssue($book,$period->month)
            ?? app(\Polirium\Modules\VnAccounting\Services\CashReview::class)->issue($book,$period);
        if (!$reconcileIssue && app(\Polirium\Modules\VnAccounting\Services\JournalAutomation::class)->unfinished($book,$period)) {
            $reconcileIssue='Còn phiếu trả hàng hoặc giá vốn chưa đối chiếu.';
        }
    @endphp
    @if($reconcileIssue)<div class="notice">{{ $reconcileIssue }} <a href="{{ $url('periods') }}">Kiểm tra kỳ</a></div>@endif
    <div class="sheet">
        <div class="bar">
            <h2>Phát sinh còn lại cần kết chuyển</h2>
            <strong class="{{ $plan['profit']<0?'negative':'positive' }}">Lãi / lỗ {{ $money($plan['profit']) }} ₫</strong>
        </div>
        @if($plan['blocked'])<div class="notice">Cần xử lý tài khoản {{ implode(', ', $plan['blocked']) }} trước khi kết chuyển.</div>@endif
        @if($pending || $counts['total'])<div class="notice"><a href="{{ $url('review') }}">{{ $pending }} chờ duyệt</a> · <a href="{{ $url('match') }}">{{ $counts['total'] }} lệch nguồn</a>. Kiểm tra thêm giá vốn, hoàn trả và thuế.</div>@endif
        <div class="scroll"><table class="vn-table">
            <thead><tr><th>Nợ</th><th>Có</th><th class="num">Số tiền</th></tr></thead>
            <tbody>
            @forelse($plan['lines'] as $l)
                <tr><td>{{ $l['debit'] }}</td><td>{{ $l['credit'] }}</td><td class="num">{{ $money($l['amount']) }}</td></tr>
            @empty
                <tr><td colspan="3" class="empty">Không còn số phát sinh cần kết chuyển trong tháng.</td></tr>
            @endforelse
            </tbody>
        </table></div>
        @if($activeClosing)
            <div class="bar"><a href="{{ $url('journal',['q'=>$activeClosing->reference]) }}">{{ $activeClosing->reference }} · {{ $activeClosing->posted_at?'Đã ghi sổ':'Chờ duyệt' }} ↗</a>
            @if($activeClosing->posted_at && $plan['lines']) Cần đảo kết chuyển cũ và lập lại. @endif</div>
        @elseif(empty($due) && !$reconcileIssue && !$period->closed_at && $plan['lines'] && !$plan['blocked'] && !$pending && !$counts['total'])
            @can('vnaccounting.ledger.create')
                @can('vnaccounting.ledger.close')
                    <form method="post" class="bar" action="{{ $store }}">
                        @csrf
                        <input type="hidden" name="branch" value="{{ $branch }}"><input type="hidden" name="ym" value="{{ $ym }}">
                        <input type="hidden" name="hash" value="{{ $plan['hash'] }}">
                        <label><input type="checkbox" name="confirm" required> Đã kiểm tra giá vốn, giảm trừ và thuế</label>
                        <button class="vbtn primary" name="action" value="closing">Lập nháp kết chuyển</button>
                    </form>
                @endcan
            @endcan
        @endif
    </div>
@else
    <p class="muted">Chỉ tính chứng từ đã ghi sổ. @if($tab==='position') Tách số dư 131 và 331 theo đối tượng. {{ $openingApproved?'Đã cộng số dư đầu năm.':'Chưa có số dư đầu năm.' }} @endif
        @if($tab==='household') Đối chiếu doanh thu với sổ thu chi. Số mua hàng chưa phân loại chi phí được trừ. @endif
        @if($tab==='finance') Chi phí thuế lấy từ TK 821. Không tự ước tính số thuế phải nộp. @endif
    </p>
    @unless($tab==='taxbook')
        <div class="sheet scroll"><table class="vn-table">
            <thead><tr><th>Chỉ tiêu</th><th class="num">{{ $tab==='position'?'Cuối kỳ':'Tháng '.$month }}</th>@unless($tab==='position')<th class="num">Lũy kế {{ $year }}</th>@endunless</tr></thead>
            <tbody>
            @foreach($position??$result as $name=>$values)
                <tr @if($loop->last) style="font-weight:700;background:color-mix(in srgb,var(--blue) 6%,transparent)" @endif>
                    <td class="wrap">{{ $name }}</td>
                    @foreach((array)$values as $v)<td class="num {{ $v<0?'negative':'' }}">{{ $money($v) }}</td>@endforeach
                </tr>
            @endforeach
            </tbody>
        </table></div>
    @endunless
    @if(in_array($tab,['taxbook','household']))
        <div class="sheet">
            <div class="bar"><h2>{{ $tab==='taxbook'?'Phát sinh TK 133 và 333':'Sổ chi tiết theo ngày' }}</h2><span class="pill">{{ count($detail) }} dòng</span></div>
            <div class="scroll"><table class="vn-table">
                <thead><tr><th>Ngày</th><th>Chứng từ</th><th>Diễn giải</th>@if($tab==='taxbook')<th>Nợ</th><th>Có</th>@else<th>Nghiệp vụ</th>@endif<th class="num">Số tiền</th></tr></thead>
                <tbody>
                    @forelse($detail as [$line,$value])
                        <tr><td>{{ $line->date }}</td><td><a href="{{ $url('journal',['q'=>$line->reference]) }}">{{ $line->reference }}</a></td><td class="wrap">{{ $line->description }}</td>
                        @if($tab==='taxbook')<td>{{ $line->debit }}</td><td>{{ $line->credit }}</td>@else<td>{{ $kinds[$line->kind] }}</td>@endif
                        <td class="num">{{ $money($tab==='taxbook'?$line->amount:$value) }}</td></tr>
                    @empty
                        <tr><td colspan="6" class="empty">Chưa có phát sinh.</td></tr>
                    @endforelse
                </tbody>
            </table></div>
        </div>
    @endif
@endif
