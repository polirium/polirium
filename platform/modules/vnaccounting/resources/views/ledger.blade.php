<x-ui.layouts::app>
@include('modules/vnaccounting::ledger.styles')
@php
    $money = fn ($value) => preg_replace('/\B(?=(\d{3})+(?!\d))/', '.', (string) $value);
    $year = substr($ym, 0, 4);
    $month = (int) substr($ym, 5);
    $url = fn ($section, $params = []) => route('vnaccounting.ledger', $params + ['ym'=>$ym,'tab'=>$section]);
    $store = route('vnaccounting.ledger.store');
    $tab = $tab ?? 'home';
    $pdfUrl = fn($report,$params=[]) => route('vnaccounting.ledger.pdf',$params+['ym'=>$ym,'branch'=>$branch,'report'=>$report]);
@endphp
<section class="vnl">
    <header class="line mb-3">
        <div class="tools">
            @if($book)
                @include('modules/vnaccounting::ledger.navigation')
            @endif
            <span class="text-secondary">{{ $book->entity ?? 'Chi nhánh #'.$branch }} @if($book) · {{ $book->regime }} @endif · VND</span>
            @if($book)
                <span class="badge {{ $period->closed_at?'bg-secondary-lt':'bg-green-lt' }}">{{ $period->closed_at?'Đã khóa':'Đang mở' }}</span>
            @endif
        </div>
        <div class="tools no-print">
            <form method="get" class="tools">
                <input type="hidden" name="tab" value="{{ $tab }}">
                <input class="form-control w-auto" aria-label="Tháng kế toán" type="month" name="ym" min="2026-01" max="2099-12" value="{{ $ym }}" required onchange="this.form.requestSubmit()">
                <noscript><button>Xem</button></noscript>
            </form>
            @if ($book)
                @if($tab!=='guide')<a class="btn" href="{{ $url('guide') }}">{!! tabler_icon('help') !!} Hướng dẫn</a>@endif
                @can('vnaccounting.ledger.export')
                    @if(in_array($tab,['home','journal','accounts','cash','balance','position','finance','household','taxbook','tax']))
                        <a class="btn" target="_blank" rel="noopener" href="{{ $pdfUrl($tab==='tax'?'taxbook':$tab,['account'=>$account]) }}">{!! tabler_icon('printer') !!} {{ $tab==='accounts'&&!$account?'In cân đối':($tab==='journal'?'In cả kỳ':'In PDF') }}</a>
                    @endif
                    @unless(in_array($tab,['home','guide','company','einvoice','annual']))
                    @if(in_array($tab,['inventory','finance','position','household','taxbook']))
                        <a class="btn" href="{{ route('vnaccounting.ledger.export',['ym'=>$ym,'report'=>$tab]) }}">{!! tabler_icon('download') !!} Xuất toàn kỳ CSV</a>
                    @else
                    <a class="btn" href="{{ route('vnaccounting.ledger.export',['ym'=>$ym]) }}">{!! tabler_icon('download') !!} Nhật ký CSV</a>
                    @endif
                    @endunless
                @endcan
                @can('vnaccounting.ledger.create')
                    @unless($period->closed_at)
                        <button class="btn btn-primary" data-open="new">{!! tabler_icon('plus') !!} Lập chứng từ</button>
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
                @can('vnaccounting.ledger.manage')
                    <form method="post" action="{{ route('vnaccounting.ledger.store') }}" class="row g-2 align-items-end">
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
        @if($period->closed_at)
            <div class="notice">Đã khóa tháng {{ $month }}/{{ $year }} · {{ $period->closed_at }}</div>
        @endif
        @if($tab==='home')
            @include('modules/vnaccounting::ledger.overview')
        @endif
        @if(!empty($due) && in_array($tab,['periods','closing']))
            <div class="notice">Còn khoản chưa phân bổ.
                @foreach($due as $group=>$charges)<a href="{{ $url($group) }}">{{ $tabs[$group] }} ({{ count($charges) }})</a> @endforeach
            </div>
        @endif
        @if(isset($operations))
            @include('modules/vnaccounting::ledger.operations')
        @elseif($tab==='annual')
            @include('modules/vnaccounting::ledger.annual')
        @elseif(in_array($tab,['home','journal','review']))
            @include('modules/vnaccounting::ledger.journal')
        @elseif(in_array($tab,['guide','company','einvoice']))
            @include('modules/vnaccounting::ledger.assistant')
        @elseif(isset($types[$tab]) || $tab==='inventory')
            @include('modules/vnaccounting::ledger.sources')
        @elseif(in_array($tab,['finance','position','closing','household','taxbook']))
            @include('modules/vnaccounting::ledger.statements')
        @elseif($tab==='balance')
            @include('modules/vnaccounting::ledger.balances')
        @elseif($tab==='match')
            @include('modules/vnaccounting::ledger.match')
        @else
            @include('modules/vnaccounting::ledger.reports')
        @endif
        <footer class="line muted">
            <span>Sổ nội bộ · Chi nhánh #{{ $branch }} · Tháng {{ $month }}/{{ $year }} · Chưa dùng thay báo cáo pháp định</span>
            <a href="{{ $url('company') }}">Hồ sơ đơn vị</a>
        </footer>
        @can('vnaccounting.ledger.create')
            @unless($period->closed_at)
                @include('modules/vnaccounting::ledger.editor')
            @endunless
        @endcan
    @endunless
</section>
</x-ui.layouts::app>
