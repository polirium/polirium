<?php

namespace Polirium\Modules\VnAccounting\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class VietnamLedger
{
    public const REGIMES = [
        'TT99' => 'Doanh nghiệp · TT99/2025',
        'TT133' => 'Doanh nghiệp nhỏ và vừa · TT133/2016',
        'TT152' => 'Hộ, cá nhân kinh doanh · TT152/2025',
    ];

    public const MANUAL = [
        'sale' => 'Bán hàng',
        'purchase' => 'Mua hàng',
        'receipt' => 'Thu tiền',
        'expense' => 'Chi tiền',
        'other' => 'Nghiệp vụ khác',
    ];

    public const KINDS = self::MANUAL + [
        'sale_return' => 'Khách trả hàng', 'purchase_return' => 'Trả hàng nhập',
        'cogs' => 'Giá vốn bán hàng', 'restore' => 'Hoàn giá vốn', 'closing' => 'Kết chuyển',
    ];

    public function book(int $branch, int $year): ?object
    {
        return DB::table('vn_books')->where(['branch_id' => $branch, 'year' => $year])->first();
    }

    public function open(int $branch, int $year, string $entity, string $regime, int $actor): void
    {
        DB::transaction(function () use ($branch, $year, $entity, $regime, $actor) {
            $book = DB::table('vn_books')->insertGetId([
                'branch_id' => $branch, 'year' => $year, 'entity' => $entity,
                'regime' => $regime, 'created_by' => $actor, 'created_at' => now(),
            ]);
            foreach (range(1, 12) as $month) {
                DB::table('vn_periods')->insert(['book_id' => $book, 'month' => $month]);
            }
        });
    }

    public function period(object $book, int $month): Builder
    {
        return DB::table('vn_periods')->where(['book_id' => $book->id, 'month' => $month]);
    }

    public function entries(int $period): Builder
    {
        return DB::table('vn_entries')->where('period_id', $period);
    }

    private function check(bool $ok, string $message): void
    {
        if (! $ok) {
            throw ValidationException::withMessages(['ledger' => $message]);
        }
    }

    public function payrollIssue(object $book, int $month): ?string
    {
        if ($book->regime==='TT152' || !Schema::hasTable('hr_runs')) {
            return null;
        }
        $ym = sprintf('%04d-%02d',$book->year,$month);
        $period = $this->period($book,$month)->value('id');
        $runs = DB::table('hr_runs')->where('branch_id',$book->branch_id)
            ->where(fn ($q)=>$q->where('ym',$ym)->orWhereIn('status',['paying','paid']))->orderBy('id')->lazy();
        foreach ($runs as $run) {
            $snap = json_decode($run->snapshot ?? '{}',true);
            if ($run->ym===$ym && in_array($run->status,['locked','prepared'])) {
                return 'Công đã duyệt nhưng lương chưa ghi sổ.';
            }
            if ($run->ym===$ym && $run->status==='open' && DB::table('hr_records')
                ->where(['branch_id'=>$book->branch_id,'ym'=>$ym])->whereIn('kind',['time','punch','input','schedule'])->exists()) {
                return 'Còn bảng công chưa duyệt.';
            }
            $checks = [];
            if ($run->ym===$ym && in_array($run->status,['approved','paying','paid'])) {
                $checks[] = [$run->accrual_id,date('Y-m-t',strtotime($ym.'-01')),null];
            }
            if (substr($snap['payment']['date'] ?? '',0,7)===$ym) {
                if ($run->status!=='paid') {
                    return 'Còn khoản chi lương chưa xác nhận.';
                }
                $checks[] = [$run->payment_id,$snap['payment']['date'],$snap['payment']['account']];
            }
            foreach ($checks as [$id,$date,$account]) {
                $entries = $this->entries($period)->where('id',$id)->where('date',$date)->whereNotNull('posted_at')->whereNull('discarded_at');
                if (!$entries->exists() || DB::table('vn_entries')->where('reversal_of',$id)->whereNull('discarded_at')->exists()) {
                    return 'Chứng từ lương thiếu, sai kỳ hoặc có bút toán đảo.';
                }
                if (class_exists(\Polirium\Modules\Hrm\Payroll::class)) {
                    $expected = \Polirium\Modules\Hrm\Payroll::lines($snap['people'],$account,$book->regime);
                    $actual = $this->lines($entries)->get()->map(fn ($l)=>(array)$l)->all();
                    $keys = fn ($items)=>collect($items)->map(fn ($l)=>implode('|',[$l['debit'],$l['credit'],$l['amount']]))->sort()->values()->all();
                    if ($keys($expected)!==$keys($actual)) {
                        return 'Định khoản hoặc số tiền không khớp bảng lương.';
                    }
                }
            }
        }

        return null;
    }

