<?php

namespace Polirium\Modules\Customer\Http\Model;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Polirium\Core\Base\Http\Models\BaseModel;
use Polirium\Core\Base\Http\Models\Branch\Branch;
use Polirium\Core\Base\Http\Models\District;
use Polirium\Core\Base\Http\Models\Province;
use Polirium\Core\Base\Http\Models\User;
use Polirium\Core\Base\Http\Models\Ward;

class Customer extends BaseModel
{
    protected $table = 'customers';

    public function scopeSearchContact(Builder $query, string $term): Builder
    {
        $term = trim($term);
        $digits = preg_replace('/\D+/', '', $term);
        $phones = $digits !== '' && preg_match('/^[\d\s+().\-\/]+$/u', $term) ? [$digits] : [];
        if (strlen($digits) >= 9 && $phones !== []) {
            if (str_starts_with($digits, '0')) {
                $phones[] = '84' . substr($digits, 1);
            } elseif (str_starts_with($digits, '84')) {
                $phones[] = '0' . substr($digits, 2);
            }
        }

        return $query->where(function (Builder $search) use ($term, $phones) {
            foreach (['name', 'code', 'email', 'phone', 'phone2'] as $field) {
                $search->orWhere($this->qualifyColumn($field), 'like', '%' . $term . '%');
            }
            foreach (['phone', 'phone2'] as $field) {
                $column = $search->getQuery()->getGrammar()->wrap($this->qualifyColumn($field));
                $expression = "COALESCE({$column}, '')";
                $bindings = [];
                foreach ([' ', '.', '-', '(', ')', '+', '/', "\t", "\n", "\r", "\u{00A0}"] as $separator) {
                    $expression = "REPLACE({$expression}, ?, '')";
                    $bindings[] = $separator;
                }
                foreach ($phones as $phone) {
                    $search->orWhereRaw("{$expression} LIKE ?", [...$bindings, '%' . $phone . '%']);
                }
            }
        });
    }

    protected $fillable = [
        'uuid',
        'code',
        'name',
        'phone',
        'phone2',
        'birthday',
        'sex',
        'address',
        'province_id',
        'district_id',
        'ward_id',
        'type',
        'company',
        'vat',
        'email',
        'facebook',
        'note',
        'status',
        'user_id',
        'branch_id',
    ];

    public function getGenderAttribute()
    {
        return match ((int) $this->sex) {
            1 => trans('modules/customer::customer.female'),
            default => trans('modules/customer::customer.male'),
        };
    }

    public function getProvinceDistrictWardAttribute()
    {
        return "{$this->province->name} - {$this->district->name} - {$this->ward->name}";
    }

    /**
     * The customerGroups that belong to the Customer
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsToMany
     */
    public function customerGroups(): BelongsToMany
    {
        return $this->belongsToMany(CustomerGroup::class, 'customers_pivot_groups', 'customer_id', 'customer_group_id')
        ->withTimestamps()
        ->withPivot(['id']);
    }

    /**
     * Get the user that owns the CustomerGroup
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id')->withoutGlobalScope(\Illuminate\Database\Eloquent\SoftDeletingScope::class);
    }

    /**
     * Get the branch that owns the Customer
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    /**
     * Get the province that owns the Branch
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function province(): BelongsTo
    {
        return $this->belongsTo(Province::class, 'province_id')->withDefault(['name' => null]);
    }

    /**
     * Get the district that owns the Branch
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function district(): BelongsTo
    {
        return $this->belongsTo(District::class, 'district_id')->withDefault(['name' => null]);
    }

    /**
     * Get the ward that owns the Branch
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function ward(): BelongsTo
    {
        return $this->belongsTo(Ward::class, 'ward_id')->withDefault(['name' => null]);
    }
}
