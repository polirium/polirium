<?php

namespace Polirium\Modules\VnAccounting\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class InventoryReview
{
    public function rows(int $branch, string $ym): array
    {
        foreach (['product_logs', 'product_branches', 'products'] as $table) {
            if (! Schema::hasTable($table)) {
                return [];
            }
        }
        $stocks = DB::table('product_branches')->where('branch_id', $branch)->pluck('qty', 'product_id');
        $rows = [];
        $empty = ['opening' => null, 'in' => 0, 'out' => 0, 'end' => null, 'last' => null, 'breaks' => 0];
        foreach (DB::table('product_logs')->where('branch_id', $branch)->orderBy('created_at')->orderBy('id')
            ->select('product_id', 'amount_before', 'amount_after', 'amount', 'created_at', 'direction')->cursor() as $log) {
            $id = $log->product_id;
            $rows[$id] ??= $empty;
            $row = &$rows[$id];
            $month = substr($log->created_at, 0, 7);
            $delta = $log->direction === 'in' ? $log->amount : -$log->amount;
            if (($row['last'] !== null && $row['last'] != $log->amount_before) ||
                $log->amount_before + $delta != $log->amount_after) {
                $row['breaks']++;
            }
            if ($month < $ym) {
                $row['opening'] = $row['end'] = $log->amount_after;
            } elseif ($month === $ym) {
                $row['opening'] ??= $log->amount_before;
                $row[$log->direction] += $log->amount;
                $row['end'] = $log->amount_after;
            }
            $row['last'] = $log->amount_after;
            unset($row);
        }
        foreach ($stocks as $id => $qty) {
            $rows[$id] ??= $empty;
        }
        $products = DB::table('products')->whereIntegerInRaw('id', array_keys($rows))->get(['id', 'code', 'name'])->keyBy('id');
        foreach ($rows as $id => &$row) {
            $row['code'] = $products[$id]->code ?? "#$id";
            $row['name'] = $products[$id]->name ?? '—';
            $row['stock'] = $stocks[$id] ?? null;
            $row['diff'] = isset($stocks[$id], $row['last']) ? $stocks[$id] - $row['last'] : null;
            $row['issue'] = $row['breaks'] || $row['diff'] !== 0;
        }
        unset($row);
        usort($rows, fn ($a, $b) => ($b['issue'] <=> $a['issue']) ?: strcmp($a['code'], $b['code']));

        return $rows;
    }
}
