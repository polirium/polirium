@php
    $groups = [
        'Bắt đầu' => ['guide'=>'help','company'=>'building','einvoice'=>'receipt'],
        'Điều hành' => ['home'=>'layout-dashboard','review'=>'checks','journal'=>'book'],
        'Bán hàng' => ['sale'=>'shopping-cart','sale_return'=>'receipt-refund'],
        'Mua hàng' => ['purchase'=>'truck','purchase_return'=>'truck-return'],
        'Kho hàng' => ['inventory'=>'package','cogs'=>'calculator','restore'=>'arrow-back-up'],
        'Tài sản và sản xuất' => ['assets'=>'building','tools'=>'tools','costing'=>'calculator'],
        'Tiền và công nợ' => ['cash'=>'wallet','forex'=>'arrows-exchange','debts'=>'users','match'=>'arrows-exchange'],
        'Thuế thu nhập' => ['annual'=>'file-text'],
        'Sổ và báo cáo' => ['accounts'=>'books','balance'=>'scale','finance'=>'chart-bar','position'=>'chart-pie','household'=>'building-store','tax'=>'receipt','taxbook'=>'list-details'],
        'Cuối kỳ' => ['closing'=>'transfer','periods'=>'calendar'],
    ];
@endphp
<div class="dropdown no-print">
    <button type="button" class="btn dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Chuyển màn hình kế toán">
        {!! tabler_icon('layout-grid') !!} {{ $tabs[$tab] }}
    </button>
    <div class="dropdown-menu vn-sections" aria-label="Phân hệ kế toán">
        @foreach($groups as $title=>$links)
            @if(array_intersect_key($links,$tabs))
                <div class="dropdown-header">{{ $title }}</div>
                @foreach(array_intersect_key($links,$tabs) as $key=>$icon)
                    <a class="dropdown-item {{ $tab===$key?'active':'' }}" href="{{ $url($key) }}" @if($tab===$key) aria-current="page" @endif>
                        <span class="dropdown-item-icon">{!! tabler_icon($icon) !!}</span>{{ $tabs[$key] }}
                        @if($key==='review' && $pending)<span class="badge bg-blue-lt ms-auto">{{ $pending }}</span>@endif
                    </a>
                @endforeach
            @endif
        @endforeach
    </div>
</div>
<span class="d-none d-print-inline">{{ $tabs[$tab] }} · {{ $ym }}</span>
