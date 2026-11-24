<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\Leave;
use App\Models\OvertimeRequest;
use App\Models\PettyCashAccount;
use App\Models\Reimbursement;
use App\Models\User;
use App\Services\Authorization\OrganizationScopeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ErpAttachmentDownloadController extends Controller
{
    public function __construct(private readonly OrganizationScopeService $organizations) {}

    public function pettyCash(Request $request, string $account, string $transaction): StreamedResponse
    {
        $this->authorizePermission('manage_petty_cash');
        $parent = $this->organizations->resolveVisible(PettyCashAccount::class, $request->user(), $account);
        $record = $parent->transactions()->findOrFail($transaction);

        return $this->download($record->proof_file, 'petty_cash_proofs');
    }

    public function reimbursement(Request $request, string $reimbursement, string $item): StreamedResponse
    {
        $user = $request->user();
        $parent = $this->organizations->resolveVisible(Reimbursement::class, $user, $reimbursement);
        abort_unless((string) $parent->user_id === (string) $user->id || $user->can('manage_reimbursement'), 403);
        $record = $parent->items()->findOrFail($item);

        return $this->download($record->receipt_file_path, 'reimbursements');
    }

    public function leave(Request $request, Leave $leave): StreamedResponse
    {
        $this->authorizeEmployeeAttachment($request->user(), $leave->employee_id, 'view_leave_all', 'view_leave_unit');

        return $this->download($leave->attachment_path, 'leaves/attachments');
    }

    public function overtime(Request $request, OvertimeRequest $overtimeRequest): StreamedResponse
    {
        $this->authorizeEmployeeAttachment($request->user(), $overtimeRequest->employee_id, 'view_overtime_all', 'view_overtime_unit', 'approve_overtime', $overtimeRequest->organization_id);

        return $this->download($overtimeRequest->evidence_path, 'overtime-evidence');
    }

    private function authorizeEmployeeAttachment(User $user, string|int $employeeId, string $all, string $unit, ?string $review = null, ?string $recordOrganization = null): void
    {
        $employee = $this->organizations->resolveVisible(Employee::class, $user, $employeeId, $all);
        abort_if($review !== null && (string) $recordOrganization !== (string) $employee->organization_id, 404);
        $ownsRecord = $employee->user_id !== null && (string) $employee->user_id === (string) $user->id;
        abort_unless($ownsRecord || $user->can($all) || $user->can($unit) || ($review !== null && $user->can($review)), 403);
    }

    private function download(?string $path, string $namespace): StreamedResponse
    {
        // Paths must come from the authorized record and match its upload namespace;
        // only a single generated filename is accepted, not an arbitrary storage key.
        $prefix = $namespace.'/';
        abort_unless(is_string($path) && str_starts_with($path, $prefix), 404);
        $name = substr($path, strlen($prefix));
        abort_unless(preg_match('/\A[A-Za-z0-9][A-Za-z0-9._-]{0,254}\z/', $name) === 1 && ! str_contains($name, '..'), 404);

        foreach (['erp_attachments', 'public'] as $diskName) {
            $disk = Storage::disk($diskName);
            if ($disk->fileExists($path)) {
                return $disk->download($path, $name, [
                    'Content-Type' => 'application/octet-stream',
                    'X-Content-Type-Options' => 'nosniff',
                    'Cache-Control' => 'private, no-store, max-age=0, must-revalidate',
                    'Pragma' => 'no-cache',
                ]);
            }
        }

        abort(404);
    }
}
