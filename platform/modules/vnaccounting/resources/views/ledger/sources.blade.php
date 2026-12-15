@php
    $stock = $tab==='inventory';
    $cost = in_array($tab,['cogs','restore']);
    $double = $book->regime!=='TT152';
    $editable = !$stock && !$period->closed_at && auth()->user()->can('vnaccounting.ledger.create');
@endphp
<div class="sheet">
    <div class="bar">
        <div><h2>{{ $stock?'Đối chiếu thẻ kho':'Chứng từ nguồn' }}</h2>
            <small>{{ $items->total() }} dòng theo bộ lọc · {{ $issues }} cần kiểm tra trong kỳ</small>
        </div>
        <form class="tools" method="get">
            <input type="hidden" name="ym" value="{{ $ym }}"><input type="hidden" name="tab" value="{{ $tab }}">
            <input type="search" name="q" value="{{ request('q') }}" maxlength="100" aria-label="Tìm mã" placeholder="{{ $stock?'Mã, tên hàng':'Mã phiếu, đối tượng' }}">
            <select name="filter" aria-label="Trạng thái">
                <option value="">Tất cả</option>
                @unless($stock)<option value="new" @selected(request('filter')==='new')>Chưa lập</option>@endunless
                <option value="issues" @selected(request('filter')==='issues')>Cần kiểm tra</option>
            </select>
            <button class="vbtn">Lọc</button>
        </form>
    </div>
    @if($stock)
        <p class="px-3 muted">Đầu và cuối kỳ theo thẻ kho. Cột lệch so tồn hiện tại với dòng thẻ mới nhất trên toàn lịch sử. Dấu — là thiếu dữ liệu.</p>
        <div class="scroll"><table class="vn-table">
            <thead><tr><th>Hàng hóa</th>@foreach(['Đầu kỳ','Nhập','Xuất','Cuối kỳ','Thẻ mới nhất','Tồn hiện tại','Lệch','Đứt đoạn'] as $label)<th class="num">{{ $label }}</th>@endforeach</tr></thead>
            <tbody>
                @forelse($items as $r)
                    <tr><td class="wrap"><b>{{ $r['code'] }}</b><br>{{ $r['name'] }}</td>
                        @foreach(['opening','in','out','end','last','stock','diff','breaks'] as $key)
                            <td class="num {{ in_array($key,['diff','breaks']) && $r[$key] !== 0?'negative':'' }}">{{ $r[$key]===null?'—':$money($r[$key]) }}</td>
                        @endforeach
                    </tr>
                @empty
                    <tr><td colspan="9" class="empty">Không có thẻ kho phù hợp.</td></tr>
                @endforelse
            </tbody>
        </table></div>
    @else
        <form method="post" action="{{ $store }}">
            @csrf
            <input type="hidden" name="ym" value="{{ $ym }}"><input type="hidden" name="branch" value="{{ $branch }}">
            <input type="hidden" name="type" value="{{ $tab }}">
            <p class="px-3 muted">
                @if($double)
                    <b>Nợ {{ $types[$tab][2] }} / Có {{ $types[$tab][3] }}</b> ·
                    {{ $cost?'Tính theo đơn giá vốn và lượng trên thẻ kho lúc giao dịch. Đối chiếu với phiếu gốc trước khi duyệt.':'Ghi công nợ. Nhập số thuế GTGT nằm trong tổng tiền nếu có. Để trống khi không tách thuế.' }}
                @else
                    Ghi nhận doanh số hoặc mua hàng. Lập phiếu thu, chi riêng khi thanh toán.
                @endif
                @if(in_array($tab,['sale_return','purchase_return'])) Kiểm tra phiếu gốc đã ghi sổ và giá trị sau giảm giá. @endif
            </p>
            <div class="scroll"><table class="vn-table">
                <thead><tr>
                    @if($editable)<th><input type="checkbox" aria-label="Chọn cả trang" onchange="this.form.querySelectorAll('[data-pick]').forEach(el=>el.checked=this.checked)"></th>@endif
                    <th>Ngày</th><th>Mã phiếu</th><th>Đối tượng</th><th class="num">Giá trị</th>
                    @if($editable && $double && !$cost)<th class="num">GTGT (₫)</th>@endif
                    <th>Trạng thái</th>
                </tr></thead>
                <tbody>
                @forelse($items as $id=>$r)
                    @php($available=!$r['error'] && !$r['entry'])
                    <tr>
                        @if($editable)<td>@if($available)<input data-pick type="checkbox" name="selected[{{ $id }}]" value="{{ $r['hash'] }}" aria-label="Chọn {{ $r['code'] }}">@endif</td>@endif
                        <td>{{ $r['date'] }}</td><td><b>{{ $r['code'] }}</b></td><td>{{ $r['partner']??'—' }}</td>
                        <td class="num">{{ $money($r['amount']) }}</td>
                        @if($editable && $double && !$cost)<td class="num">@if($available)<input class="vn-tax" name="vat[{{ $id }}]" aria-label="Thuế {{ $r['code'] }}" inputmode="numeric" pattern="[0-9]{1,18}" placeholder="0">@endif</td>@endif
                        <td>
                            @if($r['error'])<span class="negative">{{ $r['error'] }}</span>@endif
                            @if($r['entry'])<a href="{{ $url('journal',['q'=>$r['entry']->reference]) }}">{{ $r['entry']->posted_at?'Đã ghi sổ':'Chờ duyệt' }} ↗</a>
                            @elseif($available)<span class="pill">Chưa lập</span>@endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="empty">Không có chứng từ phù hợp trong kỳ.</td></tr>
                @endforelse
                </tbody>
            </table></div>
            @if($editable && $items->count())
                <div class="bar">
                    <label><input type="checkbox" name="confirm" required> Tôi đã kiểm tra các dòng chọn trên trang này</label>
                    <button class="vbtn primary" name="action" value="batch">Lập nháp chờ duyệt</button>
                </div>
            @endif
        </form>
    @endif
    @include('modules/vnaccounting::ledger.pages',['pager'=>$items])
</div>
