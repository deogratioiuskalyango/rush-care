<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\Organisation;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\DatabaseTestCase;

class DocumentControlTest extends DatabaseTestCase
{
    private Organisation $org;

    private User $author;

    private User $pharmacist;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->org = $this->makeOrg();
        $this->author = $this->makeMember($this->org, ['qa_officer']);
        $this->pharmacist = $this->makeMember($this->org, ['responsible_pharmacist']);
    }

    private function as(User $u): static
    {
        return $this->actingInOrg($u, $this->org);
    }

    private function createDoc(array $extra = []): array
    {
        return $this->as($this->author)->post('/api/v1/documents', array_merge([
            'number' => 'SOP-QA-001', 'title' => 'Receiving goods into quarantine', 'type' => 'SOP',
            'change_summary' => 'First issue', 'file' => UploadedFile::fake()->create('sop.pdf', 100, 'application/pdf'),
        ], $extra), ['Accept' => 'application/json'])->assertCreated()->json('data');
    }

    private function approve(string $versionId, User $by, string $password = 'secret-password')
    {
        return $this->as($by)->postJson("/api/v1/document-versions/{$versionId}/approve", ['password' => $password, 'comment' => 'Reviewed']);
    }

    public function test_full_life_draft_review_approve_effective_and_supersede(): void
    {
        $v1 = $this->createDoc();
        $this->assertSame('draft', $v1['status']);
        $this->assertSame(1, $v1['version']);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $v1['file_sha256']);

        $this->as($this->author)->postJson("/api/v1/document-versions/{$v1['id']}/submit")->assertOk()->assertJsonPath('data.status', 'in_review');
        $this->approve($v1['id'], $this->pharmacist)->assertOk()->assertJsonPath('data.status', 'effective')
            ->assertJsonPath('signatures.0.meaning', 'approved')->assertJsonPath('signatures.0.signer_name', $this->pharmacist->name);

        $v2 = $this->as($this->author)->post("/api/v1/documents/{$v1['document_id']}/versions", [
            'change_summary' => 'Added temperature check', 'file' => UploadedFile::fake()->create('sop-v2.pdf', 120, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertCreated()->json('data');
        $this->assertSame(2, $v2['version']);
        $this->as($this->author)->postJson("/api/v1/document-versions/{$v2['id']}/submit")->assertOk();
        $this->approve($v2['id'], $this->pharmacist)->assertOk();

        $this->assertSame('superseded', DocumentVersion::on('pgsql_owner')->find($v1['id'])->status);
        $this->assertSame('effective', DocumentVersion::on('pgsql_owner')->find($v2['id'])->status);
        $this->as($this->author)->getJson('/api/v1/documents')->assertOk()->assertJsonPath('data.0.effective_version.version', 2);
    }

    public function test_draft_cannot_be_approved_without_review(): void
    {
        $v = $this->createDoc();
        $this->approve($v['id'], $this->pharmacist)->assertStatus(422)->assertJsonPath('error', 'rule');
    }

    public function test_author_cannot_approve_their_own_version_even_with_approval_rights(): void
    {
        $both = $this->makeMember($this->org, ['qa_officer', 'responsible_pharmacist']);
        $v = $this->as($both)->post('/api/v1/documents', [
            'number' => 'SOP-QA-002', 'title' => 'Self-approval test', 'type' => 'SOP', 'change_summary' => 'x',
            'file' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertCreated()->json('data');
        $this->as($both)->postJson("/api/v1/document-versions/{$v['id']}/submit")->assertOk();
        $this->approve($v['id'], $both)->assertStatus(422)->assertJsonPath('error', 'signature_refused');
    }

    public function test_qa_officer_cannot_approve_and_wrong_password_is_refused(): void
    {
        $v = $this->createDoc();
        $this->as($this->author)->postJson("/api/v1/document-versions/{$v['id']}/submit");
        $this->approve($v['id'], $this->makeMember($this->org, ['qa_officer']))->assertForbidden();
        $this->approve($v['id'], $this->pharmacist, 'wrong')->assertStatus(422)->assertJsonPath('error', 'signature_refused');
        $this->assertSame('in_review', DocumentVersion::on('pgsql_owner')->find($v['id'])->status);
    }

    public function test_reject_needs_a_comment_and_closes_the_version(): void
    {
        $v = $this->createDoc();
        $this->as($this->author)->postJson("/api/v1/document-versions/{$v['id']}/submit");
        $this->as($this->pharmacist)->postJson("/api/v1/document-versions/{$v['id']}/reject", ['password' => 'secret-password'])->assertStatus(422);
        $this->as($this->pharmacist)->postJson("/api/v1/document-versions/{$v['id']}/reject", ['password' => 'secret-password', 'comment' => 'Step 4 unclear'])
            ->assertOk()->assertJsonPath('data.status', 'rejected')->assertJsonPath('signatures.0.meaning', 'rejected');
    }

    public function test_only_one_open_version_at_a_time(): void
    {
        $v = $this->createDoc();
        $this->as($this->author)->post("/api/v1/documents/{$v['document_id']}/versions", [
            'change_summary' => 'Another', 'file' => UploadedFile::fake()->create('b.pdf', 10, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertStatus(422)->assertJsonPath('error', 'rule');
    }

    public function test_future_effective_date_waits_then_activates(): void
    {
        $v = $this->createDoc(['effective_from' => now()->addDays(3)->toDateString()]);
        $this->as($this->author)->postJson("/api/v1/document-versions/{$v['id']}/submit");
        $this->approve($v['id'], $this->pharmacist)->assertJsonPath('data.status', 'approved');

        $this->artisan('pharmaos:documents:activate')->expectsOutputToContain('0 document version')->assertSuccessful();
        $this->travel(3)->days();
        $this->artisan('pharmaos:documents:activate')->expectsOutputToContain('1 document version')->assertSuccessful();
        $this->assertSame('effective', DocumentVersion::on('pgsql_owner')->find($v['id'])->status);
    }

    public function test_staff_acknowledge_the_effective_version_once(): void
    {
        $v = $this->createDoc();
        $this->as($this->author)->postJson("/api/v1/document-versions/{$v['id']}/submit");
        $this->approve($v['id'], $this->pharmacist);
        $operator = $this->makeMember($this->org, ['warehouse_operator']);

        $this->as($operator)->postJson("/api/v1/document-versions/{$v['id']}/acknowledge", ['password' => 'secret-password'])->assertCreated();
        $this->as($operator)->postJson("/api/v1/document-versions/{$v['id']}/acknowledge", ['password' => 'secret-password'])->assertStatus(422);
        $this->as($operator)->getJson("/api/v1/document-versions/{$v['id']}/training-records")->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_file_download_returns_the_stored_file_with_its_hash(): void
    {
        $v = $this->createDoc();
        $this->as($this->author)->get("/api/v1/document-versions/{$v['id']}/file")->assertOk()
            ->assertHeader('X-Content-SHA256', $v['file_sha256']);
    }

    public function test_document_tables_are_tenant_isolated(): void
    {
        $owner = fn ($org) => $this->makeMember($org, ['qa_officer'])->id;
        $this->assertTenantIsolated('documents', fn ($org) => ['number' => 'D-'.uniqid(), 'title' => 'T', 'type' => 'SOP', 'owner_id' => $owner($org)]);
        $this->assertTenantIsolated('document_versions', function ($org) use ($owner) {
            $uid = $owner($org);
            $doc = Document::on('pgsql_owner')->create(['org_id' => $org->id, 'number' => 'D-'.uniqid(), 'title' => 'T', 'type' => 'SOP', 'owner_id' => $uid]);

            return ['document_id' => $doc->id, 'version' => 1, 'status' => 'draft', 'change_summary' => 'x', 'file_path' => 'p',
                'file_name' => 'f', 'file_sha256' => str_repeat('a', 64), 'file_size' => 1, 'author_id' => $uid];
        });
    }

    public function test_every_change_is_in_the_audit_trail(): void
    {
        $v = $this->createDoc();
        $this->as($this->author)->postJson("/api/v1/document-versions/{$v['id']}/submit");
        $this->approve($v['id'], $this->pharmacist);
        $res = $this->as($this->pharmacist)->getJson("/api/v1/audit-events?entity_type=document_versions&entity_id={$v['id']}")->assertOk();
        $this->assertSame(['created', 'updated', 'signed', 'updated'], array_column($res->json('data'), 'action'));
        $res->assertJsonPath('integrity.valid', true);
    }
}
