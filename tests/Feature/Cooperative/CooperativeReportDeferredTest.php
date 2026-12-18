<?php

namespace Tests\Feature\Cooperative;

use App\Models\CooperativeContributionType;
use App\Models\CooperativeDuesInvoice;
use App\Models\CooperativeLedgerEntry;
use App\Models\CooperativeMember;
use App\Models\Organization;
use App\Models\PosTransaction;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CooperativeReportDeferredTest extends TestCase
{
    use DatabaseMigrations;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_cooperative_reports_page_has_deferred_summary(): void
    {
        $org = \App\Models\Organization::factory()->create();
        $user = User::factory()->create(['organization_id' => $org->id]);
        $user->givePermissionTo('view_cooperative_report');

        CooperativeMember::factory()->count(3)->create([
            'organization_id' => $org->id,
            'status' => 'ACTIVE',
        ]);

        $this->actingAs($user)
            ->get(route('cooperative.reports.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Cooperative/Reports')
                ->missing('history')
            );
    }

    public function test_history_excludes_other_organizations_and_uses_remaining_overdue_dues(): void
    {
        $org = Organization::factory()->create();
        $user = User::factory()->create(['organization_id' => $org->id]);
        $this->actingAs($user)->get(route('cooperative.reports.index'))->assertForbidden();
        $user->givePermissionTo('view_cooperative_report');
        $type = CooperativeContributionType::factory()->wajib(100000)->create();
        foreach ([$org, Organization::factory()->create()] as $index => $organization) {
            $member = CooperativeMember::factory()->create(['organization_id' => $organization->id]);
            CooperativeLedgerEntry::factory()->create([
                'organization_id' => $organization->id, 'cooperative_member_id' => $member->id,
                'credit' => 100000, 'posted_at' => today()->subDays(59),
            ]);
            PosTransaction::query()->create([
                'organization_id' => $organization->id, 'transaction_no' => 'HISTORY-'.$index,
                'cashier_id' => $index ? User::factory()->create(['organization_id' => $organization->id])->id : $user->id,
                'cooperative_member_id' => $member->id, 'subtotal' => 50000, 'total_amount' => 50000,
                'discount_amount' => 0, 'gross_profit' => 5000, 'sold_at' => now(), 'status' => 'COMPLETED',
            ]);
            foreach ([0, 30, 31, 60, 61] as $i => $age) {
                CooperativeDuesInvoice::query()->create([
                    'cooperative_member_id' => $member->id, 'cooperative_contribution_type_id' => $type->id,
                    'period' => today()->subMonthsNoOverflow($i)->format('Y-m'), 'amount' => 100000,
                    'paid_amount' => 25000, 'due_date' => today()->subDays($age), 'status' => 'PARTIAL',
                ]);
            }
        }

        $this->actingAs($user->fresh())->get(route('cooperative.reports.index'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->loadDeferredProps('summary', fn (Assert $page) => $page
                ->has('history.days', 60)
                ->where('history.days.0.deposits', fn ($amount) => (float) $amount === 100000.0)
                ->where('history.days.59.revenue', fn ($amount) => (float) $amount === 50000.0)
                ->where('history.days.1.revenue', '0')
                ->where('history.aging', fn ($values) => collect($values)->map(fn ($value) => (int) $value)->all() === [75000, 150000, 75000])
                ->where('history.shu', [])
            ));
    }

    public function test_cooperative_reports_loads_deferred_summary_data(): void
    {
        $org = \App\Models\Organization::factory()->create();
        $user = User::factory()->create(['organization_id' => $org->id]);
        $user->givePermissionTo('view_cooperative_report');

        CooperativeMember::factory()->count(3)->create([
            'organization_id' => $org->id,
            'status' => 'ACTIVE',
        ]);

        $this->actingAs($user)
            ->get(route('cooperative.reports.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Cooperative/Reports')
                ->loadDeferredProps('summary', fn (Assert $page) => $page
                    ->has('summary.active_members')
                    ->has('summary.saving_balance')
                    ->has('summary.member_credit_balance')
                    ->has('summary.unpaid_dues')
                    ->has('summary.today_sales')
                    ->has('summary.monthly_sales')
                    ->has('summary.low_stock_products')
                    ->has('summary.annual_pos_profit')
                    ->has('summary.annual_pos_points')
                    ->where('summary.active_members', 3)
                )
            );
    }
}
