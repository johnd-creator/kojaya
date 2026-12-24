<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class CooperativeDuesInvoice extends Model
{
    use SoftDeletes;

    public const STATUS_UNPAID = 'UNPAID';

    public const STATUS_PARTIAL = 'PARTIAL';

    public const STATUS_PAID = 'PAID';

    public const STATUS_VOID = 'VOID';

    public const STATUS_FAILED = 'FAILED';

    public const DUE_TIMEZONE = 'Asia/Jakarta';

    public const FAILED_PAYMENT_MESSAGE = 'Iuran simpanan wajib sudah melewati batas pembayaran tanggal 5 dan dinyatakan gagal bayar, sehingga tidak dapat dibayar lagi.';

    protected $fillable = [
        'cooperative_member_id',
        'cooperative_contribution_type_id',
        'period',
        'amount',
        'paid_amount',
        'due_date',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'due_date' => 'date',
            'deleted_at' => 'datetime',
        ];
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(CooperativeMember::class, 'cooperative_member_id');
    }

    public function contributionType(): BelongsTo
    {
        return $this->belongsTo(CooperativeContributionType::class, 'cooperative_contribution_type_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(CooperativePayment::class);
    }

    public function scopeForActiveMembers(Builder $query): Builder
    {
        return $query->whereHas('member', fn (Builder $memberQuery) => $memberQuery->active());
    }

    public function scopeForSavingsDues(Builder $query): Builder
    {
        return $query->whereHas('contributionType', fn (Builder $typeQuery) => $typeQuery->savingsDues());
    }

    public function isSavingsDues(): bool
    {
        return (bool) $this->contributionType?->isSavingsDues();
    }

    public function isWajibDues(): bool
    {
        $type = $this->relationLoaded('contributionType')
            ? $this->contributionType
            : $this->contributionType()->first();

        if (! $type) {
            return false;
        }

        return strtoupper((string) $type->code) === 'WAJIB'
            || strtoupper((string) $type->category) === 'WAJIB';
    }

    public function isPastDueForWajib(?CarbonImmutable $asOf = null): bool
    {
        if (! $this->isWajibDues() || $this->due_date === null) {
            return false;
        }

        $today = ($asOf ?? CarbonImmutable::now(self::DUE_TIMEZONE))
            ->setTimezone(self::DUE_TIMEZONE)
            ->toDateString();

        return $this->due_date->toDateString() < $today;
    }

    public function isFailedDues(): bool
    {
        return $this->status === self::STATUS_FAILED;
    }

    public function scopeOverdueWajib(Builder $query, ?CarbonImmutable $asOf = null): Builder
    {
        $today = ($asOf ?? CarbonImmutable::now(self::DUE_TIMEZONE))
            ->setTimezone(self::DUE_TIMEZONE)
            ->toDateString();

        return $query
            ->whereIn('status', [self::STATUS_UNPAID, self::STATUS_PARTIAL])
            ->whereNotNull('due_date')
            ->whereDate('due_date', '<', $today)
            ->whereHas('contributionType', function (Builder $typeQuery): void {
                $typeQuery->where('code', 'WAJIB')
                    ->orWhere('category', 'WAJIB');
            });
    }
}
