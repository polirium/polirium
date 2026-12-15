<div class="sheet">
    <div class="bar">
        <h2>{{ $tab==='home'?'Chứng từ gần đây':'Nhật ký chứng từ' }}</h2>
        @if($tab==='home')
            <a href="{{ $url('journal') }}">Xem tất cả ↗</a>
        @elseif($tab==='review')
            <span class="pill">{{ $pending }} chứng từ cần kiểm tra</span>
        @else
            <form class="tools no-print" method="get">
                <input type="hidden" name="ym" value="{{ $ym }}"><input type="hidden" name="tab" value="journal">
                <input type="search" name="q" value="{{ request('q') }}" aria-label="Tìm kiếm" placeholder="Mã, diễn giải, đối tượng…" maxlength="100">
                @foreach(['kind'=>[''=>'Mọi nghiệp vụ']+$kinds,'status'=>[''=>'Mọi trạng thái','pending'=>'Chờ duyệt','posted'=>'Đã ghi sổ','discarded'=>'Đã loại']] as $field=>$options)
                    <select name="{{ $field }}" aria-label="{{ $options[''] }}">
                        @foreach($options as $value=>$label)<option value="{{ $value }}" @selected(request($field)===$value)>{{ $label }}</option>@endforeach
                    </select>
                @endforeach
                <button class="vbtn primary">Lọc</button><a href="{{ $url('journal') }}">Đặt lại</a>
            </form>
        @endif
    </div>
    <div class="scroll"><table class="vn-table">
        <thead><tr><th>Ngày</th><th>Chứng từ</th><th>Diễn giải</th><th>Nghiệp vụ</th><th class="num">Số tiền (₫)</th><th>Trạng thái</th></tr></thead>
        <tbody>
        @forelse($entries as $e)
            @php($draft=!$e->posted_at && !$e->discarded_at)
            <tr>
                <td>{{ date('d/m/Y',strtotime($e->date)) }}</td>
                <td><button class="vlink" onclick="document.getElementById('detail-{{ $e->id }}').showModal()">{{ $e->reference }}</button></td>
                <td class="wrap">{{ $e->description }} @if($e->partner)<br><small>{{ $e->partner }}</small>@endif</td>
                <td>{{ $kinds[$e->kind] }}</td><td class="num">{{ $e->reversal_of?'−':'' }}{{ $money($e->amount) }}</td>
                <td><button class="vlink" onclick="document.getElementById('detail-{{ $e->id }}').showModal()">
                    <span class="pill {{ $draft?'negative':($e->posted_at?'positive':'muted') }}">{{ $draft?'Chờ duyệt':($e->posted_at?'Đã ghi sổ':'Đã loại') }}</span>
                </button></td>
            </tr>
        @empty
            <tr><td class="empty" colspan="6">Không có chứng từ phù hợp. Thử đổi tháng hoặc bộ lọc.</td></tr>
        @endforelse
        </tbody>
    </table></div>
    @if($tab==='journal')
        @include('modules/vnaccounting::ledger.pages',['pager'=>$entries])
    @endif
</div>
@foreach($entries as $e)
    <dialog id="detail-{{ $e->id }}" aria-label="Chi tiết chứng từ">
        <div class="bar"><h2>{{ $e->reference }}</h2><form method="dialog"><button class="vbtn">Đóng</button></form></div>
        <div class="pad">
            <div class="line"><b>{{ $kinds[$e->kind] }} · {{ $e->date }}</b><span class="muted">ID {{ $e->id }}</span></div>
            <div class="vn-figure my-2">{{ $money($e->amount) }} ₫</div>
            <p>{{ $e->description }}</p>
            <p class="muted">{{ $e->partner }} {{ $e->sale_code ?? $e->purchase_code }} @if($e->reversal_of) · Đảo chứng từ #{{ $e->reversal_of }} @endif</p>
            @if($book->regime!=='TT152')
                <table class="vn-table my-3"><thead><tr><th>Nợ</th><th>Có</th><th class="num">VND</th></tr></thead>
                    <tbody>@foreach($lines[$e->id]??[$e] as $item)
                        <tr><td>{{ $item->debit }}</td><td>{{ $item->credit }}</td><td class="num">{{ $money($item->amount) }}</td></tr>
                    @endforeach</tbody>
                </table>
            @endif
            <h2 class="mt-4">Lịch sử xử lý</h2>
            <div class="task">Lập bởi #{{ $e->created_by }} · {{ $e->created_at }}</div>
            @if($e->posted_at)
                @can('vnaccounting.ledger.export')
                    <a class="btn mt-2" target="_blank" rel="noopener" href="{{ $pdfUrl('voucher',['entry'=>$e->id]) }}">In phiếu PDF</a>
                @endcan
                <div class="task positive">Ghi sổ bởi #{{ $e->posted_by }} · {{ $e->posted_at }}</div>
                @if(!$e->reversal_of && !$period->closed_at)
                    @can('vnaccounting.ledger.create')
                        <button class="vbtn" data-open="reverse" data-id="{{ $e->id }}" data-code="{{ $e->reference }}">Lập chứng từ đảo</button>
                    @endcan
                @endif
            @elseif($e->discarded_at)
                <div class="task">Loại bởi #{{ $e->discarded_by }} · {{ $e->discarded_at }}</div>
            @else
                @can('vnaccounting.ledger.post')
                    <form method="post" action="{{ $store }}" class="tools" onsubmit="return confirm('Xác nhận '+event.submitter.textContent.toLowerCase()+' chứng từ này?')">
                        @csrf
                        <input type="hidden" name="branch" value="{{ $branch }}"><input type="hidden" name="ym" value="{{ $ym }}">
                        <input type="hidden" name="entry" value="{{ $e->id }}">
                        @if($e->created_by!=auth()->id())
                            <button class="vbtn primary" name="action" value="post">Duyệt ghi sổ</button>
                        @else
                            <small>Cần người khác duyệt.</small>
                        @endif
                        <button class="vbtn" name="action" value="discard">Loại bản nháp</button>
                    </form>
                @endcan
            @endif
        </div>
    </dialog>
@endforeach
