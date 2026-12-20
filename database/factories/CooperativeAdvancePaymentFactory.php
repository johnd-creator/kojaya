<?php

namespace Database\Factories;

use App\Models\CooperativeAdvancePayment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CooperativeAdvancePayment>
 */
class CooperativeAdvancePaymentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'cooperative_member_id' => \App\Models\CooperativeMember::factory()->active(),
            'organization_id' => fn (array $attributes) => \App\Models\CooperativeMember::findOrFail($attributes['cooperative_member_id'])->organization_id,
            'user_id' => fn (array $attributes) => \App\Models\User::factory()->create(['organization_id' => $attributes['organization_id']])->id,
            'cooperative_contribution_type_id' => fn () => \App\Models\CooperativeContributionType::firstOrCreate(
                ['code' => 'WAJIB'], ['name' => 'Simpanan Wajib', 'category' => 'WAJIB', 'frequency' => 'MONTHLY', 'is_active' => true, 'default_amount' => '100000.00'],
            )->id,
            'idempotency_key' => (string) \Illuminate\Support\Str::uuid(),
            'request_hash' => str_repeat('0', 64),
            'start_period' => now()->format('Y-m'),
            'months' => 1,
            'amount' => '100000.00',
            'paid_at' => now()->toDateString(),
            'payment_method' => 'CASH',
            'status' => 'APPROVED',
            'allocations' => fn (array $attributes) => [['period' => $attributes['start_period'], 'amount_cents' => 10000000, 'paid_cents' => 0, 'remaining_cents' => 10000000, 'status' => 'NEW', 'invoice_id' => null]],
        ];
    }
}
