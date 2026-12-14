<x-ui.layouts::app>
@include('modules/accounting::ledger.styles')
@php
    $money = fn ($value) => preg_replace('/\B(?=(\d{3})+(?!\d))/', '.', (string) $value);
    $year = substr($ym, 0, 4);
    $month = (int) substr($ym, 5);
    $url = fn ($section, $params = []) => route('accountings.ledger', $params + ['ym'=>$ym,'tab'=>$section]);
    $store = route('accountings.ledger.store');
    $tab = $tab ?? 'home';
@endphp
<section class="vnl">
    <header class="line">
        <div class="tools">
            <span class="bookicon">{!! tabler_icon('book-2') !!}</span>
            <div><h1>Sổ kế toán Việt Nam</h1>
                <small>{{ $book->entity ?? 'Chi nhánh #'.$branch }} @if($book) · {{ $book->regime }} @endif · VND</small>
            </div>
        </div>
        <div class="tools no-print">
            <form method="get" class="tools">
                <input type="hidden" name="tab" value="{{ $tab }}">
                <input aria-label="Tháng kế toán" type="month" name="ym" min="2026-01" max="2099-12" value="{{ $ym }}" required onchange="this.form.requestSubmit()">
                <noscript><button>Xem</button></noscript>
            </form>
            @if ($book)
                @can('accountings.ledger.export')
                    @if(in_array($tab,['inventory','finance','position','household','taxbook']))
                        <a class="vbtn" href="{{ route('accountings.ledger.export',['ym'=>$ym,'report'=>$tab]) }}">{!! tabler_icon('download') !!} Xuất toàn kỳ CSV</a>
                    @else
                    <a class="vbtn" href="{{ route('accountings.ledger.export',['ym'=>$ym]) }}">{!! tabler_icon('download') !!} Nhật ký CSV</a>
                    @endif
                @endcan
                @can('accountings.ledger.create')
                    @unless($period->closed_at)
                        <button class="vbtn primary" data-open="new">{!! tabler_icon('plus') !!} Lập chứng từ</button>
                    @endunless
                @endcan
            @endif
        </div>
    </header>
        @foreach ($errors->all() as $error)
            <div class="alert alert-danger">{{ $error }}</div>
        @endforeach
        @if (session('ledger_ok'))
            <div class="alert alert-success">{{ session('ledger_ok') }}</div>
        @endif
        @unless ($book)
            <div class="sheet pad mt-4">
                <h3>Chưa mở sổ năm {{ $year }}</h3>
                <p>Mỗi chi nhánh mở một sổ theo năm dương lịch. Xác nhận chế độ với kế toán trước khi mở. Sổ này chưa thay thế biểu mẫu pháp định.</p>
                @can('accountings.ledger.manage')
                    <form method="post" action="{{ route('accountings.ledger.store') }}" class="row g-2 align-items-end">
                        @csrf
                        <input type="hidden" name="branch" value="{{ $branch }}">
                        <input type="hidden" name="ym" value="{{ $ym }}">
                        <label class="col-md-5">Tên đơn vị<input name="entity" class="form-control" required maxlength="180" value="{{ old('entity') }}"></label>
                        <label class="col-md-5">Chế độ kế toán
                            <select name="regime" class="form-select" required>
                                <option value="">Chọn chế độ</option>
                                @foreach ($regimes as $code => $name)
                                    <option value="{{ $code }}">{{ $name }}</option>
                                @endforeach
                            </select>
                        </label>
                        <div class="col-md-2"><button class="btn btn-primary" name="action" value="open">Mở sổ năm</button></div>
                    </form>
                @endcan
            </div>

    @else
        <div class="vn-workspace">
        @include('modules/accounting::ledger.navigation')
        <div class="vn-content">
        <div class="line"><h2>{{ $tabs[$tab] }}</h2><small>{{ $period->closed_at?'Đã khóa':'Đang mở' }} · {{ $ym }} · VND</small></div>
        @if($period->closed_at)
            <div class="notice">Đã khóa tháng {{ $month }}/{{ $year }} · {{ $period->closed_at }}</div>
        @endif
        @if($tab==='home')
            @include('modules/accounting::ledger.overview')
        @endif
        @if(in_array($tab,['home','journal','review']))
            @include('modules/accounting::ledger.journal')
        @elseif(isset($types[$tab]) || $tab==='inventory')
            @include('modules/accounting::ledger.sources')
        @elseif(in_array($tab,['finance','position','closing','household','taxbook']))
            @include('modules/accounting::ledger.statements')
        @elseif($tab==='balance')
            @include('modules/accounting::ledger.balances')
        @elseif($tab==='match')
            @include('modules/accounting::ledger.match')
        @else
            @include('modules/accounting::ledger.reports')
        @endif
        <footer class="line muted">
            <span>Sổ nội bộ · Chi nhánh #{{ $branch }} · Tháng {{ $month }}/{{ $year }} · Chưa dùng thay báo cáo pháp định</span>
            @can('accountings.ledger.export')
                <button class="vbtn" onclick="window.print()">{!! tabler_icon('printer') !!} In trang này</button>
            @endcan
        </footer>
        </div></div>
        @can('accountings.ledger.create')
            @unless($period->closed_at)
                @include('modules/accounting::ledger.editor')
            @endunless
        @endcan
    @endunless
</section>
</x-ui.layouts::app>
