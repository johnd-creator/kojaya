<?php

namespace Tests\Feature\Cooperative;

use App\Models\CooperativeContributionType;
use App\Models\CooperativeDuesInvoice;
use App\Models\CooperativeMember;
use App\Models\CooperativePeriodLock;
use App\Models\MemberPaymentIntent;
use App\Models\Organization;
use App\Models\User;
use App\Services\Cooperative\AdvancePaymentService;
use App\Services\Cooperative\CooperativeHeadOfficeResolver;
use App\Services\Cooperative\CooperativePaymentService;
use App\Services\Cooperative\DuesGenerationService;
use App\Services\Cooperative\SavingsSummaryService;
use Carbon\CarbonImmutable;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class OverdueMandatoryDuesFailureTest extends TestCase
{
    use RefreshDatabase;

    private CooperativeContributionType $wajibType;

    private CooperativeContributionType $pokokType;

    protected function setUp(): void
    {
        parent::setUp();

        $this->wajibType = CooperativeContributionType::query()->create([
            'code' => 'WAJIB',
            'name' => 'Simpanan Wajib',
            'category' => 'WAJIB',
            'default_amount' => 50000,
            'frequency' => 'MONTHLY',
            'is_active' => true,
        ]);

        $this->pokokType = CooperativeContributionType::query()->create([
            'code' => 'POKOK',
            'name' => 'Simpanan Pokok',
            'category' => 'POKOK',
            'default_amount' => 100000,
            'frequency' => 'ONCE',
            'is_active' => true,
        ]);
    }

    public function test_command_marks_overdue_wajib_as_failed_only_after_the_fifth(): void
    {
        $member = CooperativeMember::factory()->active()->create([
            'joined_at' => '2026-09-01',
            'tanggal_aktif' => '2026-09-01',
        ]);

        $unpaidWajib = CooperativeDuesInvoice::query()->create([
            'cooperative_member_id' => $member->id,
            'cooperative_contribution_type_id' => $this->wajibType->id,
            'period' => '2026-10',
            'amount' => 50000,
            'paid_amount' => 0,
            'due_date' => '2026-11-05',
            'status' => 'UNPAID',
        ]);

        $partialWajib = CooperativeDuesInvoice::query()->create([
            'cooperative_member_id' => $member->id,
            'cooperative_contribution_type_id' => $this->wajibType->id,
            'period' => '2026-09',
            'amount' => 50000,
            'paid_amount' => 20000,
            'due_date' => '2026-10-05',
            'status' => 'PARTIAL',
        ]);

        $paidWajib = CooperativeDuesInvoice::query()->create([
            'cooperative_member_id' => $member->id,
            'cooperative_contribution_type_id' => $this->wajibType->id,
            'period' => '2026-08',
            'amount' => 50000,
            'paid_amount' => 50000,
            'due_date' => '2026-09-05',
            'status' => 'PAID',
        ]);

        $pokok = CooperativeDuesInvoice::query()->create([
            'cooperative_member_id' => $member->id,
            'cooperative_contribution_type_id' => $this->pokokType->id,
            'period' => '2026-09',
            'amount' => 100000,
            'paid_amount' => 0,
            'due_date' => '2026-09-10',
            'status' => 'UNPAID',
        ]);

        // On the due date itself (2026-11-05 23:59:59 WIB = 16:59:59 UTC), October dues are NOT failed yet.
        $this->travelTo(CarbonImmutable::parse('2026-11-05 23:59:59', 'Asia/Jakarta')->utc());
        $this->artisan('cooperative:fail-overdue-dues')->assertSuccessful();

        $this->assertSame('UNPAID', $unpaidWajib->refresh()->status);
        $this->assertSame('FAILED', $partialWajib->refresh()->status);
        $this->assertSame('PAID', $paidWajib->refresh()->status);
        $this->assertSame('UNPAID', $pokok->refresh()->status);

        // Immediately at midnight WIB (2026-11-06 00:00:00 WIB = 2026-11-05 17:00:00 UTC), October dues become FAILED.
        $this->travelTo(CarbonImmutable::parse('2026-11-06 00:00:00', 'Asia/Jakarta')->utc());
        $this->artisan('cooperative:fail-overdue-dues')->assertSuccessful();

        $this->assertSame('FAILED', $unpaidWajib->refresh()->status);
        $this->assertSame('0.00', (string) $unpaidWajib->paid_amount);
        $this->assertDatabaseCount('cooperative_payments', 0);
        $this->assertDatabaseCount('cooperative_ledger_entries', 0);

        $summary = app(SavingsSummaryService::class)->summary($member);
        $this->assertSame(0.0, (float) $summary['total_balance']);
    }

    private function overdueCase(string $status = 'FAILED'): array
    {
        Storage::fake('local');
        $this->seed(RolePermissionSeeder::class);
        $this->travelTo(CarbonImmutable::parse('2026-11-06 00:01:00', 'Asia/Jakarta'));
        $actor = User::factory()->create(['organization_id' => Organization::factory()->create()->id]);
        $actor->assignRole('System Admin');
        $member = CooperativeMember::factory()->active()->create(['organization_id' => Organization::factory()->create()->id]);
        $invoice = CooperativeDuesInvoice::create([
            'cooperative_member_id' => $member->id,
            'cooperative_contribution_type_id' => $this->wajibType->id,
            'period' => '2026-10', 'due_date' => '2026-11-05',
            'amount' => 50000, 'paid_amount' => 10000, 'status' => $status,
        ]);

        return [$actor, $invoice, route('cooperative.dues.settle-overdue', $invoice), [
            'organization_id' => $member->organization_id, 'member_id' => $member->id,
            'amount' => 40000, 'payment_method' => 'CASH', 'reason' => 'Setoran susulan di loket',
        ]];
    }

    public function test_system_admin_collects_only_the_remaining_balance_in_the_members_organization_once(): void
    {
        [$actor, $invoice, $url, $data] = $this->overdueCase();
        $this->actingAs($actor)->get(route('cooperative.dues.index', ['period' => '2026-10', 'status' => 'FAILED']))
            ->assertOk()->assertInertia(fn ($page) => $page
            ->where('invoices.data.0.can_settle_overdue', true)
            ->where('invoices.data.0.member.organization.id', $data['organization_id']));
        $this->post($url, $data)->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame('PAID', $invoice->refresh()->status);
        $this->assertSame('50000.00', $invoice->paid_amount);
        $this->post($url, $data)->assertSessionHasErrors('amount');
        $this->assertDatabaseCount('cooperative_payments', 1);
        $this->assertDatabaseCount('cooperative_receipts', 1);
        $this->assertDatabaseCount('cooperative_ledger_entries', 1);
        $this->assertDatabaseHas('cooperative_ledger_entries', [
            'organization_id' => $data['organization_id'], 'cooperative_member_id' => $data['member_id'],
            'credit' => 40000, 'period' => '2026-10',
        ]);
        $this->assertStringNotContainsString($data['reason'], $invoice->member->ledgerEntries()->sole()->description);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'payment.approved', 'organization_id' => $data['organization_id'],
            'user_id' => $actor->id, 'reason' => $data['reason'],
        ]);
    }

    public function test_overdue_collection_rejects_other_roles_stale_context_and_locked_periods(): void
    {
        [$actor, $invoice, $url, $data] = $this->overdueCase();
        $admin = User::factory()->create(['organization_id' => $data['organization_id']]);
        $admin->assignRole('Admin Koperasi');
        $this->actingAs($admin)->post($url, $data)->assertForbidden();
        $admin->syncRoles(['Admin Pusat']);
        $this->actingAs($admin)->post($url, $data)->assertForbidden();
        $this->actingAs($actor)->post($url, ['reason' => '', 'payment_method' => 'TRANSFER'] + $data)
            ->assertSessionHasErrors(['reason', 'reference_no']);
        $this->post($url, ['amount' => 50000] + $data)->assertSessionHasErrors('amount');
        $this->post($url, ['organization_id' => $actor->organization_id] + $data)->assertSessionHasErrors('amount');
        CooperativePeriodLock::create(['period' => '2026-10', 'module' => 'COOPERATIVE', 'status' => 'LOCKED', 'locked_at' => now(), 'locked_by' => $actor->id]);
        $this->post($url, $data)->assertSessionHasErrors('period');
        $this->assertSame('FAILED', $invoice->refresh()->status);
        $this->assertDatabaseCount('cooperative_payments', 0);
        $this->assertDatabaseCount('cooperative_receipts', 0);
        $this->assertDatabaseCount('cooperative_ledger_entries', 0);
    }

    public function test_late_action_starts_at_midnight_wib_even_before_scheduler(): void
    {
        [$actor, $invoice, $url, $data] = $this->overdueCase('PARTIAL');
        $this->travelTo(CarbonImmutable::parse('2026-11-05 23:59:59', 'Asia/Jakarta'));
        $this->actingAs($actor)->post($url, $data)->assertSessionHasErrors('amount');
        $this->travelTo(CarbonImmutable::parse('2026-11-06 00:00:00', 'Asia/Jakarta'));
        $this->post($url, ['payment_method' => 'TRANSFER', 'reference_no' => 'TRF-1'] + $data)->assertSessionHas('success');
        $this->assertDatabaseHas('cooperative_payments', ['payment_method' => 'TRANSFER', 'reference_no' => 'TRF-1']);
        $this->assertSame('PAID', $invoice->refresh()->status);
    }

    public function test_pending_gateway_and_manual_payments_block_late_collection(): void
    {
        [$actor, $invoice, $url, $data] = $this->overdueCase();
        $intent = MemberPaymentIntent::factory()->create([
            'cooperative_member_id' => $data['member_id'], 'payable_type' => MemberPaymentIntent::PAYABLE_DUES_INVOICE,
            'payable_id' => $invoice->id, 'gateway_status' => 'PENDING',
        ]);
        $this->actingAs($actor)->post($url, $data)->assertSessionHasErrors('payment');
        $intent->update(['gateway_status' => 'EXPIRED']);
        $invoice->payments()->create([
            'cooperative_member_id' => $data['member_id'], 'amount' => 40000,
            'payment_method' => 'TRANSFER', 'paid_at' => '2026-11-05', 'status' => 'PENDING',
        ]);
        $this->post($url, $data)->assertSessionHasErrors('payment');
        $this->assertSame('FAILED', $invoice->refresh()->status);
        $this->assertDatabaseCount('cooperative_ledger_entries', 0);
    }

    public function test_scheduler_registers_fail_overdue_dues_command_daily(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn ($event): bool => str_contains($event->command ?? '', 'cooperative:fail-overdue-dues'));

        $this->assertNotNull($event);
        $this->assertSame('0 0 * * *', $event->expression);
        $this->assertSame('Asia/Jakarta', $event->timezone);
    }

    public function test_past_due_and_failed_wajib_invoices_cannot_be_paid_across_services_and_endpoints(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $organization = app(CooperativeHeadOfficeResolver::class)->resolve();

        $admin = User::factory()->create(['organization_id' => $organization->id]);
        $admin->assignRole('Admin Koperasi');

        $memberUser = User::factory()->create(['organization_id' => $organization->id]);
        $memberUser->assignRole('Anggota');

        $member = CooperativeMember::factory()->active()->create([
            'organization_id' => $organization->id,
            'user_id' => $memberUser->id,
            'joined_at' => '2026-10-01',
            'tanggal_aktif' => '2026-10-01',
        ]);

        // Mark overdue mandatory dues as FAILED via the scheduled command.
        $this->travelTo(CarbonImmutable::parse('2026-11-06 09:00:00'));

        $invoice = CooperativeDuesInvoice::query()->create([
            'cooperative_member_id' => $member->id,
            'cooperative_contribution_type_id' => $this->wajibType->id,
            'period' => '2026-10',
            'amount' => 50000,
            'paid_amount' => 0,
            'due_date' => '2026-11-05',
            'status' => 'UNPAID',
        ]);

        app(DuesGenerationService::class)->markOverdueWajibAsFailed();
        $this->assertSame('FAILED', $invoice->refresh()->status);

        // 1. CooperativePaymentService::record() rejects payment.
        try {
            app(CooperativePaymentService::class)->record([
                'cooperative_member_id' => $member->id,
                'cooperative_dues_invoice_id' => $invoice->id,
                'cooperative_contribution_type_id' => $this->wajibType->id,
                'amount' => 50000,
                'payment_method' => 'CASH',
                'paid_at' => '2026-11-06',
            ], $admin);
            $this->fail('Expected ValidationException for overdue mandatory dues payment.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('cooperative_dues_invoice_id', $e->errors());
        }

        // 2. AdvancePaymentService::preview() rejects period covering failed dues.
        try {
            app(AdvancePaymentService::class)->preview([
                'cooperative_member_id' => $member->id,
                'cooperative_contribution_type_id' => $this->wajibType->id,
                'start_period' => '2026-10',
                'months' => 2,
            ], $admin);
            $this->fail('Expected ValidationException for advance payment including overdue dues.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('start_period', $e->errors());
        }

        // 3. Admin web markPaid skips/rejects overdue dues.
        $this->actingAs($admin)
            ->post(route('cooperative.dues.mark-paid'), [
                'invoice_ids' => [$invoice->id],
                'paid_at' => '2026-11-06',
                'payment_method' => 'CASH',
            ])
            ->assertRedirect()
            ->assertSessionHas('error', CooperativeDuesInvoice::FAILED_PAYMENT_MESSAGE);

        // 4. Admin API batch rejects overdue dues with 422.
        Sanctum::actingAs($admin, ['cooperative.payment.record']);
        $this->postJson('/api/v1/dues/payments/batch', [
            'invoice_ids' => [$invoice->id],
            'paid_at' => '2026-11-06',
            'payment_method' => 'CASH',
        ], ['Idempotency-Key' => 'test-overdue-batch-1'])
            ->assertStatus(422)
            ->assertJsonPath('message', CooperativeDuesInvoice::FAILED_PAYMENT_MESSAGE);

        // 5. Member API payment intent rejects overdue dues with 422.
        Sanctum::actingAs($memberUser, ['member:read', 'member:write']);
        $this->postJson("/api/v1/member/dues/invoices/{$invoice->id}/payment-intent", [], [
            'Idempotency-Key' => 'test-overdue-intent-1',
        ])->assertStatus(422)
            ->assertJsonPath('message', CooperativeDuesInvoice::FAILED_PAYMENT_MESSAGE);

        // 6. Member web portal savings displays FAILED statement and hides payable flag.
        $this->actingAs($memberUser)
            ->get(route('member.savings'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('wajibSummary.failed_invoices', 1)
                ->where('wajibSummary.open_invoices', 0)
                ->where('wajibSummary.outstanding_amount', 0)
                ->where('wajibInvoices.0.status', 'FAILED')
                ->where('wajibInvoices.0.status_label', 'Gagal dibayar')
                ->where('wajibInvoices.0.is_failed', true)
                ->where('wajibInvoices.0.is_payable', false)
            );

        // 7. Verify admin dues index stats exclude FAILED invoice from outstanding.
        $this->actingAs($admin)
            ->get(route('cooperative.dues.index', ['period' => '2026-10']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('stats.failed_count', 1)
                ->where('stats.total_outstanding', 0)
            );

        $this->assertDatabaseCount('cooperative_payments', 0);
        $this->assertDatabaseCount('cooperative_ledger_entries', 0);
    }
}
