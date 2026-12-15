@php
    $locked = $periods->contains(fn($p) => $p->closed_at !== null);
    $balanced = $sums['startDr']===$sums['startCr'] && $sums['debit']===$sums['credit'] && $sums['endDr']===$sums['endCr'];
    $statusNames = ['pending'=>'Chờ duyệt','approved'=>'Đang áp dụng','replaced'=>'Đã thay thế','rejected'=>'Đã loại'];
@endphp
<div class="sheet">
    <div class="bar">
        <div>
            <h2>Bảng cân đối phát sinh · {{ $ym }}</h2>
            <small>Chỉ tính chứng từ đã ghi sổ. Nhấn mã tài khoản để xem chi tiết.</small>
        </div>
        <div class="tools">
            <span class="pill {{ $balanced?'positive':'negative' }}">{{ $balanced?'Nợ và Có khớp':'Cần kiểm tra chênh lệch' }}</span>
            @can('vnaccounting.ledger.export')
                <a class="vbtn" href="{{ route('vnaccounting.ledger.export',['ym'=>$ym,'report'=>'balance']) }}">
                    {!! tabler_icon('download') !!} Tải bảng CSV
                </a>
            @endcan
        </div>
    </div>
    @unless($openingApproved)
        <p class="notice">Chưa có số dư đầu năm được duyệt. Bảng hiện chỉ tính biến động từ đầu năm {{ $year }}.</p>
    @endunless
    <div class="scroll">
        <table class="vn-table">
            <thead>
                <tr>
                    <th rowspan="2">Tài khoản</th>
                    @foreach(['Dư đầu kỳ','Phát sinh trong kỳ','Dư cuối kỳ'] as $heading)
                        <th colspan="2" class="text-center border-start">{{ $heading }}</th>
                    @endforeach
                </tr>
                <tr>
                    @for($i=0;$i<3;$i++)
                        <th class="num border-start">Nợ</th><th class="num">Có</th>
                    @endfor
                </tr>
            </thead>
            <tbody>
                @forelse($trial as $code=>$values)
                    <tr>
                        <td class="wrap"><a href="{{ $url('accounts',['account'=>$code]) }}"><b>{{ $code }}</b> · {{ $accounts[$code]??$accounts[substr($code,0,3)]??'Chi tiết' }}</a></td>
                        @foreach($values as $value)
                            <td class="num {{ $loop->odd?'border-start':'' }}">{{ $value==='0'?'—':$money($value) }}</td>
                        @endforeach
                    </tr>
                @empty
                    <tr><td class="empty" colspan="7">Chưa có số dư hoặc phát sinh.</td></tr>
                @endforelse
            </tbody>
            <tfoot><tr><th>Tổng cộng (VND)</th>
                @foreach($sums as $value)<th class="num {{ $loop->odd?'border-start':'' }}">{{ $money($value) }}</th>@endforeach
            </tr></tfoot>
        </table>
    </div>
    <div class="pad muted">Tài khoản 131 và 331 tách dư theo tên đối tượng. Các hồ sơ chưa gắn tên được gom chung, cần đối chiếu trước khi khóa sổ.</div>