    private function protectLinkedEntry(int $id): void
    {
        if (Schema::hasTable('vn_operations')) {
            $operation = DB::table('vn_operations')->where('entry_id',$id)->first();
            if ($operation) {
                $origin = DB::table('vn_books')->where('id',$operation->book_id)->firstOrFail();
                $latest = Operations::records($origin,$operation->type)->where('o.code',$operation->code)->get()->last();
                $this->check(!$latest || $latest->entry_id==$id, 'Cần xử lý các kỳ phân bổ hoặc tất toán sau trước.');
            }
        }
        if (Schema::hasTable('hr_runs')) {
            $this->check(!DB::table('hr_runs')->where('accrual_id',$id)->orWhere('payment_id',$id)->exists(),
                'Chứng từ liên kết bảng lương. Lập chứng từ điều chỉnh riêng để bảo toàn đối chiếu.');
        }
    }

    // All writes for a month use the same lock, including period close.
    public function change(object $book, int $month, int $actor, string $action, array $data): void
    {
        DB::transaction(function () use ($book, $month, $actor, $action, $data) {
            if ($action === 'close') {
                DB::table('vn_books')->where('id', $book->id)->lockForUpdate()->firstOrFail();
            }
            $period = $this->period($book, $month)->lockForUpdate()->firstOrFail();
            $this->check(! $period->closed_at, 'Tháng này đã khóa sổ.');
            if (in_array($action,['reconcile','accept_cash'])) {
                (new CashReview($this))->change($book,$period,$actor,$data);

                return;
            }
            if (in_array($action,['close','closing']) && $book->regime!=='TT152' && Schema::hasTable('vn_operations')) {
                $this->check(!Operations::due($book,sprintf('%04d-%02d',$book->year,$month)), 'Còn khấu hao hoặc phân bổ cần lập.');
            }
            if (in_array($action,['close','closing'])) {
                $issue = $this->payrollIssue($book,$month);
                if (!$issue && Schema::hasTable('vn_cash_reviews')) {
                    $issue = (new CashReview($this))->issue($book,$period);
                }
                $this->check(!$issue,$issue ?? '');
            }
            $entries = $this->entries($period->id);
            if ($action === 'close') {
                $this->check(! DB::table('vn_openings')->where('book_id', $book->id)->where('status', 'pending')->exists(), 'Còn số dư đầu năm chờ duyệt.');
                $this->check(! $entries->whereNull('posted_at')->whereNull('discarded_at')->exists(), 'Còn chứng từ chờ duyệt.');
                $this->check($this->differences($book, $period)?->doesntExist() ?? false, 'Cần đối chiếu hóa đơn bán hàng trước khi khóa.');
                $this->check($this->differences($book, $period, true)?->doesntExist() ?? true, 'Cần đối chiếu nhập hàng trước khi khóa.');
                (new JournalAutomation($this))->assertCurrent($book, $period);
                if ($book->regime!=='TT152') {
                    $plan = (new BookStatements($this))->closing($book, $period);
                    $this->check(! $plan['lines'] && ! $plan['blocked'], 'Còn phát sinh chưa kết chuyển hoặc tài khoản cần xử lý. Kiểm tra mục Kết chuyển trước khi khóa.');
                }
                $this->period($book, $month)->update(['closed_at' => now(), 'closed_by' => $actor]);

                return;
            }

            if ($action === 'closing') {
                $plan = (new BookStatements($this))->checkClosing($book, $period, $data['hash']);
                $action = 'draft';
                $data = [
                    'date' => date('Y-m-t', strtotime(sprintf('%04d-%02d-01', $book->year, $month))),
                    'kind' => 'closing', 'source_key' => 'closing:' . $period->id, 'source_hash' => $plan['hash'],
                    'description' => 'Kết chuyển tháng ' . $month, 'reference' => 'KC-' . $month . '-' . bin2hex(random_bytes(4)),
                ] + $plan;
            }

            if ($action === 'draft' || $action === 'reverse') {
                $this->check(substr($data['date'], 0, 7) === sprintf('%04d-%02d', $book->year, $month), 'Ngày ngoài kỳ đã chọn.');
                $lines = [];
                $row = [
                    'period_id' => $period->id, 'date' => $data['date'],
                    'reference' => $data['reference'], 'description' => $data['description'],
                    'created_by' => $actor, 'created_at' => now(),
                ];
                if ($action === 'reverse') {
                    $original = DB::table('vn_entries')
                        ->whereIn('period_id', DB::table('vn_periods')->select('id')->where('book_id', $book->id))
                        ->whereNotNull('posted_at')->whereNull('reversal_of')
                        ->where('id', $data['entry'])->lockForUpdate()->firstOrFail();
                    $this->protectLinkedEntry($original->id);
                    if (Schema::hasTable('vn_operations') && DB::table('vn_operations')->where('entry_id',$original->id)->exists()) {
                        $this->check($original->period_id==$period->id,'Chỉ đảo nghiệp vụ trong cùng tháng còn mở.');
                    }
                    $this->check($original->date <= $row['date'], 'Ngày điều chỉnh phải từ ngày chứng từ gốc.');
                    $row['partner'] = $original->partner;
                    foreach (DB::table('vn_entry_lines')->where('entry_id', $original->id)->get() as $item) {
                        $lines[] = ['debit' => $item->credit, 'credit' => $item->debit, 'amount' => $item->amount];
                    }
                    $row += ['kind' => $original->kind, 'amount' => $original->amount,
                        'debit' => $original->credit, 'credit' => $original->debit, 'reversal_of' => $original->id];
                } else {
                    $row += array_intersect_key($data, array_flip(['source_key', 'source_hash']));
                    $row += ['kind' => $data['kind'], 'amount' => $data['amount'], 'partner' => $data['partner'] ?? null];
                    $this->check((bool) preg_match('/^[1-9][0-9]{0,17}$/D', (string) $row['amount']), 'Số tiền không hợp lệ.');
                    if ($book->regime !== 'TT152') {
                        $lines = $data['lines'] ?? [array_intersect_key($data, array_flip(['debit', 'credit', 'amount']))];
                        $remaining = (int) $row['amount'];
                        foreach ($lines as $line) {
                            $this->check(preg_match('/^[1-9][0-9]{2,15}$/D', $line['debit'] ?? '') &&
                                preg_match('/^[1-9][0-9]{2,15}$/D', $line['credit'] ?? '') &&
                                $line['debit'] !== $line['credit'], 'Cần hai tài khoản khác nhau cho mỗi dòng.');
                            $this->check(preg_match('/^[1-9][0-9]{0,17}$/D', (string) $line['amount']) && $line['amount'] <= $remaining, 'Kiểm tra giá trị từng dòng.');
                            $remaining -= (int) $line['amount'];
                        }
                        $this->check($remaining === 0, 'Tổng các dòng phải bằng số tiền chứng từ.');
                        if (count($lines) === 1) {
                            $row += array_intersect_key(reset($lines), array_flip(['debit', 'credit']));
                            $lines = [];
                        }
                    }
                    if ($row['kind'] === 'purchase' && ! empty($data['purchase_id'])) {
                        $this->check(Schema::hasTable('vendor_purchases'), 'Chưa kết nối dữ liệu mua hàng.');
                        $purchase = DB::table('vendor_purchases')->where('branch_id', $book->branch_id)
                            ->whereIn('status', ['success', 'refund'])->where('id', $data['purchase_id'])->lockForUpdate()->first();
                        $this->check($purchase && substr($purchase->created_at, 0, 10) === $row['date'] && (string) $purchase->need_pay === (string) $row['amount'], 'Kiểm tra ngày và số tiền phiếu nhập.');
                        $row += ['purchase_id' => $purchase->id, 'active_purchase_id' => $purchase->id, 'purchase_code' => $purchase->code];
                    }
                    if ($row['kind'] === 'sale') {
                        $this->check(Schema::hasTable('product_payments'), 'Chưa kết nối dữ liệu bán hàng.');
                        $sale = DB::table('product_payments')->where('branch_id', $book->branch_id)
                            ->where('status', 'success')->where('id', $data['sale_id'])->lockForUpdate()->firstOrFail();
                        $this->check(substr($sale->created_at, 0, 10) === $row['date'] && (string) $sale->value === (string) $row['amount'], 'Ngày hoặc số tiền không khớp hóa đơn.');
                        $row += ['sale_id' => $sale->id, 'active_sale_id' => $sale->id, 'sale_code' => $sale->code];
                    }
                }
                $id = DB::table('vn_entries')->insertGetId($row);
                foreach ($lines as $line) {
                    DB::table('vn_entry_lines')->insert(['entry_id' => $id, 'debit' => $line['debit'], 'credit' => $line['credit'], 'amount' => $line['amount']]);
                }

                return;
            }

            $entry = $entries->where('id', $data['entry'])->lockForUpdate()->firstOrFail();
            $this->check(! $entry->posted_at && ! $entry->discarded_at, 'Chứng từ đã xử lý.');
            if ($action === 'discard') {
                DB::table('vn_entries')->where('id', $entry->id)->update([
                    'discarded_at' => now(), 'discarded_by' => $actor, 'source_key' => null, 'active_purchase_id' => null, 'active_sale_id' => null, 'reversal_of' => null,
                ]);

                return;
            }
            $this->check($action === 'post' && $entry->created_by != $actor, 'Cần người khác duyệt ghi sổ.');
            if (Schema::hasTable('vn_operations') && DB::table('vn_operations')->where(['entry_id'=>$entry->id,'type'=>'costing'])->exists()) {
                (new Operations($this))->checkCost($book,$period,(int)$entry->amount);
            }
            if ($entry->reversal_of) {
                $this->protectLinkedEntry($entry->reversal_of);
                DB::table('vn_entries')->where('id', $entry->reversal_of)
                    ->where('period_id', $period->id)->update(['source_key' => null, 'active_purchase_id' => null, 'active_sale_id' => null]);
            }
            if ($entry->source_key) {
                if ($entry->kind === 'closing') {
                    if (Schema::hasTable('vn_operations')) {
                        $this->check(!Operations::due($book,sprintf('%04d-%02d',$book->year,$month)), 'Còn phân bổ chưa lập.');
                    }
                    $issue = $this->payrollIssue($book,$month);
                    if (!$issue && Schema::hasTable('vn_cash_reviews')) {
                        $issue = (new CashReview($this))->issue($book,$period);
                    }
                    $this->check(!$issue,$issue ?? '');
                    (new BookStatements($this))->checkClosing($book, $period, $entry->source_hash);
                } else {
                    (new JournalAutomation($this))->verify($book, $period, $entry);
                }
            }
            if ($entry->purchase_id) {
                $this->check(DB::table('vendor_purchases')->where([
                    'id' => $entry->purchase_id, 'branch_id' => $book->branch_id,
                    'need_pay' => $entry->amount, 'code' => $entry->purchase_code,
                ])->whereIn('status', ['success', 'refund'])->whereDate('created_at', $entry->date)->lockForUpdate()->first() !== null, 'Phiếu nhập đã thay đổi.');
            }
            if ($entry->sale_id) {
                $this->check(DB::table('product_payments')->where([
                    'id' => $entry->sale_id, 'branch_id' => $book->branch_id, 'status' => 'success',
                    'value' => $entry->amount, 'code' => $entry->sale_code,
                ])->whereDate('created_at', $entry->date)->lockForUpdate()->first() !== null, 'Hóa đơn đã thay đổi.');
            }
            DB::table('vn_entries')->where('id', $entry->id)->update(['posted_at' => now(), 'posted_by' => $actor]);
        });
    }

