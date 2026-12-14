<details class="mb-3">
    <summary>Chuyển khoản theo lô · {{ count(array_filter($banks,fn($b)=>$b['approved'])) }} tài khoản đã duyệt</summary>
    <p class="mt-2">Nhập thông tin từng người, nhờ người thứ hai duyệt rồi tải bảng Excel để lập lệnh tại ngân hàng. Sửa tài khoản sẽ cần duyệt lại và tải lại lô.</p>
    @foreach($people as $id=>$person)
        @continue(!$person['amounts']['net'])
        @php($bank=$banks[$id]??[])
        <div class="border-top py-3">
            <b>{{ $person['staff']['code'] }} · {{ $person['staff']['name'] }} · {{ $money($person['amounts']['net']) }} ₫</b>
            @if(!empty($bank['approved']))<span class="badge bg-green-lt">Đã duyệt</span>@endif
            <form class="hr-actions my-2" method="post" action="{{ route('hrm.save') }}" autocomplete="off">
                @include('modules/hrm::context')
                <input type="hidden" name="staff_id" value="{{ $id }}">
                @foreach(['bank'=>'Ngân hàng','number'=>'Số tài khoản','holder'=>'Chủ tài khoản'] as $key=>$label)
                    <label>{{ $label }}<input class="form-control" name="{{ $key }}" required value="{{ $bank[$key]??'' }}"></label>
                @endforeach
                <button class="btn" name="action" value="bank">Lưu tài khoản</button>
            </form>
            @can('hrm.approve')
                @if($bank && !$bank['approved'] && $bank['actor']!=auth()->id())
                    <form method="post" action="{{ route('hrm.save') }}">
                        @include('modules/hrm::context')
                        <input type="hidden" name="staff_id" value="{{ $id }}">
                        <input type="hidden" name="version" value="{{ $bank['version'] }}">
                        <label><input type="checkbox" name="confirm" value="1" required> Đã đối chiếu {{ $bank['bank'] }} · {{ $bank['number'] }} · {{ $bank['holder'] }}</label>
                        <button class="btn btn-primary" name="action" value="bank_approve">Duyệt</button>
                    </form>
                @endif
            @endcan
        </div>
    @endforeach
    @can('hrm.export')<a class="btn" href="{{ route('hrm.export',['branch'=>$branch,'ym'=>$ym,'report'=>'bank']) }}">Tải lô Excel</a>@endcan
    <p class="mt-2">Tệp kết quả CSV cần tiêu đề <code>reference,account,amount,status</code>. Giữ nguyên mã lô từng dòng, số 0 đầu tài khoản, số tiền nguyên và trạng thái SUCCESS. Chỉ trình khi đã chi đủ.</p>
</details>
