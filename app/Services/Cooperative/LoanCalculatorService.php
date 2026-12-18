<?php

namespace App\Services\Cooperative;

use App\Models\LoanType;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

class LoanCalculatorService
{
    /**
     * @return array<string, mixed>
     */
    public function calculate(
        LoanType $loanType,
        float $principalAmount,
        int $termMonths,
        ?string $firstDueDate,
    ): array {
        if ($principalAmount <= 0) {
            throw ValidationException::withMessages([
                'principal_amount' => 'Nilai pokok pinjaman harus lebih besar dari nol.',
            ]);
        }

        if ($termMonths <= 0) {
            throw ValidationException::withMessages([
                'term_months' => 'Tenor pinjaman harus lebih besar dari nol.',
            ]);
        }

        if ((float) $loanType->interest_rate < 0) {
            throw ValidationException::withMessages([
                'interest_rate' => 'Suku bunga pinjaman tidak boleh negatif.',
            ]);
        }

        if ($firstDueDate === null) {
            // Deferred schedules are built from the persisted currency amount.
            $principalAmount = round($principalAmount, 2);
        }

        $monthlyInterestAmount = round($principalAmount * ((float) $loanType->interest_rate / 100), 2);
        $basePrincipalAmount = round($principalAmount / $termMonths, 2);
        $totalInterestAmount = round($monthlyInterestAmount * $termMonths, 2);
        $totalAmount = round($principalAmount + $totalInterestAmount + (float) $loanType->admin_fee, 2);
        $installmentAmount = round($basePrincipalAmount + $monthlyInterestAmount, 2);

        return [
            'principal_amount' => round($principalAmount, 2),
            'interest_rate' => (float) $loanType->interest_rate,
            'admin_fee' => round((float) $loanType->admin_fee, 2),
            'late_fee_per_day' => round((float) $loanType->late_fee_per_day, 2),
            'term_months' => $termMonths,
            'installment_amount' => $installmentAmount,
            'total_interest_amount' => $totalInterestAmount,
            'total_amount' => $totalAmount,
            'first_due_date' => $firstDueDate,
            'schedule' => $firstDueDate === null ? [] : $this->buildSchedule(
                $principalAmount,
                $termMonths,
                $monthlyInterestAmount,
                (float) $loanType->admin_fee,
                CarbonImmutable::parse($firstDueDate),
            ),
        ];
    }

    /**
     * @return list<array<string, int|float|string>>
     */
    public function buildSchedule(
        float $principalAmount,
        int $termMonths,
        float $monthlyInterestAmount,
        float $adminFee,
        CarbonImmutable $scheduleAnchor,
        bool $startAfterDisbursement = false,
    ): array {
        $schedule = [];

        $remainingPrincipal = round($principalAmount, 2);
        $basePrincipalAmount = round($principalAmount / $termMonths, 2);
        $dueDate = $scheduleAnchor;

        for ($installmentNo = 1; $installmentNo <= $termMonths; $installmentNo++) {
            if ($startAfterDisbursement) {
                $dueDate = $scheduleAnchor->addMonthsNoOverflow($installmentNo);
            }

            $principalPortion = $installmentNo === $termMonths
                ? $remainingPrincipal
                : min($remainingPrincipal, $basePrincipalAmount);
            $feeAmount = $installmentNo === 1 ? $adminFee : 0;
            $amountDue = round($principalPortion + $monthlyInterestAmount + $feeAmount, 2);

            $schedule[] = [
                'installment_no' => $installmentNo,
                'due_date' => $dueDate->toDateString(),
                'principal_amount' => round($principalPortion, 2),
                'interest_amount' => $monthlyInterestAmount,
                'fee_amount' => $feeAmount,
                'penalty_amount' => 0,
                'amount_due' => $amountDue,
            ];

            $remainingPrincipal = round($remainingPrincipal - $principalPortion, 2);
            if (! $startAfterDisbursement) {
                $dueDate = $dueDate->addMonth();
            }
        }

        return $schedule;
    }
}
