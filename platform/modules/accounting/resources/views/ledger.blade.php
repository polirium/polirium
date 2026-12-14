<x-ui.layouts::app>
    @php
        $money = fn ($value) => preg_replace('/\B(?=(\d{3})+(?!\d))/', '.', (string) $value);
        $year = substr($ym, 0, 4);
    @endphp
    <div class="container-xl py-3">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
            <div>
                <div class="subheader">Chi nhánh #{{ $branch }} · VND · Sổ nội bộ</div>
                <h2 class="mb-0">{{ $book->entity ?? 'Sổ kế toán Việt Nam' }}</h2>
                @if ($book)
                    {{ $regimes[$book->regime] }}
                    <span class="badge bg-blue-lt">{{ $period->closed_at ? 'Đã khóa' : 'Đang mở' }}</span>
                @endif
            </div>
            <form method="get" class="d-flex gap-2">
                <input class="form-control" aria-label="Tháng kế toán" type="month" name="ym" min="2026-01" max="2099-12" value="{{ $ym }}" required>
                <button class="btn btn-primary">Xem kỳ</button>
            </form>
        </div>
        @foreach ($errors->all() as $error)
            <div class="alert alert-danger">{{ $error }}</div>
        @endforeach
        @if (session('ledger_ok'))
            <div class="alert alert-success">{{ session('ledger_ok') }}</div>
        @endif
        @unless ($book)
            <div class="card card-body">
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
            <div class="row g-2 mb-3">
                @foreach ($kinds as $code => $label)
                    <div class="col"><div class="card card-body">
                        <div class="subheader">{{ $label }}</div>
                        <div class="h2 mb-0">{{ $money($totals[$code] ?? 0) }}</div>
                    </div></div>
                @endforeach
            </div>
            <p class="text-secondary">Phát sinh đã duyệt sau điều chỉnh. Bán hàng tính theo số cần trả trên hóa đơn, có thể bao gồm thuế. Chưa dùng để khai thuế hoặc lập báo cáo tài chính.</p>
            <div class="card mb-3">
                <div class="card-header"><h3 class="card-title">Đối chiếu bán hàng · {{ $differences?->total() ?? 'Chưa kết nối' }} chênh lệch</h3></div>
                <div class="card-body">
                    Hóa đơn hoàn thành có số cần trả dương, theo ngày tạo. Bản nháp chưa được tính.
                    @if ($differences && $differences->count())
                        <div class="table-responsive"><table class="table">
                            <thead><tr><th>ID</th><th>Hóa đơn</th><th>Ngày</th><th>Cần trả</th><th>Đã ghi</th></tr></thead>
                            <tbody>
                            @foreach ($differences as $sale)
                                <tr><td>{{ $sale->id }}</td><td>{{ $sale->code }}</td><td>{{ substr($sale->sold, 0, 10) }}</td>
                                    <td>{{ $sale->value === null ? 'Cần kiểm tra nguồn' : $money($sale->value) }}</td>
                                    <td>{{ $sale->recorded === null ? 'Chưa ghi' : $money($sale->recorded) }}
                                        @can('accountings.ledger.create')
                                            @if (!$period->closed_at && $sale->recorded === null)
                                                <a class="btn btn-sm btn-outline-primary ms-2"
                                                   href="{{ route('accountings.ledger', ['ym' => $ym, 'sales' => $differences->currentPage(), 'sale' => $sale->id]) }}#draft">Điền phiếu</a>
                                            @endif
                                        @endcan
                                    </td></tr>
                            @endforeach
                            </tbody>
                        </table></div>
                        {{ $differences->links() }}
                    @endif
                </div>
            </div>
            @if (!$period->closed_at)
                @can('accountings.ledger.create')
                    @php
                        $source = $differences?->getCollection()->firstWhere('id', request()->integer('sale'));
                    @endphp
                    <form id="draft" method="post" action="{{ route('accountings.ledger.store') }}" class="card card-body mb-3">
                        @csrf
                        <input type="hidden" name="branch" value="{{ $branch }}">
                        <input type="hidden" name="ym" value="{{ $ym }}">
                        <h3>Lập chứng từ</h3>
                        <div class="row g-2">
                            <label class="col-md-3">Số chứng từ<input class="form-control" name="reference" required maxlength="64" value="{{ old('reference') }}"></label>
                            <label class="col-md-3">Ngày ghi sổ<input type="date" name="date" class="form-control" required value="{{ old('date', $source ? substr($source->sold, 0, 10) : (now()->format('Y-m') === $ym ? now()->toDateString() : $ym.'-01')) }}"></label>
                            <label class="col-md-6">Diễn giải hoặc lý do đảo<input class="form-control" name="description" required maxlength="255" value="{{ old('description') }}"></label>
                            <label class="col-md-3">Nghiệp vụ<select name="kind" class="form-select">
                                @foreach ($kinds as $code => $name)
                                    <option value="{{ $code }}" @selected(old('kind', $source ? 'sale' : 'receipt') === $code)>{{ $name }}</option>
                                @endforeach
                            </select></label>
                            <label class="col-md-3">Số tiền (VND)<input class="form-control" name="amount" inputmode="numeric" value="{{ old('amount', $source?->value) }}"></label>
                            <label class="col-md-2">ID hóa đơn bán<input class="form-control" name="sale_id" type="number" min="1" value="{{ old('sale_id', $source?->id) }}"></label>
                            @if ($book->regime !== 'TT152')
                                <label class="col-md-2">TK Nợ<input class="form-control" name="debit" value="{{ old('debit') }}"></label>
                                <label class="col-md-2">TK Có<input class="form-control" name="credit" value="{{ old('credit') }}"></label>
                            @endif
                        </div>
                        <div class="mt-3"><button class="btn btn-primary" name="action" value="draft">Lưu chờ duyệt</button></div>
                        <details class="mt-3">
                            <summary>Đảo toàn bộ chứng từ đã ghi trong năm</summary>
                            <p class="mt-2">Chỉ dùng số chứng từ mới, ngày, lý do và ID gốc. Số tiền và tài khoản lấy từ chứng từ gốc.</p>
                            <div class="d-flex gap-2"><input class="form-control w-auto" name="entry" type="number" min="1" placeholder="ID chứng từ gốc">
                                <button name="action" value="reverse" class="btn btn-outline-danger">Lập bản đảo chờ duyệt</button></div>
                        </details>
                    </form>
                @endcan
            @endif
            <div class="card mb-3">
                <div class="card-header">
                    <h3 class="card-title">Nhật ký · {{ $pending }} chờ duyệt</h3>
                    @can('accountings.ledger.export')
                        <a class="btn btn-outline-primary ms-auto" href="{{ route('accountings.ledger.export', ['ym' => $ym]) }}">Xuất CSV đã ghi</a>
                    @endcan
                </div>
                <div class="table-responsive">
                    <table class="table table-vcenter">
                        <thead><tr><th>Chứng từ</th><th>Diễn giải</th><th>Nợ / Có</th><th class="text-end">VND</th><th>Trạng thái</th></tr></thead>
                        <tbody>
                        @forelse ($entries as $entry)
                            <tr>
                                <td>#{{ $entry->id }} · {{ $entry->reference }}<br>{{ $entry->date }}</td>
                                <td>{{ $kinds[$entry->kind] }} {{ $entry->sale_code }}
                                    @if ($entry->reversal_of) · Đảo #{{ $entry->reversal_of }} @endif
                                    <br>{{ $entry->description }}
                                    <div class="text-secondary">Lập bởi #{{ $entry->created_by }} · {{ $entry->created_at }}</div>
                                </td>
                                <td>{{ $entry->debit ? $entry->debit.' / '.$entry->credit : '—' }}</td>
                                <td class="text-end">{{ $entry->reversal_of ? '−' : '' }}{{ $money($entry->amount) }}</td>
                                <td>
                                    @if ($entry->posted_at)
                                        Đã ghi · #{{ $entry->posted_by }}<br>{{ $entry->posted_at }}
                                    @elseif ($entry->discarded_at)
                                        Đã loại · #{{ $entry->discarded_by }}<br>{{ $entry->discarded_at }}
                                    @else
                                        Chờ duyệt
                                        @can('accountings.ledger.post')
                                            <form method="post" action="{{ route('accountings.ledger.store') }}">
                                                @csrf
                                                <input type="hidden" name="branch" value="{{ $branch }}">
                                                <input type="hidden" name="ym" value="{{ $ym }}">
                                                <input type="hidden" name="entry" value="{{ $entry->id }}">
                                                @if ($entry->created_by != auth()->id())
                                                    <button class="btn btn-sm btn-success" name="action" value="post">Ghi sổ</button>
                                                @endif
                                                <button class="btn btn-sm btn-outline-danger" name="action" value="discard">Loại nháp</button>
                                            </form>
                                        @endcan
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center text-secondary py-4">Chưa có chứng từ trong tháng</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
                {{ $entries->links() }}
            </div>
            @if ($balances)
                <div class="card mb-3">
                    <div class="card-header"><h3 class="card-title">Phát sinh tài khoản trong tháng</h3></div>
                    <table class="table">
                        <thead><tr><th>Tài khoản</th><th>Nợ</th><th>Có</th></tr></thead>
                        <tbody>
                        @foreach ($balances as $account => $amounts)
                            <tr><td>{{ $account }}</td><td>{{ $money($amounts['debit'] ?? 0) }}</td><td>{{ $money($amounts['credit'] ?? 0) }}</td></tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            @if ($period->closed_at)
                Khóa bởi #{{ $period->closed_by }} · {{ $period->closed_at }}
            @else
                @can('accountings.ledger.close')
                    <form method="post" action="{{ route('accountings.ledger.store') }}" class="card card-body">
                        @csrf
                        <input type="hidden" name="branch" value="{{ $branch }}">
                        <input type="hidden" name="ym" value="{{ $ym }}">
                        <label><input type="checkbox" name="confirm" required> Đã kiểm tra số liệu và đồng ý khóa vĩnh viễn tháng {{ $ym }} trên sổ này. Khóa sổ không ngăn sửa chứng từ nguồn.</label>
                        <div class="mt-2"><button class="btn btn-danger" name="action" value="close" @disabled($pending || !$differences || $differences->total())>Khóa tháng</button></div>
                    </form>
                @endcan
            @endif
        @endunless
    </div>
</x-ui.layouts::app>
