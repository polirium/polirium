<?php

namespace Polirium\Modules\VnAccounting\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class JournalAutomation
{
    public const TYPES = [
        'sale' => ['product_payments', 'value', '131', '5111'],
        'purchase' => ['vendor_purchases', 'need_pay', '156', '331'],
        'sale_return' => ['product_payment_refunds', 'value', '5111', '131'],
        'purchase_return' => ['vendor_purchase_refunds', 'total', '331', '156'],
        'cogs' => ['product_payments', 'value', '632', '156'],
        'restore' => ['product_payment_refunds', 'value', '156', '632'],
    ];

    public function __construct(private VietnamLedger $ledger)
    {
    }

    public static function sources(object $book): array
    {
        $types = self::TYPES;
        if ($book->regime === 'TT152') {
            unset($types['cogs'], $types['restore']);
        }
        if ($book->regime === 'TT99') {
            $types['sale_return'][2] = '521';
        }

        return $types;
    }

    public function preview(object $book, object $period, string $type, ?array $ids = null): array
    {
        [$table, $field, $debit, $credit] = self::sources($book)[$type];
        $cost = in_array($type, ['cogs', 'restore'], true);
        if (! Schema::hasTable($table) || ($cost && ! Schema::hasTable('product_logs'))) {
            return [];
        }
        $start = sprintf('%04d-%02d-01', $book->year, $period->month);
        $query = DB::table($table)->where('branch_id', $book->branch_id)->whereIn('status', $type === 'purchase' ? ['success', 'refund'] : ['success'])
            ->where('created_at', '>=', $start)->where('created_at', '<', date('Y-m-d', strtotime("$start +1 month")))
            ->orderBy('id');
        if (Schema::hasColumn($table, 'deleted_at')) {
            $query->whereNull('deleted_at');
        }
        if (! $cost) {
            $query->where($field, '>', 0);
        }
        if ($ids !== null) {
            $query->whereIn('id', $ids)->lockForUpdate();
        }
        $docs = $query->get();
        $logs = collect();
        if ($cost && $docs->isNotEmpty()) {
            // Match historical morph values even if the legacy module is disabled.
            $classes = $type === 'cogs' ? [\Polirium\Modules\Product\Http\Model\Payment\Payment::class]
                : [\Polirium\Modules\Product\Http\Model\Refund\Refund::class, \Polirium\Modules\Accounting\Http\Model\Refund\Refund::class];
            $logs = DB::table('product_logs')->where('branch_id', $book->branch_id)->whereIn('productable_type', $classes)
                ->whereIntegerInRaw('productable_id', $docs->pluck('id')->all())->orderBy('id')
                ->when($ids !== null, fn ($q) => $q->lockForUpdate())->get()->groupBy('productable_id');
        }
        $existing = DB::table('vn_entries')->where('kind', $type)->whereNull('discarded_at')
            ->where(fn ($q) => $q->whereIn('source_key', $docs->map(fn ($d) => "$type:$d->id")->all())->orWhere('period_id', $period->id))
            ->get()->keyBy(fn ($e) => $e->source_key ?? ($type . ':' . ($e->active_sale_id ?? $e->active_purchase_id ?? '')));
        $rows = [];
        foreach ($docs as $doc) {
            $key = "$type:$doc->id";
            $amount = preg_replace('/\.0+$/D', '', (string) $doc->$field);
            $date = substr($doc->created_at, 0, 10);
            $partner = isset($doc->vendor_id) ? 'NCC #' . $doc->vendor_id : (isset($doc->customer_id) ? 'KH #' . $doc->customer_id : null);
            $parts = $logs->get($doc->id, []);
            $error = null;
            if ($cost) {
                $amount = '0';
                foreach ($parts as $log) {
                    $value = bcmul($log->value_before, $log->amount, 0);
                    if ($log->amount <= 0 || $log->value_before <= 0 || $value <= 0 || bccomp($value, $log->value_after, 0) !== 0) {
                        $error = 'Thiếu hoặc lệch giá vốn thẻ kho';
                    }
                    $amount = $log->direction === ($type === 'cogs' ? 'out' : 'in')
                        ? bcadd($amount, $value, 0) : bcsub($amount, $value, 0);
                }
            }
            if (! preg_match('/^[1-9]\d{0,17}$/D', $amount)) {
                $error = 'Kiểm tra số tiền hoặc thẻ kho';
            }
            $code = $doc->code;
            $hash = hash('sha256', json_encode([$key, $code, $date, $partner, $amount, $parts, $doc->updated_at ?? null], JSON_THROW_ON_ERROR));
            $entry = $existing->get($key);
            if ($entry && $entry->source_hash && $entry->source_hash !== $hash) {
                $error = 'Nguồn đã đổi';
            }
            $rows[$doc->id] = compact('key', 'date', 'code', 'amount', 'partner', 'debit', 'credit', 'hash', 'entry', 'error')+['has_logs'=>!empty($parts)];
        }

        return $rows;
    }

