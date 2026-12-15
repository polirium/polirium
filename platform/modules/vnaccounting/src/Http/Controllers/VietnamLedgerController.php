<?php

namespace Polirium\Modules\VnAccounting\Http\Controllers;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Polirium\Modules\VnAccounting\Services\JournalReport;
use Polirium\Modules\VnAccounting\Services\OpeningBalances;
use Polirium\Modules\VnAccounting\Services\VietnamLedger;

use Polirium\Modules\VnAccounting\Services\BookStatements;
use Polirium\Modules\VnAccounting\Services\InventoryReview;
use Polirium\Modules\VnAccounting\Services\Operations;
use Polirium\Modules\VnAccounting\Services\AnnualTax;
use Polirium\Modules\VnAccounting\Services\InvoiceDraft;
use Polirium\Modules\VnAccounting\Services\JournalAutomation;

final class VietnamLedgerController
{
    public function __construct(private VietnamLedger $ledger)
    {
    }

    private function branch(): int
    {
        $branch = user_branch();
        abort_unless($branch, 403, 'Chọn chi nhánh trước khi mở sổ.');
        $user = auth()->user();
        abort_unless($user->super_admin || $user->branches()->wherePivot('branch_id', $branch)->exists(), 403);

        return $branch;
    }

    public function section(Request $request, string $section)
    {
        $request->validate(['ym' => 'sometimes|date_format:Y-m|after_or_equal:2026-01|before:2100-01']);
        $ym = $request->input('ym', now()->format('Y-m'));
        $book = $this->ledger->book($this->branch(), (int) substr($ym, 0, 4));
        if ($book?->regime === 'TT152' && isset(Operations::TABS[$section])) {
            return redirect()->route('vnaccounting.ledger',['ym'=>$ym])->withErrors(['ledger'=>'Nghiệp vụ này cần sổ doanh nghiệp.']);
        }
        if ($book?->regime === 'TT152' && in_array($section, ['accounts', 'finance'], true)) {
            $section = 'household';
        }

        return redirect()->route('vnaccounting.ledger', ['ym' => $ym, 'tab' => $section]);
    }

    private const PROVIDERS = ['viettel' => 'Viettel S-Invoice', 'misa' => 'MISA meInvoice'];

    public function provider()
    {
        $branch = $this->branch();
        $settings = DB::table('vn_invoice_settings')->where('branch_id', $branch)->first();
        $hasSecret = ! empty($settings?->credential);
        if ($settings) {
            unset($settings->credential);
        }
        page_title()->setTitle('Nhà cung cấp hóa đơn điện tử');

        return view('modules/vnaccounting::ledger.provider', compact('branch', 'settings', 'hasSecret') + ['providers' => self::PROVIDERS]);
    }

    public function saveProvider(Request $request)
    {
        $branch = $this->branch();
        $secret = $request->post('credential');
        $request->request->remove('credential');
        $request->query->remove('credential');
        $request->json()->remove('credential');
        $input = $request->validate([
            'branch' => 'required|integer', 'provider' => ['required', 'string', Rule::in(array_keys(self::PROVIDERS))],
            'environment' => 'required|in:sandbox,live',
            'tax_id' => ['required', 'string', 'max:30', 'regex:/^[A-Za-z0-9-]+$/D'],
            'template' => 'required|string|max:60', 'series' => 'required|string|max:30',
            'account' => 'required|string|max:150', 'clear' => 'sometimes|accepted',
        ]);
        abort_unless($branch === (int) $input['branch'], 409);
        if ($secret !== null && (! is_string($secret) || strlen($secret) > 4096 || isset($input['clear']))) {
            return back()->withErrors(['credential' => 'Kiểm tra khóa truy cập. Không nhập khóa mới khi chọn xóa khóa.'])->withInput($input);
        }
        DB::transaction(function () use ($input, $secret, $branch, $request) {
            $query = DB::table('vn_invoice_settings')->where('branch_id', $branch);
            $old = $query->lockForUpdate()->first();
            $same = $old && $old->provider === $input['provider'] && $old->environment === $input['environment']
                && $old->tax_id === $input['tax_id'] && $old->account === $input['account'];
            $credential = $same && ! isset($input['clear']) ? $old->credential : null;
            if (is_string($secret) && $secret !== '') {
                $credential = \Illuminate\Support\Facades\Crypt::encryptString($secret);
            }
            unset($input['clear'], $input['branch']);
            DB::table('vn_invoice_settings')->updateOrInsert(['branch_id' => $branch], $input + [
                'credential' => $credential, 'updated_by' => $request->user()->getAuthIdentifier(), 'updated_at' => now(),
            ]);
        });

        return redirect()->route('vnaccounting.provider')->with('provider_ok', 'Đã lưu cấu hình. Chưa xác thực hoặc phát hành hóa đơn.');
    }

