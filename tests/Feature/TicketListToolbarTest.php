<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TicketListToolbarTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        if (config('database.default') !== 'pgsql' || config('database.connections.pgsql.database') !== 'appcare_test') {
            $this->fail('Tests require appcare_test.');
        }
    }

    public function test_filters_sort_and_page_size_apply_before_pagination(): void
    {
        $admin = User::factory()->create(['role' => 'admin'])->refresh();
        $reporter = User::factory()->create(['role' => 'reporter'])->refresh();
        $category = Category::create(['name' => 'Application Error']);
        $otherCategory = Category::create(['name' => 'Authentication']);
        $ids = [];

        for ($index = 1; $index <= 18; $index++) {
            $ticket = Ticket::create([
                'ticket_number' => sprintf('INC-TEST-%04d', $index),
                'reporter_id' => $reporter->id,
                'category_id' => $category->id,
                'title' => sprintf('Issue %02d', $index),
                'description' => 'Test issue',
                'priority' => 'high',
                'status' => 'open',
            ]);
            $ticket->timestamps = false;
            $ticket->created_at = now()->subDays($index <= 2 ? 1 : $index);
            $ticket->save();
            $ids[$index] = $ticket->id;
        }
        Ticket::create([
            'ticket_number' => 'INC-TEST-OTHER', 'reporter_id' => $reporter->id,
            'category_id' => $otherCategory->id, 'title' => 'Issue outside category',
            'description' => 'Other', 'priority' => 'high', 'status' => 'open',
        ]);
        Ticket::create([
            'ticket_number' => 'INC-TEST-LOW', 'reporter_id' => $reporter->id,
            'category_id' => $category->id, 'title' => 'Issue with low priority',
            'description' => 'Other', 'priority' => 'low', 'status' => 'open',
        ]);

        $query = '/api/tickets?search=Issue&status=open&priority=high&category_id='.$category->id;
        $this->actingAs($admin);
        $newest = $this->getJson($query.'&sort=newest&per_page=10')
            ->assertOk()->assertJsonPath('data.total', 18)
            ->assertJsonPath('data.overall_total', 20)
            ->assertJsonPath('data.last_page', 2)
            ->assertJsonCount(10, 'data.data');
        $this->assertSame([$ids[2], $ids[1]], array_column(array_slice($newest->json('data.data'), 0, 2), 'id'));

        $last = $this->getJson($query.'&sort=newest&per_page=15&page=2')
            ->assertOk()->assertJsonPath('data.from', 16)
            ->assertJsonPath('data.to', 18)
            ->assertJsonCount(3, 'data.data');
        $this->assertSame([$ids[16], $ids[17], $ids[18]], array_column($last->json('data.data'), 'id'));

        $oldest = $this->getJson($query.'&sort=oldest&per_page=10')
            ->assertOk()->assertJsonPath('data.last_page', 2);
        $this->assertSame($ids[18], $oldest->json('data.data.0.id'));
        $this->assertSame($ids[2], $this->getJson($query.'&sort=oldest&per_page=10&page=2')->assertOk()->json('data.data.7.id'));
        $this->getJson($query.'&sort=newest&per_page=25')->assertOk()->assertJsonPath('data.last_page', 1)->assertJsonCount(18, 'data.data');
        $this->getJson($query.'&sort=popular')->assertUnprocessable()->assertJsonValidationErrors('sort');
    }
}
