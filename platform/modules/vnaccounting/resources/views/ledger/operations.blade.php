@php
    $fixed=in_array($tab,['assets','tools']);
    $fx=$tab==='forex';
    $endpoint=route('vnaccounting.ledger.operation');
    $canWrite=!$period->closed_at && auth()->user()->can('vnaccounting.ledger.create');
    $start=$ym.'-01';
    $end=date('Y-m-t',strtotime($start));
    $title=match($tab){'assets'=>'Ghi tăng tài sản','tools'=>'Đưa công cụ vào sử dụng','costing'=>'Tính giá thành sản phẩm','forex'=>'Ghi nhận giao dịch'};
@endphp
<div class="sheet pad">
    <div class="line"><h2>{{ $tabs[$tab] }} · {{ $ym }}</h2><a class="vbtn" href="{{ $url('review') }}">Chờ duyệt</a></div>
    <p class="muted my-2">
        @if($fixed)
            Chỉ ghi tăng khi chưa hạch toán giao dịch gốc. Phân bổ đường thẳng từ ngày sử dụng, tính theo ngày tháng đầu. Duyệt ghi tăng rồi lập từng kỳ theo thứ tự.
        @elseif($fx)
            Nhập tỷ giá VND cho một đơn vị ngoại tệ. Chỉ dùng cho giao dịch chưa ghi sổ, chưa gồm thuế. Tất toán toàn bộ qua TK 1122, ghi chênh lệch vào TK 515 hoặc 635.
        @else
            Phương pháp giản đơn cho một sản phẩm. Đối chiếu chi phí đã tập hợp vào TK 154 trước khi nhập. Chứng từ chỉ kết chuyển thành phẩm sang TK 155, không thay đổi số lượng trong kho.
        @endif
    </p>
    @if($canWrite)
    <details @if(!$operations->count()) open @endif>
        <summary class="vbtn primary">{{ $title }}</summary>
        <form method="post" action="{{ $endpoint }}" class="row g-3 mt-1">
            @csrf
            <input type="hidden" name="branch" value="{{ $branch }}"><input type="hidden" name="ym" value="{{ $ym }}">
            <input type="hidden" name="type" value="{{ $tab }}"><input type="hidden" name="step" value="new">
            <label class="col-md-3">Mã {{ $fixed?'thẻ':($fx?'giao dịch':'lô') }}<input class="form-control" name="code" maxlength="36" required></label>
            <label class="col-md-6">{{ $fx?'Đối tượng':'Tên đối tượng' }}<input class="form-control" name="name" required maxlength="120"></label>
            <label class="col-md-3">{{ $fixed?'Ngày sử dụng':'Ngày ghi nhận' }}<input class="form-control" type="date" min="{{ $start }}" max="{{ $end }}" name="date" required></label>
            @if($fixed)
                <label class="col-md-3">Giá trị (VND)<input class="form-control" name="amount" type="number" min="1" required></label>
                <label class="col-md-3">Thời gian (tháng)<input class="form-control" name="months" type="number" min="1" max="600" required></label>
                <label class="col-md-3">TK Có khi ghi tăng<select class="form-select" name="credit">@foreach($tab==='tools'?[153,111,112,331]:[241,111,112,331] as $k)<option>{{ $k }}</option>@endforeach</select></label>
                <label class="col-md-6">Nhà cung cấp khi ghi Có 331<input class="form-control" name="vendor" maxlength="140"></label>
                <label class="col-md-3">TK nhận chi phí<select class="form-select" name="expense">@foreach($book->regime==='TT133'?[6421,6422,154]:[642,641,154] as $k)<option>{{ $k }}</option>@endforeach</select></label>
            @elseif($fx)
                <label class="col-md-4">Nghiệp vụ<select class="form-select" name="side"><option value="collect">Phải thu · 131 / 511</option><option value="pay">Phải trả · 156 / 331</option></select></label>
                <label class="col-md-2">Tiền tệ<select class="form-select" name="currency">@foreach(['USD','EUR','JPY','CNY','GBP','SGD','AUD','KRW','THB'] as $ccy)<option>{{ $ccy }}</option>@endforeach</select></label>
                <label class="col-md-3">Nguyên tệ<input type="number" step="0.0001" min="0.0001" name="foreign" class="form-control" required></label>
                <label class="col-md-3">Tỷ giá ghi nhận<input type="number" step="0.000001" min="0.000001" name="rate" class="form-control" required></label>
            @else
                @foreach(['opening'=>'Dở dang đầu kỳ','material'=>'Nguyên vật liệu','labour'=>'Nhân công','overhead'=>'Sản xuất chung','ending'=>'Dở dang cuối kỳ','recovery'=>'Thu hồi','units'=>'Sản lượng hoàn thành'] as $key=>$label)
                    <label class="col-md-3">{{ $label }}<input class="form-control" name="{{ $key }}" type="number" min="{{ $key==='units'?1:0 }}" value="{{ $key==='units'?'':0 }}" required></label>
                @endforeach
            @endif
            <div><button class="vbtn primary">Lập nháp và chuyển duyệt</button></div>
        </form>
    </details>
    @endif
