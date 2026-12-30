<?php

namespace Tests\Feature;

use App\Domain\Assistant\CitationGuard;
use App\Models\Document;
use App\Models\Organisation;
use App\Models\Product;
use App\Models\User;
use App\Services\Assistant\AssistantProvider;
use Illuminate\Support\Str;
use Tests\DatabaseTestCase;

class AssistantTest extends DatabaseTestCase
{
    private Organisation $org;

    protected function setUp(): void
    {
        parent::setUp();
        $this->org = $this->makeOrg();
    }

    private function product(Organisation $org, string $name): string
    {
        return Product::on('pgsql_owner')->create(['org_id' => $org->id, 'code' => 'P'.Str::random(6), 'generic_name' => $name,
            'dosage_form' => 'tablet', 'strength_text' => '10 mg', 'route' => 'oral'])->id;
    }

    private function document(string $title, User $owner): string
    {
        return Document::on('pgsql_owner')->create(['org_id' => $this->org->id, 'number' => 'SOP-'.Str::random(4),
            'title' => $title, 'type' => 'SOP', 'owner_id' => $owner->id])->id;
    }

    private function ask(User $u, string $q)
    {
        return $this->actingInOrg($u, $this->org)->postJson('/api/v1/assistant/ask', ['question' => $q]);
    }

    public function test_answers_with_citations_to_own_records(): void
    {
        $planner = $this->makeMember($this->org, ['planner']);
        $id = $this->product($this->org, 'Test substance Alpha');

        $res = $this->ask($planner, 'What do we know about alpha?')->assertOk();

        $res->assertJsonPath('data.answered', true)->assertJsonPath('data.provider', 'stub')
            ->assertJsonPath('data.citations.0.entity', 'product')->assertJsonPath('data.citations.0.id', $id);
        $this->assertStringContainsString('Test substance Alpha', $res->json('data.answer'));
    }

    public function test_no_matching_records_gives_no_answer(): void
    {
        $planner = $this->makeMember($this->org, ['planner']);

        $this->ask($planner, 'How is zzqx doing?')->assertOk()
            ->assertJsonPath('data.answered', false)->assertJsonPath('data.answer', null)
            ->assertJsonPath('data.limitations.0', CitationGuard::NO_ANSWER);
    }

    public function test_never_cites_another_organisations_records(): void
    {
        $planner = $this->makeMember($this->org, ['planner']);
        $this->product($this->makeOrg('Other'), 'Test substance Beta');

        $this->ask($planner, 'beta')->assertOk()->assertJsonPath('data.answered', false);
    }

    public function test_only_cites_resources_the_user_may_read(): void
    {
        // Warehouse operator: documents R, products none (05-ROLES-PERMISSIONS).
        $operator = $this->makeMember($this->org, ['warehouse_operator']);
        $this->product($this->org, 'Test substance Gamma');
        $docId = $this->document('Gamma cleaning procedure', $operator);

        $res = $this->ask($operator, 'gamma')->assertOk()->assertJsonPath('data.answered', true);

        $this->assertSame(['document'], array_unique(array_column($res->json('data.citations'), 'entity')));
        $this->assertSame($docId, $res->json('data.citations.0.id'));
    }

    public function test_provider_citations_outside_context_are_stripped(): void
    {
        $planner = $this->makeMember($this->org, ['planner']);
        $this->app->bind(AssistantProvider::class, fn () => new class implements AssistantProvider
        {
            public function answer(string $question, array $context): array
            {
                return ['answer' => 'Made up.', 'citations' => [['entity' => 'product', 'id' => (string) Str::uuid()]], 'confidence' => 'high', 'limitations' => []];
            }

            public function name(): string
            {
                return 'fake';
            }
        });

        $this->ask($planner, 'anything at all')->assertOk()->assertJsonPath('data.answered', false)->assertJsonPath('data.answer', null);
    }

    public function test_requires_org_membership_and_a_question(): void
    {
        $planner = $this->makeMember($this->org, ['planner']);
        $outsider = $this->makeMember($this->makeOrg('Other'), ['planner']);

        $this->ask($planner, '')->assertUnprocessable();
        $this->ask($outsider, 'alpha')->assertForbidden();
    }

    public function test_me_lists_permissions_per_organisation(): void
    {
        $planner = $this->makeMember($this->org, ['planner']);

        $perms = $this->actingInOrg($planner, $this->org)->getJson('/api/v1/me')->assertOk()->json('organisations.0.permissions');

        $this->assertContains('demand.manage', $perms);
        $this->assertNotContains('documents.approve', $perms);
    }
}