</div>
<div class="sheet pad">
    <div class="line">
        <h2>Số dư ngày 01/01/{{ $year }}</h2>
        @if($locked)
            <span class="pill">Đã khóa theo kỳ</span>
        @elseif($openingPending)
            <span class="pill negative">Đang chờ duyệt</span>
        @else
            @can('vnaccounting.ledger.manage')
                <div class="tools no-print">
                    <form action="{{ route('vnaccounting.ledger.opening') }}" method="post">
                        @csrf
                        <input type="hidden" name="ym" value="{{ $ym }}"><input type="hidden" name="branch" value="{{ $branch }}">
                        <button class="vbtn" name="operation" value="carry">Lấy từ năm {{ $year-1 }}</button>
                    </form>
                    <button class="vbtn primary" onclick="document.getElementById('vn-start').showModal()">Nhập số dư</button>
                </div>
                <dialog id="vn-start" aria-label="Nhập số dư">
                    <div class="bar"><h2>Nhập số dư đầu năm {{ $year }}</h2><form method="dialog"><button class="vbtn">Đóng</button></form></div>
                    <form method="post" class="pad" action="{{ route('vnaccounting.ledger.opening') }}">
                        @csrf
                        <input type="hidden" name="ym" value="{{ $ym }}"><input type="hidden" name="branch" value="{{ $branch }}">
                        <p>Dán 4 cột từ Excel theo thứ tự bên dưới, bỏ dòng tiêu đề. Dùng số nguyên VND, mỗi dòng chỉ ghi một bên. TK 131 và 331 cần tên đối tượng.</p>
                        <label class="d-block my-3">Tài khoản · Dư Nợ · Dư Có · Đối tượng
                            <textarea name="rows" class="form-control mt-2" rows="9" required maxlength="150000" placeholder="111;5000000;0&#10;131;1000000;0;Khách mẫu&#10;411;0;6000000">{{ old('rows') }}</textarea>
                        </label>
                        <label>Nguồn số liệu hoặc lý do thay đổi<input class="w-100" name="reason" required maxlength="200" value="{{ old('reason') }}"></label>
                        <div class="notice">Bảng mới chỉ thay toàn bộ số dư đầu năm sau khi người khác duyệt. Không cộng dồn vào bảng cũ.</div>
                        <button class="vbtn primary" name="operation" value="submit">Gửi duyệt</button>
                    </form>
                </dialog>
            @endcan
        @endif
    </div>
    <p class="muted mt-2">Chuyển từ năm trước cần cùng đơn vị, cùng chế độ, đủ 12 tháng đã khóa và đã kết chuyển kết quả. Khi một tháng trong năm đã khóa, số dư đầu năm không thể thay đổi.</p>
    @foreach($batches as $batch)
        @php($items=json_decode($batch->items,true))
        <details class="mt-3" @if($batch->status==='pending') open @endif>
            <summary>{{ $statusNames[$batch->status] }} · {{ $batch->reason }} · {{ count($items) }} dòng</summary>
            <p class="muted my-2">Lập bởi #{{ $batch->created_by }} · {{ $batch->created_at }}
                @if($batch->reviewed_by) · Xử lý bởi #{{ $batch->reviewed_by }} · {{ $batch->reviewed_at }} @endif
            </p>
            <div class="scroll">
                <table class="vn-table">
                    <thead><tr><th>TK</th><th>Đối tượng</th><th class="num">Dư Nợ</th><th class="num">Dư Có</th></tr></thead>
                    <tbody>
                    @foreach($items as $item)
                        <tr><td>{{ $item['account'] }}</td><td>{{ $item['partner'] }}</td>
                            <td class="num">{{ $item['amount']>0?$money($item['amount']):'—' }}</td>
                            <td class="num">{{ $item['amount']<0?$money(substr($item['amount'],1)):'—' }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            @if($batch->status==='pending' && !$locked)
                @can('vnaccounting.ledger.post')
                    <form class="tools mt-2" method="post" action="{{ route('vnaccounting.ledger.opening') }}" onsubmit="return confirm('Xác nhận '+event.submitter.textContent.toLowerCase()+' cho năm {{ $year }}?')">
                        @csrf
                        <input type="hidden" name="ym" value="{{ $ym }}"><input type="hidden" name="branch" value="{{ $branch }}">
                        <input type="hidden" name="batch" value="{{ $batch->id }}">
                        @if($batch->created_by!=auth()->id())
                            <button class="vbtn primary" name="operation" value="approve">Áp dụng số dư</button>
                        @else
                            <small>Cần người khác duyệt.</small>
                        @endif
                        <button class="vbtn" name="operation" value="reject">Loại đề nghị</button>
                    </form>
                @endcan
            @endif
        </details>
    @endforeach
</div>