    private function hasInvoiceSources(): bool
    {
        foreach (['product_payments','product_payment_products','customers','products'] as $table) {
            if (!\Illuminate\Support\Facades\Schema::hasTable($table)) {
                return false;
            }
        }

        return true;
    }

    public function index(Request $request)
    {
        $request->validate(['ym' => ['sometimes', 'date_format:Y-m', 'after_or_equal:2026-01', 'before:2100-01']]);
        $ym = $request->input('ym', now()->format('Y-m'));
        $branch = $this->branch();
        $book = $this->ledger->book($branch, (int) substr($ym, 0, 4));
        $regimes = VietnamLedger::REGIMES;
        $kinds = VietnamLedger::KINDS;
        $data = compact('book', 'branch', 'ym', 'regimes', 'kinds');
        page_title()->setTitle('Sổ kế toán Việt Nam');
        if (! $book) {
            return view('modules/vnaccounting::ledger', $data);
        }

        $period = $this->ledger->period($book, (int) substr($ym, 5))->firstOrFail();
        $rows = $this->ledger->entries($period->id);
        $request->validate([
            'q' => 'nullable|string|max:100', 'account' => ['nullable', 'string', 'regex:/^[0-9]{3,16}$/D'],
            'kind' => ['nullable', Rule::in(array_keys($kinds))], 'status' => 'nullable|in:pending,posted,discarded',
            'tab' => 'nullable|string|max:24', 'source' => 'nullable|in:sale,purchase',
        ]);
        $tabs = ['home' => 'Tổng quan', 'journal' => 'Nhật ký', 'match' => 'Đối chiếu', 'cash' => 'Sổ tiền', 'accounts' => 'Sổ cái', 'balance' => 'Cân đối', 'debts' => 'Công nợ', 'tax' => 'Thuế', 'periods' => 'Kỳ kế toán'];
        if ($book->regime === 'TT152') {
            unset($tabs['balance'],$tabs['accounts'], $tabs['debts'], $tabs['tax']);
        }
        $tabs += ['inventory' => 'Nhập xuất tồn', 'review' => 'Chờ duyệt'];
        if ($book->regime === 'TT152') {
            $tabs['household'] = 'Sổ hộ kinh doanh';
        } else {
            $tabs += ['finance' => 'Kết quả kinh doanh', 'position' => 'Tình hình tài chính', 'closing' => 'Kết chuyển', 'taxbook' => 'Chi tiết thuế'];
        }
        if ($book->regime!=='TT152' && \Illuminate\Support\Facades\Schema::hasTable('vn_operations')) {
            $tabs += Operations::TABS;
        }
        if (Gate::allows('hrm.salary') && class_exists(\Polirium\Modules\Hrm\Settlement::class) && \Illuminate\Support\Facades\Schema::hasTable('hr_runs')) {
            $tabs['annual'] = 'Quyết toán TNCN';
        }
        $tabs['guide'] = 'Hướng dẫn lập phiếu';
        $tabs['company'] = 'Hồ sơ đơn vị';
        if (Gate::allows('vnaccounting.invoices') && $this->hasInvoiceSources()) {
            $tabs['einvoice'] = 'Hóa đơn điện tử';
        }
        $data['profile'] = json_decode($book->profile ?? '{}', true);
        $types = JournalAutomation::sources($book);
        if (! Gate::allows('vnaccounting.cogs')) {
            unset($types['cogs'], $types['restore']);
        }
        $tabs += array_intersect_key($kinds, $types);
        $data['types'] = $types;
        $tab = array_key_exists($request->tab ?? '', $tabs) ? $request->tab : 'home';
        if ($tab === 'einvoice') {
            $config = DB::table('vn_invoice_settings')->where('branch_id', $branch)->first(['provider', 'environment']);
            $data['providerName'] = self::PROVIDERS[$config?->provider] ?? null;
            $data['draftEnabled'] = $config?->provider==='viettel' && $config->environment==='sandbox'
                && config('modules.vnaccounting.invoice.sandbox_origin') && \Illuminate\Support\Facades\Schema::hasTable('vn_invoice_attempts');
            $data['attempts'] = $data['draftEnabled'] ? DB::table('vn_invoice_attempts')->where('branch_id',$branch)->pluck('status','payment_id') : [];
            $data['providerEnvironment'] = $config?->environment;
            $data['invoiceRows'] = DB::table('product_payments as p')
                ->leftJoin('customers as c', function ($join) {
                    $join->on('c.id', '=', 'p.customer_id')->on('c.branch_id', '=', 'p.branch_id');
                })
                ->where('p.branch_id', $branch)->where('p.status', 'success')
                ->where('p.created_at', '>=', $ym . '-01')->where('p.created_at', '<', date('Y-m-d', strtotime($ym . '-01 +1 month')))
                ->select('p.id', 'p.code', 'p.value', 'p.created_at', 'c.name', 'c.company', 'c.vat', 'c.address')
                ->selectSub(DB::table('product_payment_products')->selectRaw('count(*)')->whereColumn('product_payment_id', 'p.id'), 'items')
                ->orderByDesc('p.id')->paginate(25)->withQueryString();
        }
        $account = in_array($tab, ['accounts', 'cash']) ? $request->input('account') : null;
        if ($tab === 'cash' && $account && ! in_array(substr($account, 0, 3), ['111', '112'])) {
            $account = null;
        }
        if (isset(Operations::TABS[$tab])) {
            $data['operations'] = Operations::records($book,$tab)->where('o.date','<=',date('Y-m-t',strtotime($ym.'-01')))->get()->groupBy('code');
        }
        if (in_array($tab,['assets','tools','closing','periods'])) {
            $data['due'] = \Illuminate\Support\Facades\Schema::hasTable('vn_operations') ? Operations::due($book,$ym) : [];
        }
        if ($tab==='annual') {
            $data['annual'] = AnnualTax::rows($branch,(int)substr($ym,0,4));
        }
        $period->month = (int) $period->month;
        $pending = (clone $rows)->whereNull('posted_at')->whereNull('discarded_at')->count();
        $posted = (clone $rows)->whereNotNull('posted_at');
        $postedCount = (clone $posted)->count();
        $totals = (clone $posted)->selectRaw('kind, SUM(CASE WHEN reversal_of IS NULL THEN amount ELSE -amount END) AS total')
            ->groupBy('kind')->pluck('total', 'kind');
        $counts = [];
        $source = $request->input('source') ?: 'sale';
        foreach (['sale', 'purchase'] as $type) {
            $diff = $this->ledger->differences($book, $period, $type === 'purchase');
            $counts[$type] = $diff?->count();
            if ($type === $source) {
                $differences = $diff?->paginate(15, ['*'], 'sales')->withQueryString();
            }
        }
        $counts['total'] = array_sum($counts);
        $waiting = (clone $rows)->whereNull('posted_at')->whereNull('discarded_at')->whereNotNull($source . '_id')->pluck('id', $source . '_id');
        if ($tab === 'review') {
            $rows->whereNull('posted_at')->whereNull('discarded_at');
        }
        if ($tab === 'journal') {
            if ($request->filled('q')) {
                $term = '%' . $request->input('q') . '%';
                $rows->where(fn ($q) => $q->where('reference', 'like', $term)->orWhere('description', 'like', $term)
                    ->orWhere('partner', 'like', $term)->orWhere('sale_code', 'like', $term)->orWhere('purchase_code', 'like', $term));
            }
            if ($request->filled('kind')) {
                $rows->where('kind', $request->kind);
            }
            match ($request->input('status')) {
                'pending' => $rows->whereNull('posted_at')->whereNull('discarded_at'),
                'posted' => $rows->whereNotNull('posted_at'),
                'discarded' => $rows->whereNotNull('discarded_at'),
                default => null,
            };
        }
        $entries = $rows->orderByDesc('date')->orderByDesc('id')->paginate($tab === 'home' ? 6 : 20)->withQueryString();
        $lines = DB::table('vn_entry_lines')->whereIn('entry_id', $entries->pluck('id'))->orderBy('id')->get()->groupBy('entry_id');
        $periods = DB::table('vn_periods')->where('book_id', $book->id)->orderBy('month')->get();
        $report = (new JournalReport($this->ledger))->forMonth($book, $period, $tab, $account);

        $statements = new BookStatements($this->ledger);
        if (in_array($tab, ['finance', 'household', 'taxbook'], true)) {
            $data += $statements->activity($book, $period);
        } elseif ($tab === 'position') {
            $data['position'] = BookStatements::position($report['positions']);
        } elseif ($tab === 'closing') {
            $data['plan'] = $statements->closing($book, $period);
            $data['activeClosing'] = $this->ledger->entries($period->id)->whereNotNull('source_key')->where('kind', 'closing')->first();
        } elseif (isset($types[$tab]) || $tab === 'inventory') {
            $items = $tab === 'inventory' ? (new InventoryReview())->rows($branch, $ym)
                : (new JournalAutomation($this->ledger))->preview($book, $period, $tab);
            $list = collect($items);
            $data['issues'] = $list->filter(fn ($r) => $r['issue'] ?? (bool) $r['error'])->count();
            $request->validate(['filter' => 'nullable|in:issues,new', 'page' => 'nullable|integer|min:1|max:1000000']);
            if ($request->filter === 'issues') {
                $list = $list->filter(fn ($r) => $r['issue'] ?? (bool) $r['error']);
            } elseif ($tab !== 'inventory' && $request->filter === 'new') {
                $list = $list->whereNull('entry');
            }
            if ($request->filled('q')) {
                $list = $list->filter(fn ($r) => str_contains(mb_strtolower($r['code'].' '.($r['name'] ?? $r['partner'] ?? '')), mb_strtolower($request->input('q'))));
            }
            $page = max(1, (int) $request->input('page'));
            $data['items'] = (new \Illuminate\Pagination\LengthAwarePaginator(
                $list->forPage($page, 30), $list->count(), 30, $page, ['path' => $request->url()]
            ))->withQueryString();
        }

        $batches=DB::table('vn_openings')->where('book_id', $book->id)->orderByDesc('id')->get();
        $openingPending=$batches->firstWhere('status', 'pending');
        $openingApproved=$batches->firstWhere('status', 'approved');
        $data += compact('openingPending', 'openingApproved', 'batches');
        if ($tab === 'balance') {
            [$trial,$sums]=OpeningBalances::trial($report['positions']);
            $data += compact('trial', 'sums');
        }

        $view = view('modules/vnaccounting::ledger', $data + $report + compact('entries', 'lines', 'period', 'periods', 'postedCount', 'pending', 'counts', 'source', 'waiting', 'differences', 'totals', 'tabs', 'tab', 'account'));

        return $tab==='annual' ? response($view)->header('Cache-Control','private, no-store') : $view;
    }