    private function validate(bool $valid): void
    {
        if (! $valid) {
            throw ValidationException::withMessages(['ledger' => 'Nguồn đã thay đổi, đã lập phiếu hoặc số thuế không hợp lệ. Tải lại và kiểm tra các dòng đã chọn.']);
        }
    }

    public function batch(object $book, int $month, int $actor, string $type, array $selected, array $vat): void
    {
        DB::transaction(function () use ($book, $month, $actor, $type, $selected, $vat) {
            $period = $this->ledger->period($book, $month)->lockForUpdate()->firstOrFail();
            $this->validate(isset(self::sources($book)[$type]) && count($selected) > 0);
            $rows = $this->preview($book, $period, $type, array_keys($selected));
            foreach ($selected as $id => $hash) {
                $r = $rows[$id] ?? null;
                $this->validate($r && ! $r['entry'] && ! $r['error'] && $hash === $r['hash']);
                $tax = (int) ($vat[$id] ?? 0);
                $this->validate($tax >= 0 && $tax < $r['amount']);
                $lines = [['debit' => $r['debit'], 'credit' => $r['credit'], 'amount' => bcsub($r['amount'], $tax, 0)]];
                if ($tax) {
                    $this->validate($book->regime !== 'TT152' && ! in_array($type, ['cogs', 'restore']));
                    [$dr, $cr] = match ($type) {
                        'sale' => ['131', '33311'], 'purchase' => ['1331', '331'],
                        'sale_return' => ['33311', '131'], 'purchase_return' => ['331', '1331'],
                    };
                    $lines[] = ['debit' => $dr, 'credit' => $cr, 'amount' => $tax];
                }
                $this->ledger->change($book, $month, $actor, 'draft', [
                    'reference' => strtoupper($type) . '-' . $id . '-' . bin2hex(random_bytes(4)),
                    'description' => VietnamLedger::KINDS[$type] . ' · ' . $r['code'],
                    'kind' => $type, 'lines' => $lines, 'source_key' => $r['key'], 'source_hash' => $hash,
                    $type . '_id' => $id,
                ] + $r);
            }
        });
    }

    public function unfinished(object $book, object $period): array
    {
        $counts = [];
        foreach (array_intersect(['sale_return','purchase_return','cogs','restore'],array_keys(self::sources($book))) as $type) {
            foreach ($this->preview($book,$period,$type) as $row) {
                // A service invoice may have no stock movement.
                if (in_array($type,['cogs','restore']) && !$row['has_logs'] && !$row['entry']) {
                    continue;
                }
                if ($row['error'] || !$row['entry']?->posted_at || $row['entry']->period_id!=$period->id) {
                    $counts[$type] = ($counts[$type] ?? 0)+1;
                }
            }
        }

        return $counts;
    }

    public function assertCurrent(object $book, object $period): void
    {
        if ($this->unfinished($book,$period)) {
            throw ValidationException::withMessages(['ledger'=>'Còn phiếu trả hàng hoặc giá vốn chưa đối chiếu. Xem Kỳ kế toán.']);
        }
        $active = $this->ledger->entries($period->id)->whereNotNull('posted_at')->whereNotNull('source_key')
            ->where('kind', '<>', 'closing')->get()->groupBy('kind');
        foreach ($active as $kind => $entries) {
            $ids = $entries->map(fn ($e) => (int) explode(':', $e->source_key)[1])->all();
            $rows = $this->preview($book, $period, $kind, $ids);
            foreach ($entries as $entry) {
                $row = $rows[explode(':', $entry->source_key)[1]] ?? null;
                if (! $row || $row['hash'] !== $entry->source_hash || $row['error']) {
                    throw ValidationException::withMessages(['ledger' => 'Kiểm tra lại nguồn chứng từ ' . $entry->reference]);
                }
            }
        }
    }

    public function verify(object $book, object $period, object $entry): void
    {
        [, $id] = explode(':', $entry->source_key);
        $row = $this->preview($book, $period, $entry->kind, [$id])[$id] ?? null;
        $this->validate($row && ! $row['error'] && $row['hash'] === $entry->source_hash);
    }
}