</div>
<div class="sheet"><div class="scroll"><table class="vn-table">
    <thead><tr><th>Mã / đối tượng</th><th>Ngày</th><th>Thông số</th><th class="num">Giá trị gốc (₫)</th><th>{{ $fixed?'Còn lại':($fx?'Thanh toán':'Đơn giá') }}</th><th>Chứng từ</th></tr></thead>
    <tbody>
    @forelse($operations as $code=>$rows)
        @php
            $root=$rows->first();
            $v=json_decode($root->details,true);
            $charge=$due[$tab][$code]??null;
            $latest=$rows->last();
            $retired=json_decode($latest->details,true)['step']==='retire';
            $remaining=$root->amount-$rows->skip(1)->whereNotNull('posted_at')->filter(fn($r)=>json_decode($r->details,true)['step']==='charge')->sum('amount');
        @endphp
        <tr>
            <td>{{ $code }}<br>{{ $v['name'] }}</td><td>{{ $root->date }}</td>
            <td>@if($fixed){{ $v['months'] }} tháng · TK {{ $v['expense'] }}@elseif($fx){{ $v['foreign'] }} {{ $v['currency'] }} × {{ $v['rate'] }}@else<details><summary>{{ $v['units'] }} sản phẩm</summary>
                    @foreach(['opening'=>'Đầu kỳ','material'=>'Vật liệu','labour'=>'Nhân công','overhead'=>'Chi phí chung','ending'=>'Cuối kỳ','recovery'=>'Thu hồi'] as $k=>$label)
                        <div>{{ $label }} · {{ $money($v[$k]) }}</div>
                    @endforeach
                </details>@endif</td>
            <td class="num">{{ $money($root->amount) }}</td>
            <td>
                @if($fixed){{ $money($remaining) }} ₫
                    @if($retired)
                        {{ $latest->posted_at?'Đã ghi giảm':'Chờ duyệt ghi giảm' }}
                    @elseif($tab==='assets' && !$remaining && $canWrite && $latest->posted_at)
                        <form method="post" class="tools" action="{{ $endpoint }}">
                            @csrf
                            <input type="hidden" name="branch" value="{{ $branch }}"><input type="hidden" name="ym" value="{{ $ym }}">
                            <input type="hidden" name="type" value="{{ $tab }}"><input type="hidden" name="code" value="{{ $code }}">
                            <input type="date" class="form-control" name="date" min="{{ max($latest->date,$start) }}" max="{{ $end }}" required>
                            <label><input type="checkbox" name="confirm" required> Đã ngừng sử dụng</label>
                            <button name="step" value="retire" class="vbtn">Ghi giảm</button>
                        </form>
                    @endif
                @elseif(!$fx){{ $v['unit_cost'] }} ₫
                @elseif($latest!==$root){{ $latest->posted_at?'Đã tất toán':'Chờ duyệt' }} · Chênh lệch {{ $money(json_decode($latest->details,true)['difference']) }} ₫
                @else Chưa tất toán @endif
                @if($charge && $charge['month']!==$ym)
                    <a href="{{ $url($tab,['ym'=>$charge['month']]) }}">Bổ sung {{ $charge['month'] }}</a>
                @elseif($canWrite && $latest->posted_at && ($charge || ($fx && $root===$latest)))
                    <form class="tools mt-2" method="post" action="{{ $endpoint }}">
                        @csrf
                        <input type="hidden" name="branch" value="{{ $branch }}"><input type="hidden" name="ym" value="{{ $ym }}">
                        <input type="hidden" name="type" value="{{ $tab }}"><input type="hidden" name="code" value="{{ $code }}">
                        @if($fx)
                            <label>Ngày chi / thu<input class="form-control" type="date" name="date" min="{{ max($start,$root->date) }}" max="{{ $end }}" required></label>
                            <label>Tỷ giá tất toán<input class="form-control" name="rate" type="number" step="0.000001" min="0.000001" required></label>
                            <button class="vbtn" name="step" value="settle">Lập tất toán</button>
                        @else
                            <input type="hidden" name="confirm" value="1">
                            <button class="vbtn" name="step" value="charge">Phân bổ {{ $money($charge['amount']) }} ₫</button>
                        @endif
                    </form>
                @endif
            </td>
            <td><details><summary>{{ $rows->count() }} phiếu · {{ $latest->posted_at?'Đã ghi':'Chờ duyệt' }}</summary>
                @foreach($rows as $doc)<div><a href="{{ $url('journal',['ym'=>substr($doc->date,0,7),'q'=>$doc->reference]) }}">{{ $doc->reference }}</a> · {{ $money($doc->amount) }}</div>@endforeach
            </details></td>
        </tr>
    @empty
        <tr><td colspan="6" class="empty">Chưa có hồ sơ đến hết tháng {{ $ym }}.</td></tr>
    @endforelse
    </tbody>
</table></div></div>