    public function opening(Request $request, OpeningBalances $service)
    {
        $input=$request->validate([
            'ym' => ['required', 'date_format:Y-m', 'after_or_equal:2026-01', 'before:2100-01'],
            'branch' => 'required|integer', 'operation' => 'required|in:submit,carry,approve,reject',
            'rows' => 'required_if:operation,submit|nullable|string|max:150000',
            'reason' => 'required_if:operation,submit|nullable|string|max:200',
            'batch' => 'required_if:operation,approve,reject|nullable|integer|min:1',
        ]);
        $action=$input['operation'];
        Gate::authorize(in_array($action, ['submit', 'carry'], true) ? 'vnaccounting.ledger.manage' : 'vnaccounting.ledger.post');
        $branch=$this->branch();
        abort_unless((int)$input['branch'] === $branch, 409);
        $book=$this->ledger->book($branch, (int)substr($input['ym'], 0, 4));
        abort_unless($book, 404);
        $service->change($book, (int)$request->user()->getAuthIdentifier(), $action, $input);

        return redirect()->route('vnaccounting.ledger', ['ym' => $input['ym'], 'tab' => 'balance'])->with('ledger_ok', match($action) {
            'approve' => 'Đã áp dụng số dư đầu năm.',
            'reject' => 'Đã loại đề nghị. Số dư đã duyệt được giữ nguyên.',
            default => 'Đã gửi bảng số dư chờ duyệt.',
        });
    }

