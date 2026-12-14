<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property int $id
 * @property int $doctorvisits_id
 * @property int $service_id
 * @property int|null $tooth_id
 * @property int $user_id
 * @property int|null $user_deposited
 * @property int $doctor_id
 * @property string $price
 * @property string $amount_paid
 * @property string $endurance
 * @property bool $is_paid
 * @property string $discount
 * @property bool $bank
 * @property int $count
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property string $doctor_note
 * @property string $nurse_note
 * @property bool $done
 * @property bool $approval
 * @property int $discount_per
 * @property-read \App\Models\User|null $depositUser
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\RequestedServiceDeposit> $deposits
 * @property-read int|null $deposits_count
 * @property-read \App\Models\DoctorVisit $doctorVisit
 * @property-read float $balance
 * @property-read float $net_payable_by_patient
 * @property-read float $total_price
 * @property-read float $total_cost
 * @property-read \App\Models\Doctor $performingDoctor
 * @property-read \App\Models\User $requestingUser
 * @property-read \App\Models\Service $service
 *
 * @method static \Database\Factories\RequestedServiceFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder|RequestedService newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|RequestedService newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|RequestedService query()
 * @method static \Illuminate\Database\Eloquent\Builder|RequestedService whereAmountPaid($value)
 * @method static \Illuminate\Database\Eloquent\Builder|RequestedService whereApproval($value)
 * @method static \Illuminate\Database\Eloquent\Builder|RequestedService whereBank($value)
 * @method static \Illuminate\Database\Eloquent\Builder|RequestedService whereCount($value)
 * @method static \Illuminate\Database\Eloquent\Builder|RequestedService whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|RequestedService whereDiscount($value)
 * @method static \Illuminate\Database\Eloquent\Builder|RequestedService whereDiscountPer($value)
 * @method static \Illuminate\Database\Eloquent\Builder|RequestedService whereDoctorId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|RequestedService whereDoctorNote($value)
 * @method static \Illuminate\Database\Eloquent\Builder|RequestedService whereDoctorvisitsId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|RequestedService whereDone($value)
 * @method static \Illuminate\Database\Eloquent\Builder|RequestedService whereEndurance($value)
 * @method static \Illuminate\Database\Eloquent\Builder|RequestedService whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|RequestedService whereIsPaid($value)
 * @method static \Illuminate\Database\Eloquent\Builder|RequestedService whereNurseNote($value)
 * @method static \Illuminate\Database\Eloquent\Builder|RequestedService wherePrice($value)
 * @method static \Illuminate\Database\Eloquent\Builder|RequestedService whereServiceId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|RequestedService whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|RequestedService whereUserDeposited($value)
 * @method static \Illuminate\Database\Eloquent\Builder|RequestedService whereUserId($value)
 *
 * @mixin \Eloquent
 */
class RequestedService extends Model
{
    use HasFactory;

    protected $table = 'requested_services';

    protected $fillable = [
        'doctorvisits_id', // Or 'doctor_visit_id'
        'service_id',
        'tooth_id',
        'user_id',
        'user_deposited',
        'doctor_id',
        'price',
        'amount_paid',
        'endurance',
        'is_paid',
        'discount',
        'discount_per',
        'bank', // This 'bank' field indicates if the *last or primary* payment was bank. Individual deposits have their own is_bank.
        'payment_method_id',
        'count',
        'doctor_note',
        'nurse_note',
        'done',
        'done_by_user_id',
        'done_at',
        'approval',
        'refunded_at',
    ];

