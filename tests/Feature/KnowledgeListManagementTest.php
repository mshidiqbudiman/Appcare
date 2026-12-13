<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\KnowledgeArticle;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KnowledgeListManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        if (config('database.default') !== 'pgsql' || config('database.connections.pgsql.database') !== 'appcare_test') {
            $this->fail('Tests require appcare_test.');
        }
    }

    private function article(User $author, string $title, ?Category $category = null): KnowledgeArticle
    {
        return KnowledgeArticle::create([
            'created_by' => $author->id,
            'category_id' => $category?->id,
            'title' => $title,
            'problem' => 'Shared symptom',
            'solution' => 'Shared fix',
        ]);
    }

    public function test_sort_applies_to_all_pages_and_combines_with_search_and_category(): void
    {
        $support = User::factory()->create(['role' => 'support'])->refresh();
        $category = Category::create(['name' => 'Application']);
        $otherCategory = Category::create(['name' => 'Network']);
        $this->actingAs($support);

        $ids = [];
        for ($index = 17; $index >= 1; $index--) {
            $article = $this->article($support, sprintf('Issue %02d', $index), $category);
            $article->timestamps = false;
            $article->created_at = now()->subDays($index);
            $article->save();
            $ids[$index] = $article->id;
        }
        $this->article($support, 'Unrelated', $otherCategory);

        $first = $this->getJson('/api/knowledge-articles?sort=title_asc&search=Issue&category_id='.$category->id)
            ->assertOk()->assertJsonPath('data.total', 17)->json('data.data');
        $second = $this->getJson('/api/knowledge-articles?sort=title_asc&search=Issue&category_id='.$category->id.'&page=2')
            ->assertOk()->json('data.data');
        $this->assertSame($ids[1], $first[0]['id']);
        $this->assertSame($ids[15], $first[14]['id']);
        $this->assertSame([$ids[16], $ids[17]], array_column($second, 'id'));

        $this->assertSame($ids[17], $this->getJson('/api/knowledge-articles?sort=title_desc&search=Issue')->assertOk()->json('data.data.0.id'));
        $this->assertSame($ids[1], $this->getJson('/api/knowledge-articles?sort=newest&search=Issue')->assertOk()->json('data.data.0.id'));
        $this->assertSame($ids[17], $this->getJson('/api/knowledge-articles?sort=oldest&search=Issue')->assertOk()->json('data.data.0.id'));
        $this->getJson('/api/knowledge-articles?sort=popular')->assertUnprocessable();
    }

    public function test_sort_uses_id_as_stable_tie_breaker(): void
    {
        $support = User::factory()->create(['role' => 'support'])->refresh();
        $first = $this->article($support, 'Same title');
        $second = $this->article($support, 'Same title');
        $this->actingAs($support);

        $this->assertSame([$first->id, $second->id], array_column(
            $this->getJson('/api/knowledge-articles?sort=title_asc')->assertOk()->json('data.data'), 'id'
        ));
    }

    public function test_only_staff_can_soft_delete_and_deleted_article_disappears_from_list_and_search(): void
    {
        $support = User::factory()->create(['role' => 'support'])->refresh();
        $admin = User::factory()->create(['role' => 'admin'])->refresh();
        $reporter = User::factory()->create(['role' => 'reporter'])->refresh();
        $category = Category::create(['name' => 'Application']);
        $ticket = Ticket::create([
            'ticket_number' => 'TEST-ARTICLE-1', 'reporter_id' => $reporter->id,
            'category_id' => $category->id, 'title' => 'Issue', 'description' => 'Description',
            'priority' => 'medium', 'status' => 'open',
        ]);
        $article = $this->article($support, 'Delete target', $category);
        $article->update(['ticket_id' => $ticket->id]);
        $this->article($support, 'Keep target', $category);

        $this->actingAs($reporter)->deleteJson('/api/knowledge-articles/'.$article->id)->assertForbidden();
        $this->assertDatabaseHas('knowledge_articles', ['id' => $article->id, 'deleted_at' => null]);
        $this->actingAs($support)->deleteJson('/api/knowledge-articles/'.$article->id)->assertOk();
        $this->assertSoftDeleted($article);
        $this->assertDatabaseHas('tickets', ['id' => $ticket->id]);
        $this->getJson('/api/knowledge-articles?search=Delete%20target')->assertOk()->assertJsonPath('data.total', 0);
        $this->getJson('/api/knowledge-articles')->assertOk()->assertJsonPath('data.total', 1);
        $this->deleteJson('/api/knowledge-articles/'.$article->id)->assertNotFound();
        $remaining = KnowledgeArticle::query()->firstOrFail();
        $this->actingAs($admin)->deleteJson('/api/knowledge-articles/'.$remaining->id)->assertOk();
        $this->getJson('/api/knowledge-articles')->assertOk()->assertJsonPath('data.total', 0);
    }
}