    public function pdf(Request $request, \Polirium\Modules\VnAccounting\Services\LedgerPdf $pdf)
    {
        $input = $request->validate([
            'ym' => 'required|date_format:Y-m|after_or_equal:2026-01|before:2100-01',
            'report' => 'required|string|max:24', 'entry' => 'nullable|integer|min:1',
            'account' => ['nullable', 'string', 'regex:/^[1-9][0-9]{2,15}$/D'],
            'branch' => 'required|integer',
        ]);
        $branch = $this->branch();
        abort_unless($branch === (int) $input['branch'], 409);
        $book = $this->ledger->book($branch, (int) substr($input['ym'], 0, 4));
        abort_unless($book, 404);
        $period = $this->ledger->period($book, (int) substr($input['ym'], 5))->firstOrFail();

        return $pdf->render($book, $period, $input['report'], $input['entry'] ?? null, $input['account'] ?? null);
    }

    public function company(Request $request)
    {
        Gate::authorize('vnaccounting.ledger.manage');
        $input = $request->validate([
            'ym' => 'required|date_format:Y-m|after_or_equal:2026-01|before:2100-01',
            'branch' => 'required|integer', 'address' => 'required|string|max:255',
            'tax_id' => 'required|string|max:30', 'phone' => 'nullable|string|max:30',
            'email' => 'nullable|email|max:150', 'director' => 'nullable|string|max:100',
            'accountant' => 'nullable|string|max:100', 'bank' => 'nullable|string|max:150',
            'bank_account' => 'nullable|string|max:50', 'industry' => 'nullable|string|max:150',
        ]);
        $branch = $this->branch();
        abort_unless($branch === (int) $input['branch'], 409);
        $book = $this->ledger->book($branch, (int) substr($input['ym'], 0, 4));
        abort_unless($book, 404);
        DB::transaction(function () use ($book, $input) {
            $current = DB::table('vn_books')->where('id', $book->id)->lockForUpdate()->firstOrFail();
            abort_if(DB::table('vn_periods')->where('book_id', $book->id)->whereNotNull('closed_at')->exists(), 409, 'Sổ đã có kỳ khóa.');
            $profile = json_decode($current->profile ?? '{}', true);
            unset($input['ym'], $input['branch']);
            DB::table('vn_books')->where('id', $book->id)->update(['profile' => json_encode($input + $profile, JSON_THROW_ON_ERROR)]);
        });

        return back()->with('ledger_ok', 'Đã lưu hồ sơ đơn vị.');
    }