    protected $casts = [
        'tooth_id' => 'integer',
        'price' => 'decimal:2',
        'amount_paid' => 'decimal:2',
        'endurance' => 'decimal:2',
        'is_paid' => 'boolean',
        'discount' => 'decimal:2',
        'discount_per' => 'integer',
        'bank' => 'boolean',
        'count' => 'integer',
        'done' => 'boolean',
        'done_at' => 'datetime',
        'approval' => 'boolean',
        'refunded_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    // Relationships

    public function doctorVisit()
    {
        // Ensure this FK name matches your DB schema for requested_services table
        return $this->belongsTo(DoctorVisit::class, 'doctorvisits_id');
    }

    public function service()
    {
        return $this->belongsTo(Service::class);
    }

    public function requestingUser()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function depositUser() // User who made the last/main deposit perhaps
    {
        return $this->belongsTo(User::class, 'user_deposited');
    }

    public function doneByUser()
    {
        return $this->belongsTo(User::class, 'done_by_user_id');
    }

    public function performingDoctor()
    {
        return $this->belongsTo(Doctor::class, 'doctor_id');
    }

    /**
     * Get all payment deposits made for this requested service.
     */
    public function deposits() // <-- THE MISSING RELATIONSHIP
    {
        return $this->hasMany(RequestedServiceDeposit::class, 'requested_service_id');
    }

    public function paymentMethod()
    {
        return $this->belongsTo(PaymentMethod::class);
    }

    public function diagnosis()
    {
        return $this->hasOne(RequestedServiceDiagnosis::class, 'requested_service_id');
    }

    public function costs()
    {
        return $this->hasMany(RequestedServiceCost::class, 'requested_service_id');
    }

    public function refundRequests(): HasMany
    {
        return $this->hasMany(RequestedServiceRefund::class);
    }

    public function pendingRefundRequest(): HasOne
    {
        return $this->hasOne(RequestedServiceRefund::class)->pending()->latestOfMany();
    }

    public function scopeNotRefunded($query)
    {
        return $query->whereNull('refunded_at');
    }

    /**
     * Total bank deposits for this requested service. Uses the eager-loaded
     * `bank_deposits_sum` aggregate when available to avoid a query per
     * service (this is invoked for every service in a doctor shift report).
     */
    public function totalDepositsBank(): float
    {
        if (array_key_exists('bank_deposits_sum', $this->attributes)) {
            return (float) ($this->attributes['bank_deposits_sum'] ?? 0);
        }

        return (float) $this->deposits()->where('is_bank', 1)->sum('amount');
    }

    /**
     * Total cash deposits for this requested service. Uses the eager-loaded
     * `cash_deposits_sum` aggregate when available — see totalDepositsBank().
     */
    public function totalDepositsCash(): float
    {
        if (array_key_exists('cash_deposits_sum', $this->attributes)) {
            return (float) ($this->attributes['cash_deposits_sum'] ?? 0);
        }

        return (float) $this->deposits()->where('is_bank', 0)->sum('amount');
    }

    /**
     * Total cost recorded against this requested service (sum of requested_service_costs.amount).
     */
    public function getTotalCostAttribute(): float
    {
        if (array_key_exists('costs_sum_amount', $this->attributes)) {
            return (float) ($this->attributes['costs_sum_amount'] ?? 0);
        }

        return (float) $this->costs()->sum('amount');
    }
    // Accessors

    public function getTotalPriceAttribute(): float
    {
        return (float) $this->price * (int) ($this->count ?? 1);
    }

    /**
     * Calculates the net amount payable by the patient after discounts and company endurance.
     */
    public function getNetPayableByPatientAttribute(): float
    {
        $totalPrice = $this->total_price; // Uses accessor

        $discountAmountFixed = (float) $this->discount;
        $discountAmountPercentage = ($totalPrice * (int) ($this->discount_per ?? 0)) / 100;
        $totalDiscount = $discountAmountFixed + $discountAmountPercentage;

        $amountAfterDiscount = $totalPrice - $totalDiscount;

        $enduranceAmount = 0;
        // To apply endurance conditionally, we need patient context.
        // This requires the doctorVisit and its patient relation to be loaded.
        // $patient = $this->doctorVisit?->patient; // Make sure doctorVisit is loaded
        // if ($patient && $patient->company_id) {
        //     $enduranceAmount = (float) $this->endurance;
        // }
        // For simplicity in the model accessor, if endurance is set, we assume it applies.
        // The controller or service layer should ensure `endurance` is correctly set based on patient type.
        $enduranceAmount = (float) $this->endurance;

        return $amountAfterDiscount - $enduranceAmount;
    }

    public function getBalanceAttribute(): float
    {
        // Net payable by patient (after their discounts and company endurance)
        $netPatientOwes = $this->net_payable_by_patient; // Uses accessor

        return $netPatientOwes - (float) $this->amount_paid;
    }

    /**
     * Total deposits for this requested service — this backs the `amount_paid`
     * accessor override below, so it runs on every access to that attribute.
     * Uses the eager-loaded `deposits_sum_amount` aggregate when available to
     * avoid a query per service.
     */
    public function totalDeposits(): float
    {
        if (array_key_exists('deposits_sum_amount', $this->attributes)) {
            return (float) ($this->attributes['deposits_sum_amount'] ?? 0);
        }

        return (float) $this->deposits()->sum('amount');
    }

    public function getAttributeValue($key)
    {
        if ($key === 'amount_paid') {
            return $this->totalDeposits();
        }

        return parent::getAttributeValue($key);
    }

    /**
     * Total of applied refunds against this service. Reconstructs the amount
     * actually collected before a refund, since applying a refund clears the
     * underlying deposits (zeroing amount_paid) — financial reports for a
     * shift need to show what was really paid and what was refunded
     * separately, rather than a figure that silently reads as "never paid".
     * Uses the eager-loaded `applied_refunds_sum` aggregate when available to
     * avoid a query per service (mirrors totalDeposits()).
     */
    public function totalAppliedRefunds(): float
    {
        if (array_key_exists('applied_refunds_sum', $this->attributes)) {
            return (float) ($this->attributes['applied_refunds_sum'] ?? 0);
        }

        return (float) $this->refundRequests()->applied()->sum('amount');
    }
}
