<?php

namespace App\Services\Cooperative;

use App\Models\CooperativeContributionType;
use App\Models\CooperativeDuesInvoice;
use App\Models\CooperativeMember;
use Carbon\CarbonImmutable;

class DuesGenerationService
{
    public function __construct(private readonly CooperativePeriodLockService $periodLockService) {}

    public function generateForPeriod(string $period, ?int $memberId = null): int
    {
        $this->periodLockService->assertUnlocked($period);

        $periodDate = CarbonImmutable::createFromFormat('!Y-m', $period)->startOfMonth();
        $created = 0;

        $this->pruneUnpaidIneligibleInvoices($period, $periodDate, $memberId);

        $types = CooperativeContributionType::query()
            ->savingsDues()
            ->where('is_active', true)
            ->where('frequency', 'MONTHLY')
            ->get();

        CooperativeMember::query()
            ->active()
            ->when($memberId !== null, fn ($query) => $query->whereKey($memberId))
            ->orderBy('id')
            ->chunkById(100, function ($members) use ($period, $periodDate, $types, &$created): void {
                foreach ($members as $member) {
                    if (! $this->memberIsEligibleForPeriod($member, $periodDate)) {
                        continue;
                    }

                    foreach ($types as $type) {
                        $invoice = CooperativeDuesInvoice::query()->firstOrCreate(
                            [
                                'cooperative_member_id' => $member->id,
                                'cooperative_contribution_type_id' => $type->id,
                                'period' => $period,
                            ],
                            [
                                'amount' => $type->default_amount,
                                'paid_amount' => 0,
                                'due_date' => $this->dueDateForPeriod($period)->toDateString(),
                                'status' => 'UNPAID',
                            ],
                        );

                        if ($invoice->wasRecentlyCreated) {
                            $created++;
                        }
                    }
                }
            });

        return $created;
    }

    public function dueDateForPeriod(string $period): CarbonImmutable
    {
        $month = CarbonImmutable::createFromFormat('!Y-m', $period);
        if (! $month || $month->format('Y-m') !== $period) {
            throw new \InvalidArgumentException('Periode iuran tidak valid.');
        }

        return $month->addMonth()->day(5)->startOfDay();
    }

    /**
     * Tandai tagihan Simpanan Wajib yang belum lunas dan sudah melewati tanggal jatuh tempo menjadi FAILED.
     * Saldo simpanan anggota tidak bertambah karena tidak ada pembayaran/jurnal ledger yang dibuat.
     */
    public function markOverdueWajibAsFailed(?CarbonImmutable $asOf = null): int
    {
        $cutoff = ($asOf ?? CarbonImmutable::now(CooperativeDuesInvoice::DUE_TIMEZONE))
            ->setTimezone(CooperativeDuesInvoice::DUE_TIMEZONE);

        return CooperativeDuesInvoice::query()
            ->overdueWajib($cutoff)
            ->update([
                'status' => CooperativeDuesInvoice::STATUS_FAILED,
                'updated_at' => $cutoff->utc(),
            ]);
    }

    public function catchUpCurrentPeriod(CooperativeMember $member): int
    {
        $period = CarbonImmutable::now()->format('Y-m');

        return $this->generateForPeriod($period, $member->id);
    }

    /**
     * Bank executes the debit; operators record/approve confirmed receipts.
     *
     * @return array{opens_at: CarbonImmutable, closes_at: CarbonImmutable}
     */
    public function autodebitWindow(string $period): array
    {
        $month = CarbonImmutable::createFromFormat('!Y-m', $period);
        if (! $month || $month->format('Y-m') !== $period) {
            throw new \InvalidArgumentException('Periode iuran tidak valid.');
        }

        return [
            'opens_at' => $month->day(25)->startOfDay(),
            'closes_at' => $month->addMonth()->day(7)->endOfDay(),
        ];
    }

    public function isAutodebitWindowOpen(string $period, CarbonImmutable $at): bool
    {
        $window = $this->autodebitWindow($period);

        return $at->betweenIncluded($window['opens_at'], $window['closes_at']);
    }

    public function ensureOneTimeInvoice(CooperativeMember $member, string $code = 'POKOK'): ?CooperativeDuesInvoice
    {
        $type = CooperativeContributionType::query()
            ->where('code', $code)
            ->where('frequency', 'ONCE')
            ->where('is_active', true)
            ->first();

        if (! $type) {
            return null;
        }

        if ($this->hasPreviousInvoice($member->id, $type->id)) {
            return CooperativeDuesInvoice::query()
                ->where('cooperative_member_id', $member->id)
                ->where('cooperative_contribution_type_id', $type->id)
                ->oldest('id')
                ->first();
        }

        $periodDate = CarbonImmutable::parse($member->joined_at ?: now())->startOfMonth();
        $period = $periodDate->format('Y-m');

        $this->periodLockService->assertUnlocked($period);

        return CooperativeDuesInvoice::query()->create([
            'cooperative_member_id' => $member->id,
            'cooperative_contribution_type_id' => $type->id,
            'period' => $period,
            'amount' => $type->default_amount,
            'paid_amount' => 0,
            'due_date' => $periodDate->day(10)->toDateString(),
            'status' => 'UNPAID',
        ]);
    }

    private function hasPreviousInvoice(int $memberId, int $typeId): bool
    {
        return CooperativeDuesInvoice::query()
            ->where('cooperative_member_id', $memberId)
            ->where('cooperative_contribution_type_id', $typeId)
            ->exists();
    }

    private function memberIsEligibleForPeriod(CooperativeMember $member, CarbonImmutable $periodDate): bool
    {
        $joinedAt = $member->tanggal_aktif ?: $member->joined_at;

        if (! $joinedAt) {
            return true;
        }

        return CarbonImmutable::parse($joinedAt)->startOfMonth()->lessThanOrEqualTo($periodDate);
    }

    private function pruneUnpaidIneligibleInvoices(string $period, CarbonImmutable $periodDate, ?int $memberId = null): int
    {
        $deleted = 0;

        CooperativeDuesInvoice::query()
            ->with('member')
            ->when($memberId !== null, fn ($query) => $query->where('cooperative_member_id', $memberId))
            ->where('period', $period)
            ->where('status', 'UNPAID')
            ->whereDoesntHave('payments')
            ->chunkById(100, function ($invoices) use ($periodDate, &$deleted): void {
                foreach ($invoices as $invoice) {
                    if ($invoice->member && $this->memberIsEligibleForPeriod($invoice->member, $periodDate)) {
                        continue;
                    }

                    $invoice->delete();
                    $deleted++;
                }
            });

        return $deleted;
    }
}
