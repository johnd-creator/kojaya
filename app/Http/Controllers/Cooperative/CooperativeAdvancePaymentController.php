<?php

namespace App\Http\Controllers\Cooperative;

use App\Contracts\OrganizationScopedQueryService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Cooperative\CancelLedgerPaymentRequest;
use App\Http\Requests\Cooperative\PreviewAdvancePaymentRequest;
use App\Http\Requests\Cooperative\StoreAdvancePaymentRequest;
use App\Models\CooperativeAdvancePayment;
use App\Models\CooperativeContributionType;
use App\Models\CooperativeMember;
use App\Services\Authorization\CooperativeLedgerCorrectionAuthorizer;
use App\Services\Cooperative\AdvancePaymentService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class CooperativeAdvancePaymentController extends Controller
{
    public function index(Request $request, OrganizationScopedQueryService $scope): \Inertia\Response
    {
        $members = CooperativeMember::query()->active();
        $scope->scopeVisibleTo($members, $request->user());
        $search = mb_substr($request->string('q')->toString(), 0, 100);
        if ($search !== '') {
            $members->where(fn ($query) => $query->where('name', 'like', '%'.$search.'%')->orWhere('member_no', 'like', '%'.$search.'%'));
        }
        $groups = CooperativeAdvancePayment::with('member:id,name,member_no');
        $scope->scopeVisibleTo($groups, $request->user());

        return Inertia::render('Cooperative/Dues/Advance', [
            'members' => $members->orderBy('name')->limit(25)->get(['id', 'name', 'member_no']),
            'types' => CooperativeContributionType::savingsDues()->where('is_active', true)->where('frequency', 'MONTHLY')->get(['id', 'name']),
            'groups' => $groups->latest('id')->paginate(15), 'search' => $search,
            'defaults' => ['paid_at' => today()->toDateString(), 'start_period' => now()->startOfMonth()->addMonth()->format('Y-m')],
        ]);
    }

    public function preview(PreviewAdvancePaymentRequest $request, AdvancePaymentService $service): \Illuminate\Http\JsonResponse
    {
        return response()->json($service->preview($request->validated(), $request->user()));
    }

    public function store(StoreAdvancePaymentRequest $request, AdvancePaymentService $service): \Illuminate\Http\RedirectResponse
    {
        $group = $service->store($request->validated(), $request->user());

        return redirect()->route('cooperative.dues.advance.show', $group);
    }

    public function show(CooperativeAdvancePayment $advance, Request $request, OrganizationScopedQueryService $scope): \Inertia\Response
    {
        $scope->assertVisible($request->user(), $advance);

        return Inertia::render('Cooperative/Dues/AdvanceReceipt', [
            'group' => $advance->load(['member:id,name,member_no', 'organization:id,name,code', 'contributionType:id,name', 'payments:id,cooperative_advance_payment_id,amount,status,receipt_no'])->makeHidden(['proof_path', 'request_hash', 'idempotency_key']),
            'hasProof' => filled($advance->proof_path),
            'canCancel' => app(CooperativeLedgerCorrectionAuthorizer::class)->canCorrect($request->user()),
        ]);
    }

    public function cancel(CooperativeAdvancePayment $advance, CancelLedgerPaymentRequest $request, AdvancePaymentService $service): \Illuminate\Http\RedirectResponse
    {
        $service->cancel($advance, $request->user(), $request->validated('reason'));

        return back()->with('success', 'Kelompok pembayaran dibatalkan. Refund uang dilakukan melalui prosedur terpisah.');
    }

    public function proof(CooperativeAdvancePayment $advance, Request $request, OrganizationScopedQueryService $scope): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $scope->assertVisible($request->user(), $advance);
        abort_unless($advance->proof_path && \Illuminate\Support\Facades\Storage::disk('local')->exists($advance->proof_path), 404);

        return \Illuminate\Support\Facades\Storage::disk('local')->download($advance->proof_path, null, ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }
}
