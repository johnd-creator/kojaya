<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CooperativeAdvancePayment extends Model
{
    use \Illuminate\Database\Eloquent\Factories\HasFactory;

    protected $guarded = ['id'];

    protected $hidden = ['proof_path', 'request_hash', 'idempotency_key'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'allocations' => 'array', 'paid_at' => 'date:Y-m-d', 'cancelled_at' => 'datetime'];
    }

    public function member(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(CooperativeMember::class, 'cooperative_member_id');
    }

    public function payments(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(CooperativePayment::class);
    }

    public function organization(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function contributionType(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(CooperativeContributionType::class, 'cooperative_contribution_type_id');
    }
}
