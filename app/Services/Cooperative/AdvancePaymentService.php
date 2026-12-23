<?php

namespace App\Services\Cooperative;

use App\Contracts\OrganizationScopedQueryService;
use App\Models\CooperativeAdvancePayment;
use App\Models\CooperativeContributionType;
use App\Models\CooperativeDuesInvoice;
use App\Models\CooperativeMember;
use App\Models\CooperativePayment;
use App\Models\MemberPaymentIntent;
use App\Models\User;
use App\Services\AuditLogService;
use App\Support\AuditContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AdvancePaymentService
{
    public function __construct(
        private readonly OrganizationScopedQueryService $scope,
        private readonly CooperativePeriodLockService $locks,
        private readonly DuesGenerationService $dues,
        private readonly CooperativePaymentService $payments,
        private readonly AuditLogService $audit,
    ) {}

    public function cents(string $amount): int
    {
        if (! preg_match('/^\d{1,12}(?:\.\d{1,2})?$/D', $amount)) {
            throw ValidationException::withMessages(['amount' => 'Nominal harus positif dengan maksimal dua desimal.']);
        }

        return (int) bcmul($amount, '100', 0);
    }

    public function preview(array $data, User $user): array
    {
        $member = $this->scope->resolveVisible(CooperativeMember::class, $user, $data['cooperative_member_id']);
        if ($member->status !== 'ACTIVE') {
            throw ValidationException::withMessages(['cooperative_member_id' => 'Anggota harus aktif.']);
        }
        $type = CooperativeContributionType::query()->savingsDues()->where('frequency', 'MONTHLY')
            ->where('is_active', true)->findOrFail($data['cooperative_contribution_type_id']);
        $start = CarbonImmutable::createFromFormat('!Y-m', $data['start_period']);
        $joined = $member->tanggal_aktif ?: $member->joined_at;
        if ($joined && $start->lessThan(CarbonImmutable::parse($joined)->startOfMonth())) {
            throw ValidationException::withMessages(['start_period' => 'Periode mendahului keanggotaan aktif.']);
        }
        $rows = [];
        $total = 0;
        for ($index = 0; $index < (int) $data['months']; $index++) {
            $period = $start->addMonths($index)->format('Y-m');
            $this->locks->assertUnlocked($period);
            $invoice = CooperativeDuesInvoice::withTrashed()->where('cooperative_member_id', $member->id)
                ->where('cooperative_contribution_type_id', $type->id)->where('period', $period)->first();
            if ($invoice && ($invoice->trashed() || $invoice->status === 'VOID')) {
                throw ValidationException::withMessages(['start_period' => "Tagihan {$period} dibatalkan; perlu direview terlebih dahulu."]);
            }
            if ($invoice && $invoice->isFailedDues()) {
                throw ValidationException::withMessages(['start_period' => "Tagihan {$period} sudah melewati jatuh tempo dan dinyatakan gagal bayar, sehingga tidak dapat dibayar."]);
            }
            $amount = $this->cents((string) ($invoice?->amount ?? $type->default_amount));
            $paid = $this->cents((string) ($invoice?->paid_amount ?? '0'));
            $remaining = max(0, $amount - $paid);
            if ($remaining && $invoice && (CooperativePayment::where('cooperative_dues_invoice_id', $invoice->id)->where('status', 'PENDING')->exists()
                || MemberPaymentIntent::where('cooperative_member_id', $member->id)->where('payable_type', MemberPaymentIntent::PAYABLE_DUES_INVOICE)->where('payable_id', $invoice->id)
                    ->whereIn('gateway_status', ['PENDING', 'PAID'])->whereNull('settled_at')->exists())) {
                throw ValidationException::withMessages(['start_period' => "Pembayaran lain untuk {$period} masih diproses."]);
            }
            $rows[] = ['period' => $period, 'invoice_id' => $invoice?->id, 'amount_cents' => $amount,
                'paid_cents' => $paid, 'remaining_cents' => $remaining, 'status' => $invoice?->status ?? 'NEW'];
            $total += $remaining;
        }
        $outside = CooperativeDuesInvoice::where('cooperative_member_id', $member->id)->whereIn('status', ['UNPAID', 'PARTIAL'])
            ->whereNotIn('period', array_column($rows, 'period'))->count();
        if ($total > 99999999999999) {
            throw ValidationException::withMessages(['months' => 'Total melebihi batas nominal. Kurangi jumlah bulan.']);
        }
        $snapshot = ['member_id' => $member->id, 'type_id' => $type->id, 'rows' => $rows, 'total_cents' => $total];

        return [...$snapshot, 'outside_open_invoices' => $outside, 'snapshot' => hash('sha256', json_encode($snapshot, JSON_THROW_ON_ERROR))];
    }

    public function store(array $data, User $user): CooperativeAdvancePayment
    {
        $storedProof = null;
        $createdReceipts = [];
        $createdGroupId = null;
        try {
            return DB::transaction(function () use ($data, $user, &$storedProof, &$createdReceipts, &$createdGroupId): CooperativeAdvancePayment {
                // Serialize the organization-scoped retry namespace even when two
                // requests reuse a key for different members before a group exists.
                $visibleMember = $this->scope->resolveVisible(CooperativeMember::class, $user, $data['cooperative_member_id']);
                \App\Models\Organization::whereKey($visibleMember->organization_id)->lockForUpdate()->firstOrFail();
                $member = $this->scope->resolveVisible(CooperativeMember::query()->lockForUpdate(), $user, $data['cooperative_member_id']);
                $payload = $data;
                unset($payload['proof']);
                $payload['proof_hash'] = isset($data['proof']) ? hash_file('sha256', $data['proof']->getRealPath()) : null;
                $hash = hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));
                $existing = CooperativeAdvancePayment::where('organization_id', $member->organization_id)
                    ->where('idempotency_key', $data['idempotency_key'])->first();
                if ($existing) {
                    if ($existing->request_hash !== $hash) {
                        throw ValidationException::withMessages(['idempotency_key' => 'Kunci ini sudah digunakan dengan data berbeda.']);
                    }

                    return $existing;
                }
                CooperativeContributionType::whereKey($data['cooperative_contribution_type_id'])->lockForUpdate()->firstOrFail();
                CooperativeDuesInvoice::where('cooperative_member_id', $member->id)->orderBy('id')->lockForUpdate()->get();
                $preview = $this->preview($data, $user);
                $this->locks->assertUnlocked(substr($data['paid_at'], 0, 7));
                if (! hash_equals($preview['snapshot'], $data['snapshot']) || $preview['total_cents'] <= 0
                    || $preview['total_cents'] !== $this->cents((string) $data['amount'])) {
                    throw ValidationException::withMessages(['amount' => 'Tagihan atau nominal berubah. Muat preview kembali.']);
                }
                $storedProof = isset($data['proof']) ? $data['proof']->store('cooperative/advance-proofs', 'local') : null;
                $group = CooperativeAdvancePayment::create([
                    ...collect($data)->only(['cooperative_member_id', 'cooperative_contribution_type_id', 'idempotency_key',
                        'start_period', 'months', 'amount', 'paid_at', 'payment_method', 'reference_no', 'notes'])->all(),
                    'organization_id' => $member->organization_id, 'user_id' => $user->id, 'request_hash' => $hash,
                    'allocations' => $preview['rows'], 'status' => 'APPROVED',
                    'proof_path' => $storedProof,
                ]);
                $createdGroupId = $group->id;
                foreach ($preview['rows'] as $row) {
                    if ($row['remaining_cents'] === 0) {
                        continue;
                    }
                    $invoice = CooperativeDuesInvoice::firstOrCreate([
                        'cooperative_member_id' => $member->id, 'cooperative_contribution_type_id' => $data['cooperative_contribution_type_id'],
                        'period' => $row['period'],
                    ], ['amount' => bcdiv((string) $row['amount_cents'], '100', 2), 'paid_amount' => 0,
                        'due_date' => $this->dues->dueDateForPeriod($row['period'])->toDateString(), 'status' => 'UNPAID']);
                    $payment = CooperativePayment::create([
                        'cooperative_advance_payment_id' => $group->id, 'cooperative_member_id' => $member->id,
                        'cooperative_dues_invoice_id' => $invoice->id, 'cooperative_contribution_type_id' => $data['cooperative_contribution_type_id'],
                        'user_id' => $user->id, 'amount' => bcdiv((string) $row['remaining_cents'], '100', 2),
                        'paid_at' => $data['paid_at'], 'payment_method' => $data['payment_method'],
                        'reference_no' => $data['reference_no'] ?? null, 'notes' => $data['notes'] ?? null,
                        'status' => 'APPROVED',
                        'proof_path' => $storedProof,
                    ]);
                    $this->payments->approve($payment, $user);
                    if ($path = $payment->fresh()->receipt?->pdf_path) {
                        $createdReceipts[] = $path;
                    }
                }
                $this->audit->log('payment.advance_recorded', 'cooperative.advance_payment', $group,
                    ['new' => ['amount' => $group->amount, 'allocations' => $preview['rows']]], AuditContext::forActor($user));

                return $group;
            });
        } catch (\Throwable $exception) {
            // A post-commit failure must never remove files for committed money.
            // If the connection is unavailable, preserve files for reconciliation.
            $committed = true;
            try {
                $committed = $createdGroupId !== null && CooperativeAdvancePayment::whereKey($createdGroupId)->exists();
            } catch (\Throwable) {
            }
            if ($committed) {
                throw $exception;
            }
            foreach ($createdReceipts as $path) {
                \Illuminate\Support\Facades\Storage::disk('local')->delete($path);
            }
            if ($storedProof) {
                \Illuminate\Support\Facades\Storage::disk('local')->delete($storedProof);
            }
            throw $exception;
        }
    }

    public function cancel(CooperativeAdvancePayment $group, User $user, string $reason): CooperativeAdvancePayment
    {
        abort_unless(app(\App\Services\Authorization\CooperativeLedgerCorrectionAuthorizer::class)->canCorrect($user), 403);
        $this->scope->assertVisible($user, $group);
        $files = [];
        try {
            return DB::transaction(function () use ($group, $user, $reason, &$files): CooperativeAdvancePayment {
                CooperativeMember::whereKey($group->cooperative_member_id)->lockForUpdate()->firstOrFail();
                $group = CooperativeAdvancePayment::whereKey($group->id)->lockForUpdate()->firstOrFail();
                if ($group->status === 'VOID') {
                    return $group;
                }
                foreach ($group->allocations as $row) {
                    $this->locks->assertUnlocked($row['period']);
                }
                $this->locks->assertUnlocked($group->paid_at->format('Y-m'));
                $payments = $group->payments()->with(['receipt', 'ledgerEntries'])->orderBy('id')->lockForUpdate()->get();
                foreach ($payments as $payment) {
                    if ($payment->status !== 'APPROVED' || $payment->reconciled_at || $payment->ledgerEntries->count() !== 1) {
                        throw ValidationException::withMessages(['reason' => 'Alokasi sudah berubah atau direkonsiliasi; pembatalan kelompok ditolak.']);
                    }
                    $path = $payment->receipt?->pdf_path;
                    if ($path && \Illuminate\Support\Facades\Storage::disk('local')->exists($path)) {
                        $files[$path] = \Illuminate\Support\Facades\Storage::disk('local')->get($path);
                    }
                }
                foreach ($payments as $payment) {
                    // Only this atomic group operation may use existing single-payment corrections.
                    $payment->forceFill(['cooperative_advance_payment_id' => null])->save();
                    $this->payments->cancelLedgerPayment($payment->ledgerEntries->first(), $user, ['reason' => $reason]);
                    $payment->refresh()->forceFill(['cooperative_advance_payment_id' => $group->id])->save();
                }
                $group->update(['status' => 'VOID', 'cancellation_reason' => $reason, 'cancelled_at' => now(), 'cancelled_by' => $user->id]);
                $this->audit->log('payment.advance_cancelled', 'cooperative.advance_payment', $group,
                    ['old' => ['status' => 'APPROVED'], 'new' => ['status' => 'VOID'], 'reason' => $reason], AuditContext::forActor($user));

                return $group;
            });
        } catch (\Throwable $exception) {
            foreach ($files as $path => $contents) {
                \Illuminate\Support\Facades\Storage::disk('local')->put($path, $contents);
            }
            throw $exception;
        }
    }
}
