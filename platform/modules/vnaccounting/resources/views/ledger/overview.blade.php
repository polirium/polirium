<div class="sheet pad">
    <div class="line"><h2>Lập phiếu nhanh</h2><a href="{{ $url('guide') }}">Xem ví dụ từng bước</a></div>
    @include('modules/vnaccounting::ledger.quick')
</div>
@php
    $days = (int) date('t', strtotime($ym.'-01'));
    $max = max(1, ...array_values(array_merge(array_column($series,'in'),array_column($series,'out'),[0])));
    $net = bcsub($cash['in'],$cash['out'],0);
@endphp
<div class="split">
    <div class="sheet pad">
        <div class="line"><h2>Dòng tiền tháng {{ $month }}</h2><a href="{{ $url('cash') }}">Xem sổ tiền ↗</a></div>
        <div class="line mt-3">
            <div><small>Biến động thuần</small><div class="vn-figure">{{ $money($net) }} ₫</div></div>
            <div><span class="positive">↙ Tiền vào</span><div class="h3 m-0">{{ $money($cash['in']) }}</div></div>
            <div><span class="negative">↗ Tiền ra</span><div class="h3 m-0">{{ $money($cash['out']) }}</div></div>
        </div>
        <div class="chart" role="img" aria-label="Tiền vào và tiền ra từng ngày">
            @for($day=1;$day<=$days;$day++)
                <div class="day" title="Ngày {{ $day }} · Vào {{ $money($series[$day]['in']??0) }} · Ra {{ $money($series[$day]['out']??0) }}">
                    @foreach(['in','out'] as $side)
                        @php($amount=$series[$day][$side]??0)
                        <i style="height:{{ $amount ? max(2,100*$amount/$max) : 0 }}%"></i>
                    @endforeach
                </div>
            @endfor
        </div>
        <div class="axis mt-1"><span>01/{{ $month }}</span><span>08</span><span>15</span><span>22</span><span>{{ $days }}</span></div>
        @if(!$series)<small>Chưa có phát sinh tiền trong tháng.</small>@endif
    </div>
    <div class="sheet pad">
        <div class="line mb-2"><h2>Công việc trong kỳ</h2><span class="pill positive">{{ $period->closed_at?'Đã khóa':'Đang mở' }}</span></div>
        @foreach([['checks','Chờ duyệt',$pending,$url('review')],['arrows-exchange','Lệch bán hàng',$counts['sale'],$url('match')],['package','Lệch nhập hàng',$counts['purchase'],$url('match',['source'=>'purchase'])],['book','Đã ghi sổ',$postedCount,$url('journal',['status'=>'posted'])]] as [$icon,$label,$count,$link])
            <a class="task" href="{{ $link }}">{!! tabler_icon($icon) !!} {{ $label }} <strong>{{ $count??'—' }}</strong> {!! tabler_icon('chevron-right') !!}</a>
        @endforeach
    </div>
</div>
<div class="sheet pad line">
    @foreach(array_diff_key($kinds,['closing'=>true]) as $key=>$name)
        <a href="{{ $url('journal',['kind'=>$key,'status'=>'posted']) }}"><small>{{ $name }}</small><div class="h3 m-0">{{ $money($totals[$key]??0) }}</div></a>
    @endforeach
</div>
