<?php

namespace Tests\Feature;

use App\Models\KnowledgeArticle;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KnowledgeArticleChecksTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        if (config('database.default') !== 'pgsql' || config('database.connections.pgsql.database') !== 'appcare_test') {
            $this->fail('Tests require appcare_test.');
        }
    }

    public function test_legacy_article_keeps_its_solution_without_checks(): void
    {
        $support = User::factory()->create(['role' => 'support'])->refresh();
        $article = KnowledgeArticle::create([
            'created_by' => $support->id,
            'title' => 'Legacy note',
            'problem' => 'A problem',
            'solution' => "Manual notes with a different format\nKeep this text unchanged.",
        ]);

        $this->actingAs($support)->getJson('/api/knowledge-articles?search=Legacy')
            ->assertOk()
            ->assertJsonPath('data.data.0.checks', null)
            ->assertJsonPath('data.data.0.solution', $article->solution);
    }

    public function test_staff_can_create_article_with_separate_checks_and_solution(): void
    {
        $support = User::factory()->create(['role' => 'support'])->refresh();
        $reporter = User::factory()->create(['role' => 'reporter'])->refresh();
        $payload = [
            'title' => 'New issue',
            'problem' => 'The page is slow',
            'checks' => "1. Check response time\n2. Check network",
            'solution' => 'Restart the demo service',
        ];

        $this->actingAs($reporter)->postJson('/api/knowledge-articles', $payload)->assertForbidden();
        $this->actingAs($support)->postJson('/api/knowledge-articles', $payload)
            ->assertCreated()
            ->assertJsonPath('data.checks', $payload['checks'])
            ->assertJsonPath('data.solution', $payload['solution']);
        $this->getJson('/api/knowledge-articles?search=Check%20network')
            ->assertOk()->assertJsonPath('data.total', 1);
        $this->postJson('/api/knowledge-articles', array_merge($payload, ['title' => 'Without checks', 'checks' => null]))
            ->assertCreated()->assertJsonPath('data.checks', null);
    }
}
