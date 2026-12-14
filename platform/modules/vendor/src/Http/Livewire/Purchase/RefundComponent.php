<?php

namespace Polirium\Modules\Vendor\Http\Livewire\Purchase;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Rule;
use Livewire\Component;
use Polirium\Modules\Product\Http\Model\Product;
use Polirium\Modules\Product\Http\Model\ProductLog;
use Polirium\Modules\Vendor\Http\Model\Purchase\Purchase;
use Polirium\Modules\Vendor\Http\Model\Refund\Refund;
use Polirium\Modules\Vendor\Http\Model\Refund\RefundProduct;
use Polirium\Modules\Vendor\Http\Model\Vendor;

class RefundComponent extends Component
{
    public ?int $order_id = null;

    public ?int $refund_id = null;

    public ?int $vendor_id = null;

    public Refund $refund;

    public ?Purchase $purchase = null;

    #[Rule([
        'products' => ['required', 'array'],
        'products.*.product_id' => ['required', 'numeric', 'integer'],
        'products.*.amount' => ['required', 'numeric', 'integer', 'min:1'],
        'products.*.price' => ['required', 'numeric'],
        'products.*.value' => ['required', 'numeric'],
        'products.*.note' => ['nullable', 'string', 'max:191'],
        'products.*.purchase_id' => ['nullable', 'numeric', 'integer'],
    ])]
    public array $products = [];

    public array $lists = [
        'products' => [],
    ];

    public string $search = '';

    protected function rules(): array
    {
        return [
            'refund.code' => ['required', 'string', 'max:191', "unique:vendor_purchase_refunds,code,{$this->refund_id},id"],
            'refund.branch_id' => ['required', 'numeric', 'integer'],
            'refund.vendor_id' => ['nullable', 'numeric', 'integer'],
            'refund.purchase_id' => ['nullable', 'numeric', 'integer'],
            'refund.discount_value' => ['nullable', 'numeric'],
            'refund.discount_type' => ['nullable', 'string', 'in:percent,number'],
            'refund.user_created_id' => ['required', 'numeric', 'integer'],
            'refund.status' => ['required', 'string', 'in:temp,success,cancel'],
            'refund.total' => ['nullable', 'numeric'],
            'refund.value' => ['nullable', 'numeric'],
            'refund.note' => ['nullable', 'string', 'max:191'],
        ];
    }

    public function mount(): void
    {
        $this->order_id = request('purchase_id');
        $this->resetInput();
        $this->vendor_id = $this->refund->vendor_id;
    }

    #[Computed]
    public function vendor(): ?Vendor
    {
        return Vendor::find($this->refund->vendor_id);
    }

    #[Computed]
    public function vendors(): array
    {
        return Vendor::select('id', 'name')->pluck('name', 'id')->all();
    }

    #[On('vendor-saved')]
    public function onVendorSaved($id): void
    {
        $id = (int) $id;
        $this->vendor_id = $id;
        $this->refund->vendor_id = $id;

        // Clear computed cache to force re-query on next render
        unset($this->vendors);
        unset($this->vendor);

        // Prepare options for the JS update (matching POS style)
        $formattedOptions = [];
        foreach ($this->vendors as $vid => $vname) {
            $formattedOptions[] = ['id' => (string)$vid, 'label' => (string)$vname];
        }

        $this->dispatch(
            'update-payment-options',
            id: 'vendor_id_select',
            options: $formattedOptions,
            value: (string)$id
        );

        \Log::info('RefundComponent onVendorSaved triggered', [
            'id' => $id,
            'vendor_exists' => (bool) Vendor::find($id),
            'options_count' => count($formattedOptions),
        ]);
    }

    public function updatedSearch($value)
    {
        if (! $value) {
            $this->lists['products'] = [];

            return;
        }

        $branchId = user_branch();
        $search = '%' . $value . '%';

        $this->lists['products'] = Product::with([
            'branches' => fn ($q) => $q->where('branch_id', $branchId)->select('branch_id'),
        ])
            ->where(fn ($q) => $q->where('name', 'like', $search)->orWhere('code', 'like', $search))
            ->select(['id', 'name', 'code', 'unit', 'cost', 'price'])
            ->limit(15)
            ->get()
            ->toArray();
    }

    public function updatedProducts(mixed $value, ?string $key = null): void
    {
        // Livewire sends a null key when it replaces the entire array.
        $ids = $key === null ? array_keys($this->products) : [explode('.', $key, 2)[0]];
        foreach ($ids as $id) {
            if (!isset($this->products[$id])) {
                continue;
            }

            $row = $this->products[$id];
            if ((int) ($row['amount'] ?? 0) <= 0) {
                $row['amount'] = $this->products[$id]['amount'] = 1;
            }
            $this->products[$id]['value'] = (float) ($row['price'] ?? 0) * (float) $row['amount'];
        }

        $this->updatedRefund();
    }

    public function updatedRefund(mixed $value = null, ?string $key = null): void
    {
        $total = array_sum(array_column($this->products, 'value'));

        $discount = discount_value($total, (float)($this->refund->discount_value ?? 0), $this->refund->discount_type ?? 'vnd');

        $this->refund->total = $discount;

        if ($this->order_id) {
            $this->purchase->need_pay = $total;
        }
    }

    public function updatedVendorId($value): void
    {
        $this->refund->vendor_id = $value ?: null;
    }

    public function render()
    {
        return view('modules/vendor::purchase.refund.view');
    }

    public function resetInput(): void
    {
        $this->reset('refund', 'purchase', 'products', 'search');

        if ($this->refund_id) {
            $this->refund = Refund::with(['products.product'])->findOrFail($this->refund_id);
            $this->order_id = $this->refund->purchase_id;
            $this->purchase = $this->order_id
                ? Purchase::with('products.product')->find($this->order_id)
                : null;

            $this->products = [];
            foreach ($this->refund->products as $item) {
                $data = $item->toArray();
                $product = $item->product;
                $data['product'] = $product;
                $data['product']['amount'] = $product->amount;
                $this->products[$item->product_id] = $data;
            }

            $this->vendor_id = $this->refund->vendor_id;
        } else {

            $this->refund = new Refund();
            $this->refund->code = code_generate('THN', Refund::max('id'));
            $this->refund->branch_id = user_branch();
            $this->refund->discount_value = 0;
            $this->refund->discount_type = 'percent';
            $this->refund->user_created_id = auth()->id();
            $this->refund->value = 0;
            $this->refund->purchase_id = $this->order_id;

            if (request()->query('copy_id')) {
                $this->authorize('vendors.refunds.create');
                $this->authorize('vendors.refunds.view');
                $source = Refund::with('products.product')
                    ->when(user_branch(), fn ($query) => $query->where('branch_id', user_branch()))
                    ->findOrFail(request()->query('copy_id'));
                $this->order_id = $source->purchase_id;
                $this->refund->purchase_id = $source->purchase_id;
                $this->refund->vendor_id = $source->vendor_id;
                $this->vendor_id = $source->vendor_id;
                $this->refund->discount_value = $source->discount_value;
                $this->refund->discount_type = $source->discount_type;
                $this->refund->note = $source->note;
                foreach ($source->products as $item) {
                    $this->products[$item->product_id] = [
                        'product_id' => $item->product_id, 'purchase_id' => $source->purchase_id,
                        'amount' => $item->amount, 'price' => $item->price,
                        'value' => $item->value, 'note' => $item->note,
                        'product' => $item->product?->toArray(),
                    ];
                }
                $this->purchase = $this->order_id ? Purchase::find($this->order_id) : null;
                $this->updatedRefund();
                return;
            }

            if ($this->order_id) {
                $this->purchase = Purchase::with('products.product')->find($this->order_id);

                $this->refund->vendor_id = $this->purchase?->vendor_id;

                $this->products = [];
                foreach ($this->purchase->products as $item) {
                    $data = $item->toArray();
                    $product = $item->product;
                    $data['product'] = $product;
                    $data['product']['amount'] = $product->amount;
                    $this->products[$item->product_id] = $data;
                }

                $this->vendor_id = $this->refund->vendor_id;
            }
        }

        $this->updatedRefund();
    }

    public function selectProduct(int $id): void
    {
        $this->search = '';
        $this->lists['products'] = [];

        if (isset($this->products[$id]) && $this->products[$id]) {
            return;
        }

        $product = Product::findOrFail($id);

        $this->products[$id] = [
            'product_id' => $id,
            'amount' => 1,
            'price' => $product->cost,
            'value' => $product->cost,
            'note' => null,
            'product' => array_merge($product->toArray(), ['amount' => $product->amount]),
        ];

        $this->updatedRefund();
    }

    public function removeProduct($id): void
    {
        // Block removal on completed purchase returns for users without delete permission
        if (($this->refund->status ?? '') === 'success') {
            $user = auth()->user();
            if (! $user?->hasRole('admin') && ! $user?->can('vendors.refunds.delete')) {
                session()->flash('error', __('Không thể xóa sản phẩm trên phiếu đã hoàn thành.'));

                return;
            }
        }

        unset($this->products[$id]);
    }

    #[On('import-refund-products')]
    public function importProducts(array $products): void
    {
        foreach ($products as $id => $productData) {
            // An opened refund is pre-filled from the purchase. Imported rows
            // must replace those values, otherwise Excel appears to import
            // successfully while the quantities on screen stay unchanged.
            $this->products[$id] = array_merge(
                $this->products[$id] ?? [],
                $productData,
                ['product_id' => (int) $id, 'purchase_id' => $this->order_id]
            );
        }
        $this->updatedRefund();
    }

    protected function validationAttributes(): array
    {
        return [
            'refund.code' => trans('modules/vendor::purchase.refund.code'),
            'refund.branch_id' => trans('Chi nhánh'),
            'refund.vendor_id' => trans('modules/vendor::vendor.name'),
            'refund.user_created_id' => trans('Người tạo'),
        ];
    }

    public function save(string $status)
    {
        $this->authorize($this->refund_id ? 'vendors.refunds.edit' : 'vendors.refunds.create');
        $this->refund->status = $status;
        $this->refund->vendor_id = $this->vendor_id ?: null;
        $this->refund->purchase_id = $this->order_id ?: $this->refund->purchase_id;

        if (empty($this->refund->code)) {
            $this->refund->code = code_generate('THN', Refund::max('id'));
        }

        if (empty($this->refund->branch_id)) {
            $this->refund->branch_id = user_branch();
        }

        if (empty($this->refund->user_created_id)) {
            $this->refund->user_created_id = auth()->id();
        }

        $this->validate(
            $this->rules(),
            [],
            $this->validationAttributes()
        );

        try {
            \Illuminate\Support\Facades\DB::transaction(function () {
                $previousLines = [];
                // --- Revert previous state if editing an existing successful refund ---
                if ($this->refund->exists) {
                    $originalRefund = Refund::with(['products.product', 'purchase'])->lockForUpdate()->findOrFail($this->refund->id);
                    if ($originalRefund && in_array($originalRefund->status, ['success', 'completed', 'paid'])) {
                        foreach ($originalRefund->products as $line) {
                            $previousLines[] = ['product_id'=>$line->product_id, 'branch_id'=>$originalRefund->branch_id, 'amount'=>$line->amount, 'increase'=>false];
                        }

                        // 3. Revert Vendor Stats
                        if ($originalRefund->vendor_id && $originalRefund->purchase?->status === 'success') {
                            $vendor = Vendor::find($originalRefund->vendor_id);
                            if ($vendor) {
                                $vendor->increment('debt', ((float) $originalRefund->value));
                                $vendor->increment('total', $originalRefund->value);
                            }
                        }
                    }
                }
                // -----------------------------------------------------------------------

                $this->refund->save();
                $newLines = $this->refund->status === 'success'
                    ? array_map(fn ($line) => ['product_id'=>$line['product_id'], 'branch_id'=>$this->refund->branch_id, 'amount'=>$line['amount'], 'increase'=>false], array_values($this->products))
                    : [];
                \Polirium\Modules\Product\Http\Support\DocumentInventorySupport::amendReceipt($this->refund, $previousLines, $newLines);

                $this->refund->products()->delete();

                foreach ($this->products as $key => $value) {
                    $product = $value['product'];
                    unset($value['product']);
                    $value['vendor_purchase_refund_id'] = $this->refund->id;
                    $value['purchase_id'] = $this->order_id;
                    RefundProduct::create($value);

                }

                if ($this->refund->status === 'success' && $this->refund->vendor_id) {
                    if ($this->purchase?->status === 'success') {
                        $vendor = Vendor::find($this->refund->vendor_id);
                        if ($vendor) {
                            $vendor->decrement('debt', ((float) $this->refund->value));
                            $vendor->decrement('total', $this->refund->value);
                        }
                    }
                }

                if ($this->refund->status === 'success' && $this->purchase) {
                    $this->purchase->status = 'refund';
                    $this->purchase->save();
                }
            });
        } catch (\Exception $e) {
            \Log::error('RefundComponent save error', [
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString(),
            ]);
            // Keep the user on the form so stock/validation failures can be
            // corrected. The transaction has already rolled back at this point.
            $this->addError('products', 'Không thể hoàn thành phiếu trả: ' . $e->getMessage());
            return;
        }

        return redirect(route('vendors.purchases.list-refunds'));
    }

    public function availableRefundStock(int $productId): int
    {
        $productType = $this->products[$productId]['product']['type']
            ?? Product::whereKey($productId)->value('type');

        if ($productType === 'service') {
            return PHP_INT_MAX;
        }

        $branchId = (int) ($this->refund->branch_id ?: user_branch());

        $available = (int) DB::table('product_branches')
            ->where('product_id', $productId)
            ->where('branch_id', $branchId)
            ->value('qty');

        if ($this->refund->exists && in_array($this->refund->status, ['success', 'completed', 'paid'], true)) {
            $available += $this->appliedRefundStockDelta($productId, $branchId);
        }

        return $available;
    }

    private function validateRefundStockAvailability(): void
    {
        $errors = [];

        foreach ($this->products as $key => $item) {
            $productId = (int) ($item['product_id'] ?? $key);
            $amount = (int) ($item['amount'] ?? 0);

            if ($productId <= 0 || $amount <= 0) {
                continue;
            }

            $available = $this->availableRefundStock($productId);

            if ($available === PHP_INT_MAX || $amount <= $available) {
                continue;
            }

            $productName = $item['product']['name']
                ?? Product::whereKey($productId)->value('name')
                ?? "#{$productId}";

            $errors["products.{$key}.amount"] = trans(
                'Số lượng trả hàng nhập của :product không được vượt quá tồn kho hiện tại (:available).',
                ['product' => $productName, 'available' => $available]
            );
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    private function appliedRefundStockDelta(int $productId, int $branchId): int
    {
        $logs = ProductLog::query()
            ->where('productable_type', Refund::class)
            ->where('productable_id', $this->refund->id)
            ->where('product_id', $productId)
            ->where('branch_id', $branchId)
            ->get(['amount_before', 'amount_after']);

        if ($logs->isNotEmpty()) {
            return $logs->sum(fn (ProductLog $log) => abs((int) $log->amount_after - (int) $log->amount_before));
        }

        return (int) RefundProduct::query()
            ->where('vendor_purchase_refund_id', $this->refund->id)
            ->where('product_id', $productId)
            ->value('amount');
    }

    private function revertRefundStock(Refund $refund): void
    {
        $logs = ProductLog::query()
            ->where('productable_type', Refund::class)
            ->where('productable_id', $refund->id)
            ->get();

        if ($logs->isNotEmpty()) {
            foreach ($logs as $log) {
                $delta = abs((int) $log->amount_after - (int) $log->amount_before);

                if ($delta <= 0) {
                    continue;
                }

                change_product_amount(
                    (int) $log->product_id,
                    $delta,
                    $log->direction === 'out',
                    $log->branch_id ?: $refund->branch_id
                );
            }

            return;
        }

        foreach ($refund->products as $item) {
            change_product_amount($item->product_id, $item->amount, true, $refund->branch_id);
        }
    }
}
