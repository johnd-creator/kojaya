<?php

namespace Tests\Feature\Cooperative;

use App\Models\CooperativeAdvancePayment;
use App\Models\CooperativeContributionType;
use App\Models\CooperativeDuesInvoice;
use App\Models\CooperativeLedgerEntry;
use App\Models\CooperativeMember;
use App\Models\CooperativePayment;
use App\Models\CooperativePeriodLock;
use App\Models\Organization;
use App\Models\User;
use App\Services\Cooperative\DuesGenerationService;
use Carbon\CarbonImmutable;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdvancePaymentTest extends TestCase
{
    use RefreshDatabase;

    protected User $operator;

    protected CooperativeMember $member;

    protected CooperativeContributionType $type;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        if (DB::connection()->getDriverName() === 'pgsql') {
            $this->assertSame('kojaya_test', DB::connection()->getDatabaseName());
        } else {
            $this->assertSame('sqlite', DB::connection()->getDriverName());
            $this->assertSame('', DB::select('PRAGMA database_list')[0]->file);
        }
        $this->travelTo(CarbonImmutable::parse('2026-12-20'));
        $this->seed(RolePermissionSeeder::class);
        Storage::fake('local');
        Queue::fake();
        config(['services.fcm.enabled' => false]);
        $org = Organization::factory()->create();
        $this->operator = User::factory()->create(['organization_id' => $org->id]);
        $this->operator->assignRole('Admin Koperasi');
        $this->member = CooperativeMember::factory()->active()->create(['organization_id' => $org->id, 'joined_at' => '2026-01-01', 'tanggal_aktif' => '2026-01-01']);
        $this->type = CooperativeContributionType::create(['name' => 'Simpanan Wajib', 'code' => 'WAJIB', 'category' => 'WAJIB', 'frequency' => 'MONTHLY', 'default_amount' => '100000.00', 'is_active' => true]);
        $this->actingAs($this->operator);
    }

    protected function tearDown(): void
    {
        $this->travelBack();
        parent::tearDown();
    }

    protected function selection(array $overrides = []): array
    {
        return array_replace(['cooperative_member_id' => $this->member->id, 'cooperative_contribution_type_id' => $this->type->id,
            'start_period' => '2027-01', 'months' => 6], $overrides);
    }

    protected function payload(array $selection = []): array
    {
        $selection = $this->selection($selection);
        $preview = $this->postJson(route('cooperative.dues.advance.preview'), $selection)->assertOk()->json();

        return [...$selection, 'snapshot' => $preview['snapshot'], 'amount' => bcdiv((string) $preview['total_cents'], '100', 2),
            'paid_at' => '2026-12-20', 'payment_method' => 'CASH', 'idempotency_key' => (string) Str::uuid()];
    }

    public function test_preview_is_read_only_and_six_month_payment_is_idempotent_and_not_regenerated(): void
    {
        $data = $this->payload();
        $this->assertDatabaseCount('cooperative_dues_invoices', 0);
        $this->assertSame('600000.00', $data['amount']);
        $this->post(route('cooperative.dues.advance.store'), $data)->assertSessionHasNoErrors()->assertRedirect();
        $this->post(route('cooperative.dues.advance.store'), $data)->assertSessionHasNoErrors()->assertRedirect();
        $this->assertDatabaseCount('cooperative_advance_payments', 1);
        $this->assertSame(6, CooperativeDuesInvoice::where('status', 'PAID')->count());
        $this->assertSame(6, CooperativePayment::where('status', 'APPROVED')->count());
        $this->assertSame(6, CooperativeLedgerEntry::count());
        $this->assertEquals(600000, CooperativeLedgerEntry::sum('credit'));
        $this->assertSame('2026-12-20', CooperativePayment::first()->paid_at->format('Y-m-d'));
        $this->assertSame('2027-01', CooperativeLedgerEntry::orderBy('id')->first()->period);
        $this->get(route('cooperative.dues.index', ['period' => '2027-01', 'status' => 'OPEN']))->assertOk()
            ->assertInertia(fn ($page) => $page->has('invoices.data', 0));
        for ($month = 1; $month <= 6; $month++) {
            $this->assertSame(0, app(DuesGenerationService::class)->generateForPeriod(sprintf('2027-%02d', $month), $this->member->id));
        }
        $this->assertSame(1, app(DuesGenerationService::class)->generateForPeriod('2027-07', $this->member->id));
        $this->assertDatabaseHas('cooperative_dues_invoices', ['period' => '2027-07', 'status' => 'UNPAID']);
    }

    public function test_changed_preview_and_reused_key_with_changed_payload_are_rejected(): void
    {
        $data = $this->payload();
        $this->type->update(['default_amount' => '110000.00']);
        $this->post(route('cooperative.dues.advance.store'), $data)->assertSessionHasErrors('amount');
        $this->assertDatabaseCount('cooperative_advance_payments', 0);
        $data = $this->payload();
        $this->post(route('cooperative.dues.advance.store'), $data)->assertSessionHasNoErrors();
        $this->post(route('cooperative.dues.advance.store'), [...$data, 'payment_method' => 'TRANSFER'])->assertSessionHasErrors('idempotency_key');
        $this->assertDatabaseCount('cooperative_payments', 6);
    }

    public function test_foreign_member_and_unauthorized_operator_are_denied(): void
    {
        $foreign = CooperativeMember::factory()->active()->create();
        $response = $this->postJson(route('cooperative.dues.advance.preview'), $this->selection(['cooperative_member_id' => $foreign->id]));
        $this->assertContains($response->status(), [403, 404]);
        $this->actingAs(User::factory()->create())->postJson(route('cooperative.dues.advance.preview'), $this->selection())->assertForbidden();
    }

    public function test_cancellation_is_atomic_and_reopens_the_same_invoices(): void
    {
        $this->post(route('cooperative.dues.advance.store'), $this->payload())->assertSessionHasNoErrors();
        $group = CooperativeAdvancePayment::firstOrFail();
        $this->post(route('cooperative.dues.advance.cancel', $group), ['reason' => 'Koreksi'])->assertForbidden();
        $this->operator->assignRole('System Admin');
        $this->post(route('cooperative.dues.advance.cancel', $group), ['reason' => 'Koreksi kelompok'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('VOID', $group->refresh()->status);
        $this->assertSame(6, CooperativeDuesInvoice::where('status', 'UNPAID')->count());
        $this->assertSame(6, CooperativePayment::where('status', 'VOID')->count());
        $this->assertSame(0, CooperativeLedgerEntry::count());
        $this->post(route('cooperative.dues.advance.cancel', $group), ['reason' => 'Retry'])->assertSessionHasNoErrors();
    }

    public function test_invalid_month_count_and_amount_do_not_create_any_payment(): void
    {
        $this->postJson(route('cooperative.dues.advance.preview'), $this->selection(['months' => 13]))->assertUnprocessable();
        $data = $this->payload();
        $this->post(route('cooperative.dues.advance.store'), [...$data, 'amount' => '1.00'])->assertSessionHasErrors('amount');
        $this->assertDatabaseCount('cooperative_dues_invoices', 0);
        $this->assertDatabaseCount('cooperative_payments', 0);
    }

    public function test_paid_and_partial_months_keep_the_selected_calendar_range(): void
    {
        foreach ([['2027-01', '100000.00', 'PAID'], ['2027-02', '40000.00', 'PARTIAL']] as [$period, $paid, $status]) {
            CooperativeDuesInvoice::create(['cooperative_member_id' => $this->member->id, 'cooperative_contribution_type_id' => $this->type->id,
                'period' => $period, 'amount' => '100000.00', 'paid_amount' => $paid, 'status' => $status, 'due_date' => '2027-03-10']);
        }
        $data = $this->payload();
        $this->assertSame('460000.00', $data['amount']);
        $this->post(route('cooperative.dues.advance.store'), $data)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('cooperative_payments', 5);
        $this->assertSame(6, CooperativeDuesInvoice::where('status', 'PAID')->count());
        $this->assertDatabaseMissing('cooperative_dues_invoices', ['period' => '2027-07']);
        $this->operator->assignRole('System Admin');
        $this->post(route('cooperative.dues.advance.cancel', CooperativeAdvancePayment::first()), ['reason' => 'Koreksi pembayaran parsial'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('cooperative_dues_invoices', ['period' => '2027-01', 'status' => 'PAID', 'paid_amount' => '100000.00']);
        $this->assertDatabaseHas('cooperative_dues_invoices', ['period' => '2027-02', 'status' => 'PARTIAL', 'paid_amount' => '40000.00']);
    }

    public function test_locked_allocation_blocks_entire_store_and_entire_cancellation(): void
    {
        $data = $this->payload();
        $lock = CooperativePeriodLock::create(['period' => '2027-06', 'module' => 'COOPERATIVE', 'status' => 'LOCKED', 'locked_at' => now(), 'locked_by' => $this->operator->id]);
        $this->post(route('cooperative.dues.advance.store'), $data)->assertSessionHasErrors('period');
        $this->assertDatabaseCount('cooperative_payments', 0);
        $lock->update(['status' => 'OPEN', 'unlocked_at' => now()]);
        $this->post(route('cooperative.dues.advance.store'), $data)->assertSessionHasNoErrors();
        $lock->update(['status' => 'LOCKED', 'unlocked_at' => null]);
        $this->operator->assignRole('System Admin');
        $this->post(route('cooperative.dues.advance.cancel', CooperativeAdvancePayment::first()), ['reason' => 'Koreksi'])->assertSessionHasErrors('period');
        $this->assertSame(6, CooperativePayment::where('status', 'APPROVED')->count());
        $this->assertSame(6, CooperativeLedgerEntry::count());
    }

    public function test_failure_on_second_allocation_rolls_back_invoices_payments_and_ledger(): void
    {
        $data = $this->payload();
        $real = app(\App\Services\Cooperative\CooperativePaymentService::class);
        $calls = 0;
        $this->mock(\App\Services\Cooperative\CooperativePaymentService::class)->shouldReceive('approve')
            ->andReturnUsing(function ($payment, $user) use (&$calls, $real) {
                if (++$calls === 2) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['allocation' => 'Simulated posting failure']);
                }

                return $real->approve($payment, $user);
            });
        $this->post(route('cooperative.dues.advance.store'), $data)->assertSessionHasErrors('allocation');
        foreach (['cooperative_advance_payments', 'cooperative_payments', 'cooperative_dues_invoices', 'cooperative_ledger_entries', 'cooperative_receipts'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
    }

    public function test_group_receipt_and_proof_are_scoped_and_do_not_expose_storage_paths(): void
    {
        $data = $this->payload();
        $data['proof'] = UploadedFile::fake()->create('transfer.pdf', 10, 'application/pdf');
        $this->post(route('cooperative.dues.advance.store'), $data)->assertSessionHasNoErrors();
        $group = CooperativeAdvancePayment::firstOrFail();
        $this->get(route('cooperative.dues.advance.show', $group))->assertOk()->assertInertia(fn ($page) => $page
            ->component('Cooperative/Dues/AdvanceReceipt')->where('group.amount', '600000.00')->missing('group.proof_path')->where('hasProof', true));
        $this->get(route('cooperative.dues.advance.proof', $group))->assertOk();
        $this->get(route('cooperative.dues.advance.index'))->assertOk()->assertInertia(fn ($page) => $page
            ->missing('groups.data.0.proof_path')->missing('groups.data.0.request_hash')->missing('groups.data.0.idempotency_key')
            ->where('defaults.start_period', '2027-01')->where('defaults.paid_at', '2026-12-20'));
        $foreign = User::factory()->create(['organization_id' => Organization::factory()->create()->id]);
        $foreign->assignRole('Admin Koperasi');
        $this->actingAs($foreign)->get(route('cooperative.dues.advance.proof', $group))->assertForbidden();
    }

    public function test_grouped_invoice_cannot_be_reset_from_the_single_invoice_action(): void
    {
        $this->post(route('cooperative.dues.advance.store'), $this->payload())->assertSessionHasNoErrors();
        $this->operator->assignRole('System Admin');
        $this->post(route('cooperative.dues.mark-unpaid', CooperativeDuesInvoice::first()))->assertSessionHasErrors('payment');
        $this->assertSame(6, CooperativeDuesInvoice::where('status', 'PAID')->count());
    }

    public function test_failure_during_group_cancellation_restores_ledger_and_receipt_files(): void
    {
        $this->post(route('cooperative.dues.advance.store'), $this->payload())->assertSessionHasNoErrors();
        $group = CooperativeAdvancePayment::firstOrFail();
        $this->operator->assignRole('System Admin');
        $paths = Storage::disk('local')->allFiles('cooperative/receipts');
        $this->assertCount(6, $paths);
        $before = array_map(fn ($path) => hash('sha256', Storage::disk('local')->get($path)), $paths);
        $real = app(\App\Services\Cooperative\CooperativePaymentService::class);
        $calls = 0;
        $this->mock(\App\Services\Cooperative\CooperativePaymentService::class)->shouldReceive('cancelLedgerPayment')
            ->andReturnUsing(function ($entry, $user, $data) use (&$calls, $real) {
                if (++$calls === 2) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['reason' => 'Simulated cancellation failure']);
                }

                return $real->cancelLedgerPayment($entry, $user, $data);
            });
        $this->post(route('cooperative.dues.advance.cancel', $group), ['reason' => 'Koreksi'])->assertSessionHasErrors('reason');
        $this->assertSame('APPROVED', $group->refresh()->status);
        $this->assertSame(6, CooperativePayment::where('status', 'APPROVED')->count());
        $this->assertSame(6, CooperativeLedgerEntry::count());
        $this->assertSame($before, array_map(fn ($path) => hash('sha256', Storage::disk('local')->get($path)), $paths));
    }
}