    public function export(Request $request)
    {
        $ym = $request->validate(['ym' => ['required', 'date_format:Y-m', 'after_or_equal:2026-01', 'before:2100-01']])['ym'];
        $book = $this->ledger->book($this->branch(), (int) substr($ym, 0, 4));
        abort_unless($book, 404);
        $period = $this->ledger->period($book, (int) substr($ym, 5))->firstOrFail();
        $section = $request->input('report');
        if (in_array($section, ['finance', 'position', 'household', 'taxbook', 'inventory'], true)) {
            abort_if($section !== 'inventory' && ($book->regime === 'TT152') !== ($section === 'household'), 404);
            $statements = new BookStatements($this->ledger);
            $output = [[$book->entity, $ym, $book->regime, 'Sổ nội bộ', 'VND']];
            if ($section === 'inventory') {
                $output[] = ['Mã', 'Hàng hóa', 'Đầu kỳ', 'Nhập', 'Xuất', 'Cuối kỳ', 'Thẻ mới nhất', 'Tồn hiện tại', 'Lệch', 'Đứt đoạn'];
                foreach ((new InventoryReview())->rows($book->branch_id, $ym) as $r) {
                    $output[] = [$r['code'], $r['name'], $r['opening'], $r['in'], $r['out'], $r['end'], $r['last'], $r['stock'], $r['diff'], $r['breaks']];
                }
            } elseif ($section === 'position') {
                $output[] = ['Chỉ tiêu', 'Cuối kỳ'];
                $report = (new JournalReport($this->ledger))->forMonth($book, $period, 'position', null);
                foreach (BookStatements::position($report['positions']) as $label => $value) {
                    $output[] = [$label, $value];
                }
            } else {
                $activity = $statements->activity($book, $period);
                if ($section !== 'taxbook') {
                    $output[] = ['Chỉ tiêu', 'Tháng', 'Lũy kế'];
                    foreach ($activity['result'] as $label => $values) {
                        $output[] = [$label, ...$values];
                    }
                }
                if ($section !== 'finance') {
                    $output[] = ['Ngày', 'Chứng từ', 'Nghiệp vụ', 'Diễn giải', 'Nợ', 'Có', 'Số tiền'];
                    foreach ($activity['detail'] as [$line, $value]) {
                        $output[] = [$line->date, $line->reference, VietnamLedger::KINDS[$line->kind], $line->description,
                            $line->debit, $line->credit, $section === 'taxbook' ? $line->amount : $value];
                    }
                }
            }

            return response()->streamDownload(function () use ($output) {
                $out = fopen('php://output', 'w');
                fwrite($out, "\xEF\xBB\xBF");
                foreach ($output as $row) {
                    fputcsv($out, array_map(static fn ($v) => ! is_numeric($v) && preg_match('/^[\s\p{C}]*[=+@-]/u', (string) $v)
                        ? "'" . $v : $v, $row), ',', '"', '');
                }
                fclose($out);
            }, "$section-$ym.csv", ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
        }
        if ($request->input('report') === 'balance') {
            abort_if($book->regime === 'TT152', 404);
            $report=(new JournalReport($this->ledger))->forMonth($book, $period, 'balance', null);
            [$trial,$sums]=OpeningBalances::trial($report['positions']);

            return response()->streamDownload(function () use ($trial, $sums, $ym) {
                $out=fopen('php://output', 'w');
                fwrite($out, "\xEF\xBB\xBF");
                fputcsv($out, ["Tài khoản ($ym)", 'Đầu kỳ Nợ', 'Đầu kỳ Có', 'Phát sinh Nợ', 'Phát sinh Có', 'Cuối kỳ Nợ', 'Cuối kỳ Có'], ',', '"', '');
                foreach ($trial + ['Tổng cộng' => $sums] as $account => $row) {
                    fputcsv($out, [$account, ...array_values($row)], ',', '"', '');
                }
                fclose($out);
            }, "can-doi-$ym.csv", ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
        }
        $rows = $this->ledger->lines($this->ledger->entries($period->id)->whereNotNull('posted_at'));

        return response()->streamDownload(function () use ($rows, $book) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Đơn vị', 'Chi nhánh', 'Chế độ', 'ID', 'Ngày', 'Số CT', 'Nghiệp vụ', 'Diễn giải', 'Mã nguồn', 'Đối tượng', 'Nợ', 'Có', 'VND', 'Đảo ID', 'Người lập', 'Người duyệt', 'Ghi sổ lúc'], ',', '"', '');
            foreach ($rows->cursor() as $row) {
                $values = [$book->entity, $book->branch_id, $book->regime, $row->id, $row->date,
                    $row->reference, VietnamLedger::KINDS[$row->kind], $row->description, $row->sale_code ?? $row->purchase_code, $row->partner,
                    $row->debit, $row->credit, $row->amount, $row->reversal_of, $row->created_by, $row->posted_by, $row->posted_at];
                fputcsv($out, array_map(static fn ($value) => preg_match('/^[\s\p{C}]*[=+@-]/u', (string) $value)
                    ? "'" . $value : $value, $values), ',', '"', '');
            }
            fclose($out);
        }, "nhat-ky-$ym.csv", ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }

    public function operation(Request $request)
    {
        $branch = $this->branch();
        $common = $request->validate(['branch'=>'required|integer','ym'=>'required|date_format:Y-m|after_or_equal:2026-01|before:2100-01',
            'type'=>['required',Rule::in(array_keys(Operations::TABS))],'step'=>'required|in:new,charge,settle,retire',
            'code'=>['required','string','regex:/^[A-Za-z0-9_.-]{1,36}$/D']]);
        abort_unless($branch===(int)$common['branch'],409);
        $ym = $common['ym'];
        $book = $this->ledger->book($branch,(int)substr($ym,0,4));
        abort_unless($book,404);
        $amount = 'required|integer|between:1,999999999999999';
        $rate = ['required','string','regex:/^\d{1,9}(\.\d{1,6})?$/D'];
        $rules = match ($common['step']) {
            'new'=>['date'=>'required|date_format:Y-m-d','name'=>'required|string|max:120'] + match ($common['type']) {
                'assets','tools'=>['amount'=>$amount,'months'=>'required|integer|between:1,600','expense'=>'required|in:154,641,642,6421,6422',
                    'vendor'=>'nullable|required_if:credit,331|string|max:140',
                    'credit'=>$common['type']==='tools'?'required|in:111,112,331,153':'required|in:111,112,331,241'],
                'costing'=>['units'=>'required|integer|between:1,999999999']+array_fill_keys(['opening','material','labour','overhead','ending','recovery'],'required|integer|between:0,999999999999999'),
                'forex'=>['currency'=>'required|in:USD,EUR,JPY,CNY,GBP,SGD,AUD,KRW,THB','foreign'=>['required','string','regex:/^\d{1,12}(\.\d{1,4})?$/D'],
                    'rate'=>$rate,'side'=>'required|in:collect,pay'],
            },
            'settle'=>['date'=>'required|date_format:Y-m-d','rate'=>$rate],
            'charge'=>['confirm'=>'accepted'],
            'retire'=>['date'=>'required|date_format:Y-m-d','confirm'=>'accepted'],
        };
        $v = $common+$request->validate($rules);
        if (isset($v['side'])) {
            $v += $v['side']==='collect' ? ['debit'=>'131','credit'=>'511'] : ['debit'=>'156','credit'=>'331'];
        }
        (new Operations($this->ledger))->create($book,(int)substr($ym,5),auth()->id(),$v);

        return redirect()->route('vnaccounting.ledger',['tab'=>$v['type'],'ym'=>$ym])->with('ledger_ok','Đã lập nháp. Chuyển người khác duyệt trong Chờ duyệt.');
    }

    public function annual(Request $request)
    {
        $branch = $this->branch();
        $request->validate(['branch'=>'required|integer','year'=>'required|integer|between:2026,2099']);
        abort_unless($branch===$request->integer('branch'),409);

        abort_unless(class_exists(\Polirium\Modules\Hrm\Settlement::class) && \Illuminate\Support\Facades\Schema::hasTable('hr_runs'),409,'Cần bật Nhân sự và tiền lương.');
        return AnnualTax::export($branch,$request->integer('year'));
    }

    public function invoiceDraft(Request $request)
    {
        $branch = $this->branch();
        $v = $request->validate(['branch'=>'required|integer','payment'=>'required|integer|min:1','vat'=>'required|in:0,5,8,10','confirm'=>'accepted']);
        abort_unless($branch===(int)$v['branch'],409);
        abort_unless($this->hasInvoiceSources(),409,'Cần dữ liệu sản phẩm và khách hàng để gửi nháp.');
        app(InvoiceDraft::class)->send($branch,(int)$v['payment'],(int)$v['vat'],auth()->id());

        return back()->with('ledger_ok','Đã gửi bản nháp thử nghiệm. Kiểm tra trên Viettel S-Invoice.');
    }

    public function store(Request $request)
    {
        $actions = ['reconcile'=>'create','accept_cash'=>'post','batch' => 'create', 'closing' => 'create', 'open' => 'manage', 'draft' => 'create', 'reverse' => 'create',
            'post' => 'post', 'discard' => 'post', 'close' => 'close'];
        $input = $request->validate([
            'action' => ['required', 'string', Rule::in(array_keys($actions))],
            'ym' => ['required', 'date_format:Y-m', 'after_or_equal:2026-01', 'before:2100-01'],
            'branch' => ['required', 'integer'],
        ]);
        $action = $input['action'];
        Gate::authorize('vnaccounting.ledger.' . $actions[$action]);
        $branch = $this->branch();
        abort_unless((int) $input['branch'] === $branch, 409, 'Chi nhánh đã thay đổi. Vui lòng tải lại.');
        $year = (int) substr($input['ym'], 0, 4);
        $month = (int) substr($input['ym'], 5);
        $actor = (int) $request->user()->getAuthIdentifier();
        $rules = match ($action) {
            'open' => ['entity' => 'required|string|max:180', 'regime' => ['required', Rule::in(array_keys(VietnamLedger::REGIMES))]],
            'draft', 'reverse' => [
                'reference' => 'required|string|max:64', 'date' => 'required|date_format:Y-m-d',
                'description' => 'required|string|max:255',
            ] + ($action === 'reverse' ? ['entry' => 'required|integer|min:1'] : [
                'kind' => ['required', Rule::in(array_keys(VietnamLedger::MANUAL))],
                'amount' => ['required', 'string', 'regex:/^[1-9][0-9]{0,17}$/D'],
                'partner' => 'nullable|string|max:180',
                'purchase_id' => 'nullable|integer|min:1',
                'lines' => 'sometimes|array|min:1|max:40',
                'lines.*' => 'array:debit,credit,amount',
                'lines.*.debit' => ['required', 'string', 'regex:/^[1-9][0-9]{2,15}$/D'],
                'lines.*.credit' => ['required', 'string', 'regex:/^[1-9][0-9]{2,15}$/D'],
                'lines.*.amount' => ['required', 'string', 'regex:/^[1-9][0-9]{0,17}$/D'],
                'sale_id' => 'nullable|required_if:kind,sale|integer|min:1',
                'debit' => ['nullable', 'regex:/^[0-9]{3,16}$/D'],
                'credit' => ['nullable', 'regex:/^[0-9]{3,16}$/D'],
            ]),
            'batch' => [
                'type' => ['required', Rule::in(array_keys(JournalAutomation::TYPES))],
                'selected' => 'required|array|min:1|max:30', 'selected.*' => 'required|string|size:64',
                'vat' => 'nullable|array|max:30', 'vat.*' => ['nullable', 'regex:/^[0-9]{1,18}$/D'],
                'confirm' => 'accepted',
            ],
            'reconcile' => ['account'=>['required','string','regex:/^11[12][0-9]{0,13}$/D'],
                'reference'=>'required|string|max:100','balance'=>['required','string','regex:/^[0-9]{1,25}$/D'],
                'statement'=>'nullable|file|max:4096','confirm'=>'accepted'],
            'accept_cash'=>['account'=>['required','string','regex:/^11[12][0-9]{0,13}$/D'],'review'=>'required|integer|min:1','confirm'=>'accepted'],
            'closing' => ['hash' => 'required|string|size:64', 'confirm' => 'accepted'],
            'close' => ['confirm' => 'accepted'],
            default => ['entry' => 'required|integer|min:1'],
        };
        $data = $request->validate($rules);

        try {
            if ($action === 'open') {
                $this->ledger->open($branch, $year, $data['entity'], $data['regime'], $actor);
            } else {
                $book = $this->ledger->book($branch, $year);
                abort_unless($book, 404);
                if ($action === 'batch') {
                    if (in_array($data['type'], ['cogs', 'restore'], true)) {
                        Gate::authorize('vnaccounting.cogs');
                    }
                    (new JournalAutomation($this->ledger))->batch($book, $month, $actor, $data['type'], $data['selected'], $data['vat'] ?? []);
                } else {
                    if ($action === 'closing') {
                        Gate::authorize('vnaccounting.ledger.close');
                    }
                    $this->ledger->change($book, $month, $actor, $action, $data);
                }
            }
        } catch (UniqueConstraintViolationException) {
            return back()->withInput()->withErrors(['ledger' => 'Trùng sổ, số chứng từ, hóa đơn hoặc chứng từ đảo.']);
        }

        if (in_array($action,['reconcile','accept_cash'])) {
            return redirect()->route('vnaccounting.ledger',['ym'=>$input['ym'],'tab'=>'cash','account'=>$data['account']])->with('ledger_ok','Đã cập nhật đối chiếu.');
        }

        return redirect()->route('vnaccounting.ledger', ['ym' => $input['ym'], 'tab' => $request->input('return_tab') === 'match' ? 'match' : 'journal', 'source' => $request->input('kind') === 'purchase' ? 'purchase' : 'sale'])->with('ledger_ok', 'Đã cập nhật sổ.');
    }
}
