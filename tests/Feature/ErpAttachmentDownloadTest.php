<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Leave;
use App\Models\Organization;
use App\Models\OvertimeRequest;
use App\Models\PettyCashAccount;
use App\Models\Project;
use App\Models\ProjectDocument;
use App\Models\Reimbursement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class ErpAttachmentDownloadTest extends TestCase
{
    use RefreshDatabase;

    public function test_erp_attachments_are_record_scoped_and_support_legacy_files(): void
    {
        Storage::fake('erp_attachments');
        Storage::fake('public');
        Storage::fake('project_documents');

        $org = Organization::factory()->create();
        $otherOrg = Organization::factory()->create();
        $manager = $this->actor($org, ['manage_petty_cash', 'manage_reimbursement', 'view_leave_unit', 'view_overtime_unit', 'view_project_unit']);
        $outsider = $this->actor($otherOrg, ['manage_petty_cash', 'manage_reimbursement', 'view_leave_unit', 'view_overtime_unit', 'view_project_unit']);
        $owner = $this->actor($org);
        $peer = $this->actor($org);
        $employee = Employee::factory()->create(['organization_id' => $org->id, 'user_id' => $owner->id]);

        $account = PettyCashAccount::factory()->create(['organization_id' => $org->id]);
        $unrelatedAccount = PettyCashAccount::factory()->create(['organization_id' => $org->id]);
        $proof = $account->transactions()->create([
            'user_id' => $manager->id, 'transaction_date' => today(), 'type' => 'DEBIT',
            'amount' => '5.00', 'description' => 'Synthetic proof', 'status' => 'APPROVED',
            'proof_file' => 'petty_cash_proofs/fixture.pdf',
        ]);
        $reimbursement = Reimbursement::factory()->create(['organization_id' => $org->id, 'user_id' => $owner->id, 'approver_id' => null]);
        $unrelatedReimbursement = Reimbursement::factory()->create(['organization_id' => $org->id, 'user_id' => $owner->id, 'approver_id' => null]);
        $item = $reimbursement->items()->create([
            'category' => 'OTHER', 'description' => 'Synthetic receipt', 'amount' => '5.00',
            'receipt_date' => today(), 'receipt_file_path' => 'reimbursements/fixture.pdf',
        ]);
        $leave = Leave::factory()->create(['employee_id' => $employee->id, 'attachment_path' => 'leaves/attachments/fixture.pdf']);
        $overtime = OvertimeRequest::factory()->create([
            'employee_id' => $employee->id, 'organization_id' => $org->id,
            'evidence_path' => 'overtime-evidence/fixture.pdf',
        ]);
        $project = Project::factory()->create(['organization_id' => $org->id]);
        $doc = ProjectDocument::factory()->create(['project_id' => $project->id]);

        foreach ([$proof->proof_file, $item->receipt_file_path, $leave->attachment_path, $overtime->evidence_path] as $i => $file) {
            Storage::disk($i % 2 ? 'public' : 'erp_attachments')->put($file, "synthetic-$i");
        }
        Storage::disk('project_documents')->put($doc->file_path, 'synthetic-project');

        $urls = [
            route('petty-cash.transactions.proof', [$account, $proof]),
            route('reimbursements.items.receipt', [$reimbursement, $item]),
            route('leaves.attachment', [$leave]),
            route('overtime.evidence', [$overtime]),
            route('projects.documents.download', [$project, $doc]),
        ];
        foreach ($urls as $url) {
            $this->get($url)->assertRedirect(route('login'));
        }
        foreach ($urls as $url) {
            $response = $this->actingAs($manager)->get($url);
            $response->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
            $this->assertStringContainsString('attachment', $response->headers->get('Content-Disposition'));
            $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
            $this->assertStringStartsWith('synthetic-', $response->streamedContent());
            $this->assertContains($this->actingAs($outsider)->get($url)->status(), [403, 404]);
        }

        $this->actingAs($owner)->get($urls[1])->assertOk();
        $this->actingAs($owner)->get($urls[2])->assertOk();
        $this->actingAs($owner)->get($urls[3])->assertOk();
        $this->actingAs($peer)->get($urls[1])->assertForbidden();
        $this->actingAs($peer)->get($urls[2])->assertForbidden();
        $this->actingAs($peer)->get($urls[3])->assertForbidden();

        $this->actingAs($manager)->get(route('petty-cash.transactions.proof', [$unrelatedAccount, $proof]))->assertNotFound();
        $this->actingAs($manager)->get(route('reimbursements.items.receipt', [$unrelatedReimbursement, $item]))->assertNotFound();

        $this->withoutVite();
        $this->actingAs($manager)->get(route('projects.show', [$project]))
            ->assertInertia(fn (Assert $page) => $page->component('Project/Show')
                ->where('documents.0.download_url', route('projects.documents.download', [$project, $doc], false))
                ->missing('documents.0.file_path'));
        $this->actingAs($manager)->get(route('petty-cash.show', [$account]))
            ->assertInertia(fn (Assert $page) => $page->component('PettyCash/Show')
                ->where('account.transactions.0.download_url', route('petty-cash.transactions.proof', [$account, $proof], false))
                ->missing('account.transactions.0.proof_file'));
        $this->actingAs($owner)->get(route('reimbursements.show', [$reimbursement]))
            ->assertInertia(fn (Assert $page) => $page->component('Reimbursement/Show')
                ->where('reimbursement.items.0.download_url', route('reimbursements.items.receipt', [$reimbursement, $item], false))
                ->missing('reimbursement.items.0.receipt_file_path'));
        $this->actingAs($manager)->get(route('leaves.index'))
            ->assertInertia(fn (Assert $page) => $page->component('Leave/AdminIndex')
                ->where('leaves.data.0.download_url', route('leaves.attachment', [$leave], false))
                ->missing('leaves.data.0.attachment_path'));
        $this->actingAs($owner)->get(route('leaves.self-service'))
            ->assertInertia(fn (Assert $page) => $page->component('Leave/SelfService')
                ->where('leaves.data.0.download_url', route('leaves.attachment', [$leave], false))
                ->missing('leaves.data.0.attachment_path'));
        $this->actingAs($manager)->get(route('overtime.index'))
            ->assertInertia(fn (Assert $page) => $page->component('Overtime/Index')
                ->where('overtimeRequests.data.0.download_url', route('overtime.evidence', [$overtime], false))
                ->missing('overtimeRequests.data.0.evidence_path'));

        $leave->update(['attachment_path' => 'leaves/attachments/../../reimbursements/fixture.pdf']);
        $this->actingAs($manager)->get($urls[2])->assertNotFound();
        $overtime->update(['evidence_path' => 'reimbursements/fixture.pdf']);
        $this->actingAs($manager)->get($urls[3])->assertNotFound();
        $item->update(['receipt_file_path' => 'reimbursements/missing.pdf']);
        $this->actingAs($manager)->get($urls[1])->assertNotFound();
    }

    /** @param list<string> $permissions */
    private function actor(Organization $organization, array $permissions = []): User
    {
        $user = User::factory()->create(['organization_id' => $organization->id]);
        foreach ($permissions as $permission) {
            $user->givePermissionTo(Permission::findOrCreate($permission, 'web'));
        }

        return $user;
    }
}
