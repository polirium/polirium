@php
    $groups = [
        'Điều hành' => ['home'=>'layout-dashboard','review'=>'checks','journal'=>'book'],
        'Bán hàng' => ['sale'=>'shopping-cart','sale_return'=>'receipt-refund'],
        'Mua hàng' => ['purchase'=>'truck','purchase_return'=>'truck-return'],
        'Kho hàng' => ['inventory'=>'package','cogs'=>'calculator','restore'=>'arrow-back-up'],
        'Tiền và công nợ' => ['cash'=>'wallet','debts'=>'users','match'=>'arrows-exchange'],
        'Sổ và báo cáo' => ['accounts'=>'books','balance'=>'scale','finance'=>'chart-bar','position'=>'chart-pie','household'=>'building-store','tax'=>'receipt','taxbook'=>'list-details'],
        'Cuối kỳ' => ['closing'=>'transfer','periods'=>'calendar'],
    ];
@endphp
<aside class="vn-menu no-print">
    <details open>
        <summary>Phân hệ kế toán <span>{{ $tabs[$tab] }}</span></summary>
        <nav aria-label="Menu kế toán">
            @foreach($groups as $title=>$links)
                @if(array_intersect_key($links,$tabs))
                    <div class="vn-group">{{ $title }}</div>
                    @foreach(array_intersect_key($links,$tabs) as $key=>$icon)
                        <a href="{{ $url($key) }}" @if($tab===$key) aria-current="page" @endif>
                            {!! tabler_icon($icon) !!} {{ $tabs[$key] }}
                            @if($key==='review' && $pending)<b>{{ $pending }}</b>@endif
                        </a>
                    @endforeach
                @endif
            @endforeach
        </nav>
    </details>
</aside>
<script>
    (() => {
        const menu = document.querySelector('.vn-menu details');
        const small = matchMedia('(max-width: 960px)');
        const fit = () => { menu.open = !small.matches; };
        fit();
        small.addEventListener('change', fit);
        const nav = menu.querySelector('nav');
        const current = nav.querySelector('[aria-current]');
        if (current && current.offsetTop > nav.clientHeight - 48) nav.scrollTop = current.offsetTop - nav.clientHeight / 2;
    })();
</script>
<style>
.vnl .vn-workspace{display:grid;grid-template-columns:222px minmax(0,1fr);gap:22px;align-items:start;margin-top:20px}
.vnl .vn-menu{position:sticky;top:76px;border:1px solid var(--line);background:var(--paper);border-radius:12px;padding:8px}
.vnl .vn-menu summary{display:none;cursor:pointer;padding:8px;font-weight:600}
.vnl .vn-menu summary span{color:var(--blue);float:right}
.vnl .vn-menu nav{position:relative;max-height:calc(100dvh - 110px);overflow:auto;scrollbar-width:thin}
.vnl .vn-group{font-size:11px;font-weight:700;letter-spacing:.07em;text-transform:uppercase;color:var(--dim);padding:16px 10px 5px}
.vnl .vn-menu a{display:flex;align-items:center;gap:9px;padding:9px 10px;color:var(--ink);font-size:13px;line-height:1.4;border-radius:7px;font-weight:500}
.vnl .vn-menu a:hover,.vnl .vn-menu [aria-current]{text-decoration:none;color:var(--blue);background:color-mix(in srgb,var(--blue) 10%,transparent)}
.vnl .vn-menu [aria-current]{font-weight:700;box-shadow:inset 3px 0 var(--blue)}
.vnl .vn-menu b{margin-left:auto;background:#2056c8;color:white;border-radius:20px;font-size:11px;padding:1px 7px}
.vnl .vn-menu svg{width:17px;height:17px;flex:none}
.vnl .vn-content{min-width:0}
.vnl .vn-content>.line:first-child{margin:4px 0 16px}
.vnl .vn-content h2{line-height:1.4}
.vnl .vn-content .vn-tax{width:128px;text-align:right;min-height:30px;padding:4px 8px}
@media(max-width:960px){.vnl .vn-workspace{display:block}.vnl .vn-menu{position:static;margin-bottom:14px}.vnl .vn-menu summary{display:list-item}.vnl .vn-menu nav{max-height:55vh}}
@media print{.vnl .vn-workspace{display:block}}
</style>
