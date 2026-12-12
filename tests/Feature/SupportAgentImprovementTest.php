<?php
namespace Tests\Feature;

use App\Models\{Category,Ticket,User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SupportAgentImprovementTest extends TestCase {
    use RefreshDatabase;

    protected function setUp(): void {
        parent::setUp();
        if (config('database.default')!=='pgsql' || config('database.connections.pgsql.database')!=='appcare_test') $this->fail('Tests require appcare_test.');
    }
    private function user(string $role): User { return User::factory()->create(['role'=>$role]); }
    private function ticket(User $reporter, string $status='open', ?User $agent=null, ?string $number=null): Ticket {
        $category=Category::create(['name'=>'Category '.uniqid()]);
        return Ticket::create(['ticket_number'=>$number??'TEST-'.uniqid(),'reporter_id'=>$reporter->id,'assigned_to'=>$agent?->id,'category_id'=>$category->id,'title'=>'Network issue '.uniqid(),'description'=>'Test incident','priority'=>'medium','status'=>$status]);
    }
    public function test_terminal_tickets_are_read_only_through_api_and_history_is_available(): void {
        $reporter=$this->user('reporter');$agent=$this->user('support');
        foreach (['closed','cancelled'] as $status) {
            $ticket=$this->ticket($reporter,$status,$agent);
            $ticket->logs()->create(['user_id'=>$reporter->id,'action'=>'investigation','notes'=>'Earlier investigation']);
            if ($status==='cancelled') $ticket->logs()->create(['user_id'=>$reporter->id,'action'=>'cancelled','notes'=>'Solved independently','previous_status'=>'in_progress','new_status'=>'cancelled']);
            $this->actingAs($agent);
            $this->patchJson("/api/tickets/{$ticket->id}/assign",['assigned_to'=>$agent->id])->assertStatus(409);
            $this->postJson("/api/tickets/{$ticket->id}/logs",['notes'=>'Late note'])->assertStatus(409);
            $this->postJson("/api/tickets/{$ticket->id}/resolution",['root_cause'=>'Cause','solution'=>'Fix'])->assertStatus(409);
            $this->patchJson("/api/tickets/{$ticket->id}/status",['status'=>'in_progress'])->assertStatus(409);
            $this->patchJson("/api/tickets/{$ticket->id}",['title'=>'Changed'])->assertStatus(409);
            $detail=$this->getJson("/api/tickets/{$ticket->id}")->assertOk()->assertJsonPath('data.assignee.id',$agent->id);
            if ($status==='cancelled') $detail->assertJsonPath('data.cancellation.notes','Solved independently')->assertJsonPath('data.cancellation.user.id',$reporter->id);
            $this->getJson("/api/tickets/{$ticket->id}/logs")->assertOk()->assertJsonPath('data.data.0.notes','Earlier investigation');
            $this->assertDatabaseHas('tickets',['id'=>$ticket->id,'status'=>$status,'assigned_to'=>$agent->id]);
        }
    }
    public function test_resolution_must_be_saved_before_status_transition_and_verification_is_required(): void {
        $reporter=$this->user('reporter');$agent=$this->user('support');$ticket=$this->ticket($reporter,'in_progress',$agent);
        $this->actingAs($agent)->patchJson("/api/tickets/{$ticket->id}/status",['status'=>'resolved'])->assertStatus(409);
        $this->postJson("/api/tickets/{$ticket->id}/resolution",['root_cause'=>'Cause'])->assertUnprocessable();
        $this->patchJson("/api/tickets/{$ticket->id}/status",['status'=>'resolved'])->assertStatus(409);
        $this->postJson("/api/tickets/{$ticket->id}/resolution",['root_cause'=>'Cause','solution'=>'Fix'])->assertCreated();
        $this->patchJson("/api/tickets/{$ticket->id}/status",['status'=>'resolved'])->assertOk();
        $this->patchJson("/api/tickets/{$ticket->id}/assign",['assigned_to'=>$agent->id])->assertStatus(409);
        $this->postJson("/api/tickets/{$ticket->id}/logs",['notes'=>'Late'])->assertStatus(409);
        $this->patchJson("/api/tickets/{$ticket->id}/status",['status'=>'closed'])->assertUnprocessable();
        $this->patchJson("/api/tickets/{$ticket->id}/status",['status'=>'closed','verification_notes'=>'Verified'])->assertOk();
    }
    public function test_related_ticket_search_is_authorized_limited_and_matches_number_or_title(): void {
        $reporter=$this->user('reporter');$support=$this->user('support');$admin=$this->user('admin');
        $open=$this->ticket($reporter,'open',null,'INC-202612-1000');
        $legacy=$this->ticket($reporter,'in_progress',$support,'LEGACY-HELP-1001');
        $legacy->update(['title'=>'Legacy network outage']);
        for ($i=0;$i<12;$i++) $this->ticket($reporter,'in_progress',$support,'INC-202612-'.str_pad((string)(1100+$i),4,'0',STR_PAD_LEFT));
        $this->getJson('/api/tickets/search?search=INC')->assertUnauthorized();
        $this->actingAs($reporter)->getJson('/api/tickets/search?search=INC')->assertForbidden();
        $this->actingAs($support)->getJson('/api/tickets/search?search=IN')->assertUnprocessable();
        $this->getJson('/api/tickets/search?search=INC')->assertOk()->assertJsonCount(10,'data');
        $this->getJson('/api/tickets/search?search=202612-1000')->assertOk()->assertJsonCount(0,'data');
        $this->getJson('/api/tickets/search?search=legacy')->assertOk()->assertJsonPath('data.0.id',$legacy->id)->assertJsonPath('data.0.ticket_number','LEGACY-HELP-1001');
        $this->actingAs($admin)->getJson('/api/tickets/search?search=202612-1000')->assertOk()->assertJsonPath('data.0.id',$open->id);
    }
    public function test_knowledge_article_accepts_optional_related_ticket_and_rejects_ineligible_link(): void {
        $reporter=$this->user('reporter');$support=$this->user('support');$ticket=$this->ticket($reporter,'in_progress',$support);$open=$this->ticket($reporter);
        $payload=['title'=>'Knowledge entry','problem'=>'Network failure','solution'=>'Restart service'];
        $this->actingAs($support)->postJson('/api/knowledge-articles',$payload)->assertCreated()->assertJsonPath('data.ticket_id',null);
        $this->postJson('/api/knowledge-articles',$payload+['ticket_id'=>$ticket->id])->assertCreated()->assertJsonPath('data.ticket_id',$ticket->id);
        $this->postJson('/api/knowledge-articles',$payload+['ticket_id'=>$open->id])->assertUnprocessable();
        $this->actingAs($reporter)->postJson('/api/knowledge-articles',$payload+['ticket_id'=>$ticket->id])->assertForbidden();
    }
}
