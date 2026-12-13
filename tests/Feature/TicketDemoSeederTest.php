<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\KnowledgeArticle;
use App\Models\Ticket;
use App\Models\User;
use Database\Seeders\TicketDemoSeeder;
use Database\Seeders\KnowledgeDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TicketDemoSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        if (config('database.default') !== 'pgsql' || config('database.connections.pgsql.database') !== 'appcare_test') {
            $this->fail('Tests require appcare_test.');
        }
    }

    public function test_demo_tickets_are_realistic_and_idempotent_without_changing_other_tickets(): void
    {
        $reporters = [];
        for ($index = 1; $index <= 3; $index++) {
            $reporters[] = User::factory()->create(['email' => "reporter{$index}@example.test", 'role' => 'reporter'])->refresh();
        }
        $supports = [];
        for ($index = 1; $index <= 2; $index++) {
            $supports[] = User::factory()->create(['email' => "support{$index}@example.test", 'role' => 'support'])->refresh();
        }
        foreach (['Database Connection', 'API Integration', 'Authentication', 'Data Synchronization', 'Application Performance', 'Application Error'] as $name) {
            Category::create(['name' => $name]);
        }
        $manual = Ticket::create([
            'ticket_number' => 'INC-TEST-MANUAL',
            'reporter_id' => $reporters[0]->id,
            'category_id' => Category::first()->id,
            'title' => 'Manual user ticket',
            'description' => 'Preserve this ticket',
            'priority' => 'low',
            'status' => 'open',
        ]);
        $demoArticle = KnowledgeDemoSeeder::articles()[0];
        $article = KnowledgeArticle::create([
            'created_by' => $supports[0]->id,
            'category_id' => Category::where('name', $demoArticle['category'])->value('id'),
            'title' => $demoArticle['title'],
            'problem' => $demoArticle['problem'],
            'checks' => $demoArticle['checks'],
            'solution' => $demoArticle['solution'],
        ]);
        $manualArticle = KnowledgeArticle::create([
            'created_by' => $supports[0]->id,
            'title' => 'Menu laporan menampilkan Akses Ditolak',
            'problem' => 'User-written content',
            'solution' => 'Do not change this article',
        ]);

        $this->seed(TicketDemoSeeder::class);
        $firstIds = Ticket::whereKeyNot($manual->id)->orderBy('id')->pluck('id')->all();
        $this->seed(TicketDemoSeeder::class);

        $this->assertSame(27, count($firstIds));
        $this->assertSame($firstIds, Ticket::whereKeyNot($manual->id)->orderBy('id')->pluck('id')->all());
        $this->assertDatabaseHas('tickets', ['id' => $manual->id, 'title' => 'Manual user ticket']);
        $this->assertSame(27, Ticket::whereKeyNot($manual->id)->where('ticket_number', 'like', 'INC-%')->count());
        $this->assertSame(7, Ticket::whereKeyNot($manual->id)->where('status', 'open')->count());
        $this->assertSame(8, Ticket::where('status', 'in_progress')->count());
        $this->assertSame(6, Ticket::where('status', 'resolved')->count());
        $this->assertSame(5, Ticket::where('status', 'closed')->count());
        $this->assertSame(1, Ticket::where('status', 'cancelled')->count());
        $this->assertSame(11, Ticket::whereIn('status', ['resolved', 'closed'])->has('resolution')->count());
        $this->assertSame(0, Ticket::where('status', 'closed')->whereDoesntHave('resolution')->count());
        $this->assertSame(0, Ticket::where('status', 'closed')->whereNull('closed_at')->count());
        $this->assertSame(0, Ticket::where('status', 'resolved')->whereNull('resolved_at')->count());
        $this->assertSame(0, Ticket::where('status', 'closed')->whereHas('resolution', fn ($query) => $query->whereNull('verification_notes'))->count());
        $this->assertSame(1, Ticket::where('status', 'cancelled')->whereHas('logs', fn ($query) => $query->where('action', 'cancelled'))->count());
        $this->assertSame('Login ditolak setelah reset kata sandi', $article->refresh()->ticket->title);
        $this->assertNull($manualArticle->refresh()->ticket_id);
        $this->actingAs($supports[0])->getJson('/api/tickets')->assertOk()->assertJsonPath('data.overall_total', 28);
        $trend = collect($this->getJson('/api/reports')->assertOk()->json('data.trend'))->pluck('total', 'day');
        $this->assertSame(4, (int) $trend[now()->subDays(9)->toDateString()]);
        $this->assertGreaterThan(1, $trend->max());
        $this->getJson('/api/tickets/'.$article->ticket_id)->assertOk()->assertJsonPath('data.title', 'Login ditolak setelah reset kata sandi');
        $articles = collect($this->getJson('/api/knowledge-articles')->assertOk()->json('data.data'))->keyBy('id');
        $this->assertTrue($articles[$article->id]['can_view_linked_ticket']);
    }
}