    public function lines(Builder $entries): Builder
    {
        return DB::query()->fromSub($entries, 'e')
            ->leftJoin('vn_entry_lines as l', 'l.entry_id', '=', 'e.id')
            ->selectRaw('e.id, e.date, e.reference, e.description, e.partner, e.kind, e.reversal_of, e.sale_code, e.purchase_code, e.created_by, e.posted_by, e.posted_at, COALESCE(l.amount,e.amount) as amount, COALESCE(l.debit,e.debit) as debit, COALESCE(l.credit,e.credit) as credit')
            ->orderBy('e.date')->orderBy('e.id')->orderBy('l.id');
    }

    public function differences(object $book, object $period, bool $purchase = false): ?Builder
    {
        $table = $purchase ? 'vendor_purchases' : 'product_payments';
        $field = $purchase ? 'need_pay' : 'value';
        $key = $purchase ? 'purchase_id' : 'sale_id';
        $code = $purchase ? 'purchase_code' : 'sale_code';
        if (! Schema::hasTable($table)) {
            return null;
        }
        $start = sprintf('%04d-%02d-01', $book->year, $period->month);
        $end = date('Y-m-d', strtotime($start . ' +1 month'));
        $sources = DB::table($table)->select('id', 'code', 'created_at', "$field as value")
            ->where('branch_id', $book->branch_id)->whereIn('status', $purchase ? ['success', 'refund'] : ['success'])
            ->where('created_at', '>=', $start)->where('created_at', '<', $end)->where($field, '>', 0);
        $posted = $this->entries($period->id)->whereNotNull('posted_at')->whereNotNull("active_$key")
            ->select('id', 'amount', 'date', "$key as source_id", "$code as source_code");
        $missing = DB::query()->fromSub(clone $sources, 's')->leftJoinSub(clone $posted, 'e', 'e.source_id', '=', 's.id')
            ->whereNull('e.id')->selectRaw('s.id, s.code, s.created_at as sold, s.value, null as recorded');
        $stale = DB::query()->fromSub($posted, 'e')->leftJoinSub($sources, 's', 'e.source_id', '=', 's.id')
            ->where(fn ($q) => $q->whereNull('s.id')->orWhereColumn('s.value', '<>', 'e.amount')
                ->orWhereColumn('s.code', '<>', 'e.source_code')->orWhereRaw('DATE(s.created_at) <> e.date'))
            ->selectRaw('e.source_id as id, e.source_code as code, e.date as sold, s.value, e.amount as recorded');

        return DB::query()->fromSub($missing->unionAll($stale), 'differences')->orderBy('id');
    }
}
