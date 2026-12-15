<div class="sheet pad">
    <div class="line"><h2>Đối chiếu quyết toán TNCN · {{ $year }}</h2>
        @can('hrm.export')
            @can('vnaccounting.ledger.export')
                <a class="vbtn primary" href="{{ route('vnaccounting.ledger.annual.export',compact('branch','year')) }}">Tải Excel đối chiếu</a>
            @endcan
        @endcan
    </div>
    <p>Thu nhập thực chi từ tháng 1 đến tháng 12 trong chi nhánh. Chỉ ước tính thuế năm với 12 kỳ lương trả trong 12 tháng khác nhau.</p>
    <div class="line">
        <div>Người nhận <b>{{ count($annual['people']) }}</b></div>
        <div>Thu nhập chịu thuế <b>{{ $money(array_sum(array_column($annual['people'],'income'))) }} ₫</b></div>
        <div>Thuế trên bảng lương <b>{{ $money(array_sum(array_column($annual['people'],'tax'))) }} ₫</b></div>
    </div>
</div>
<div class="sheet"><div class="scroll"><table class="vn-table">
    <thead><tr><th>Người nhận</th><th>Tháng chi</th><th>Chịu thuế</th><th>BH cá nhân</th><th>Thuế trên lương</th><th>Ước tính năm</th><th>Chênh lệch</th></tr></thead>
    <tbody>@forelse($annual['people'] as $p)
        <tr><td>{{ $p['name'] }} · {{ $p['code'] }}</td><td>{{ $p['months'] }}</td>
            @foreach(['income','employee','tax'] as $key)<td class="num">{{ $money($p[$key]) }}</td>@endforeach
            @if($p['review'])<td colspan="2">Rà soát lịch chi và giảm trừ</td>
            @else<td class="num">{{ $money($p['annual_tax']) }}</td><td class="num">{{ $money($p['difference']) }}</td>@endif
        </tr>
    @empty<tr><td colspan="7" class="empty">Chưa ghi nhận chi lương trong năm.</td></tr>@endforelse</tbody>
</table></div></div>
<div class="notice">Bảng làm việc cho thu nhập lũy tiến. Kiểm tra mã số thuế, ủy quyền, người phụ thuộc, khoản chi ngoài lương và số thuế đã nộp. Đối chiếu mẫu 05/QTT-TNCN hiện hành trước khi ký nộp trên hệ thống thuế.</div>
