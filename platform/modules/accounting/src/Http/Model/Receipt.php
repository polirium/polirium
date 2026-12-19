<?php

namespace Polirium\Modules\Accounting\Http\Model;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Polirium\Core\Base\Http\Models\BaseModel;
use Polirium\Core\Base\Http\Models\Branch\Branch;
use Polirium\Core\Base\Http\Models\User;
use Polirium\Core\Base\Services\DocumentNumber;
use Polirium\Modules\Product\Http\Model\Payment\Payment as SaleInvoice;

class Receipt extends BaseModel
{
    protected $table = 'accounting_receipts';

    protected $fillable = [
        'uuid',
        'branch_id',
        'code',
        'date',
        'type_id',
        'value',
        'user_id',
        'user_created_id',
        'finance_type',
        'finance_id',
        'business_result',
        'note',
    ];

    protected static function booted()
    {
        static::creating(function ($receipt) {
            // Suggested codes (PT/00012) are replaced by the next number from the
            // counter: computing max(id) + 1 gave two tills the same code.
            if (empty($receipt->code) || preg_match('/^PT\/\d{5,}$/', $receipt->code)) {
                $receipt->code = DocumentNumber::next('PT', $receipt->getTable());
            }
        });
    }

    /**
     * Keep vouchers for audit, but exclude receipts for voided sales from totals.
     * Deriving validity from the invoice also handles historical cancellations
     * and every cancellation entry point without deleting financial history.
     */
    public function scopeEffective(Builder $query): Builder
    {
        $invoiceTypes = array_unique([SaleInvoice::class, (new SaleInvoice())->getMorphClass()]);

        return $query->where(function (Builder $receipts) use ($invoiceTypes): void {
            $receipts->whereNull('finance_type')
                ->orWhereNotIn('finance_type', $invoiceTypes)
                ->orWhereHasMorph('finance', [SaleInvoice::class], function (Builder $invoices): void {
                    $invoices->whereNotIn('status', ['cancel', 'cancelled', 'failed', 'delivery_failed']);
                });
        });
    }

    /**
     * Get the branch that owns the Receipt
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    /**
     * Get the type that owns the Receipt
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function type(): BelongsTo
    {
        return $this->belongsTo(AccountingType::class, 'type_id');
    }

    public function finance()
    {
        return $this->morphTo('finance', 'finance_type', 'finance_id');
    }

    /**
     * Get the user that owns the Payment
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id')
            ->withoutGlobalScope(\Illuminate\Database\Eloquent\SoftDeletingScope::class)
            ->withDefault(['name' => null]);
    }

    /**
     * Get the userCreated that owns the Payment
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function userCreated(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_created_id')
            ->withoutGlobalScope(\Illuminate\Database\Eloquent\SoftDeletingScope::class)
            ->withDefault(['name' => null]);
    }
}
