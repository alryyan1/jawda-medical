<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $requested_service_id
 * @property float $amount
 * @property string|null $reason
 * @property int $requested_by
 * @property int|null $payment_method_id
 * @property int|null $applied_by
 * @property \Illuminate\Support\Carbon|null $applied_at
 * @property int|null $shift_id
 */
class RequestedServiceRefund extends Model
{
    use HasFactory;

    protected $fillable = [
        'requested_service_id',
        'amount',
        'reason',
        'requested_by',
        'payment_method_id',
        'applied_by',
        'applied_at',
        'shift_id',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'applied_at' => 'datetime',
    ];

    public function requestedService(): BelongsTo
    {
        return $this->belongsTo(RequestedService::class);
    }

    public function requestedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function appliedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'applied_by');
    }

    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class);
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->whereNull('applied_at');
    }

    public function scopeApplied(Builder $query): Builder
    {
        return $query->whereNotNull('applied_at');
    }
}
