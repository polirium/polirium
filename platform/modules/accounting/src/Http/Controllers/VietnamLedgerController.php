<?php

namespace Polirium\Modules\Accounting\Http\Controllers;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Polirium\Modules\Accounting\Services\VietnamLedger;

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
            return view('modules/accounting::ledger', $data);
        }

        $period = $this->ledger->period($book, (int) substr($ym, 5))->firstOrFail();
        $rows = $this->ledger->entries($period->id);
        $entries = (clone $rows)->orderByDesc('date')->orderByDesc('id')->paginate(25)->withQueryString();
        $pending = (clone $rows)->whereNull('posted_at')->whereNull('discarded_at')->count();
        $differences = $this->ledger->differences($book, $period)?->paginate(10, ['*'], 'sales')->withQueryString();
        $posted = $rows->whereNotNull('posted_at');
        $totals = (clone $posted)->selectRaw('kind, SUM(CASE WHEN reversal_of IS NULL THEN amount ELSE -amount END) AS total')
            ->groupBy('kind')->pluck('total', 'kind');
        $balances = [];
        if ($book->regime !== 'TT152') {
            foreach (['debit', 'credit'] as $side) {
                foreach ((clone $posted)->selectRaw("$side AS account, SUM(amount) AS total")->groupBy($side)->get() as $line) {
                    $balances[$line->account][$side] = $line->total;
                }
            }
            ksort($balances);
        }

        return view('modules/accounting::ledger', $data + compact('entries', 'period', 'pending', 'differences', 'totals', 'balances'));
    }

    public function export(Request $request)
    {
        $ym = $request->validate(['ym' => ['required', 'date_format:Y-m', 'after_or_equal:2026-01', 'before:2100-01']])['ym'];
        $book = $this->ledger->book($this->branch(), (int) substr($ym, 0, 4));
        abort_unless($book, 404);
        $period = $this->ledger->period($book, (int) substr($ym, 5))->firstOrFail();
        $rows = $this->ledger->entries($period->id)->whereNotNull('posted_at')->orderBy('date')->orderBy('id');

        return response()->streamDownload(function () use ($rows, $book) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Đơn vị', 'Chi nhánh', 'Chế độ', 'ID', 'Ngày', 'Số CT', 'Nghiệp vụ', 'Diễn giải', 'Hóa đơn', 'Nợ', 'Có', 'VND', 'Đảo ID', 'Người lập', 'Người duyệt', 'Ghi sổ lúc'], ',', '"', '');
            foreach ($rows->cursor() as $row) {
                $values = [$book->entity, $book->branch_id, $book->regime, $row->id, $row->date,
                    $row->reference, VietnamLedger::KINDS[$row->kind], $row->description, $row->sale_code,
                    $row->debit, $row->credit, $row->amount, $row->reversal_of, $row->created_by, $row->posted_by, $row->posted_at];
                fputcsv($out, array_map(static fn ($value) => preg_match('/^[\s\p{C}]*[=+@-]/u', (string) $value)
                    ? "'" . $value : $value, $values), ',', '"', '');
            }
            fclose($out);
        }, "nhat-ky-$ym.csv", ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }

    public function store(Request $request)
    {
        $actions = ['open' => 'manage', 'draft' => 'create', 'reverse' => 'create',
            'post' => 'post', 'discard' => 'post', 'close' => 'close'];
        $input = $request->validate([
            'action' => ['required', 'string', Rule::in(array_keys($actions))],
            'ym' => ['required', 'date_format:Y-m', 'after_or_equal:2026-01', 'before:2100-01'],
            'branch' => ['required', 'integer'],
        ]);
        $action = $input['action'];
        Gate::authorize('accountings.ledger.' . $actions[$action]);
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
                'kind' => ['required', Rule::in(array_keys(VietnamLedger::KINDS))],
                'amount' => ['required', 'string', 'regex:/^[1-9][0-9]{0,17}$/D'],
                'sale_id' => 'nullable|required_if:kind,sale|integer|min:1',
                'debit' => ['nullable', 'regex:/^[0-9]{3,16}$/D'],
                'credit' => ['nullable', 'regex:/^[0-9]{3,16}$/D'],
            ]),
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
                $this->ledger->change($book, $month, $actor, $action, $data);
            }
        } catch (UniqueConstraintViolationException) {
            return back()->withInput()->withErrors(['ledger' => 'Trùng sổ, số chứng từ, hóa đơn hoặc chứng từ đảo.']);
        }

        return redirect()->route('accountings.ledger', ['ym' => $input['ym']])->with('ledger_ok', 'Đã cập nhật sổ.');
    }
}
