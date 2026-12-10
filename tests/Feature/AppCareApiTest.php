<?php
namespace Tests\Feature;

use App\Models\{Category,Ticket,User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AppCareApiTest extends TestCase {
    use RefreshDatabase;
    protected function setUp(): void { parent::setUp(); if (config('database.default')!=='pgsql' || config('database.connections.pgsql.database')!=='appcare_test') $this->fail('Tests require the separate appcare_test PostgreSQL database.'); }
    private function actor(string $role): User { return User::create(['name'=>$role,'email'=>uniqid($role).'@example.test','password'=>Hash::make('test-only-password'),'role'=>$role]); }
    private function category(): Category { return Category::create(['name'=>'API Integration '.uniqid(),'description'=>'Test']); }
    private function ticket(User $reporter): Ticket { return Ticket::create(['ticket_number'=>'TEST-'.uniqid(),'reporter_id'=>$reporter->id,'category_id'=>$this->category()->id,'title'=>'API failure','description'=>'Synthetic incident','priority'=>'high','status'=>'open']); }
    public function test_login_and_protected_route(): void { $user=$this->actor('reporter'); $this->getJson('/api/user')->assertUnauthorized(); $this->postJson('/api/login',['email'=>$user->email,'password'=>'wrong'])->assertUnauthorized(); $this->postJson('/api/login',['email'=>$user->email,'password'=>'test-only-password'])->assertOk()->assertJsonStructure(['data'=>['token','user']]); }
    public function test_reporter_creates_and_only_sees_own_ticket(): void { $reporter=$this->actor('reporter'); $other=$this->actor('reporter'); $foreign=$this->ticket($other); $this->actingAs($reporter)->postJson('/api/tickets',['category_id'=>$foreign->category_id,'title'=>'Created by reporter','description'=>'Example','priority'=>'medium','status'=>'closed','reporter_id'=>$other->id])->assertCreated()->assertJsonPath('data.status','open')->assertJsonPath('data.reporter_id',$reporter->id); $this->getJson('/api/tickets/'.$foreign->id)->assertForbidden(); $this->getJson('/api/tickets')->assertOk()->assertJsonCount(1,'data.data'); }
    public function test_status_requires_resolution_and_verification(): void { $reporter=$this->actor('reporter'); $support=$this->actor('support'); $ticket=$this->ticket($reporter); $this->actingAs($support)->patchJson("/api/tickets/{$ticket->id}/status",['status'=>'resolved'])->assertStatus(409); $this->patchJson("/api/tickets/{$ticket->id}/status",['status'=>'in_progress'])->assertOk(); $this->patchJson("/api/tickets/{$ticket->id}/status",['status'=>'resolved'])->assertStatus(409); $this->postJson("/api/tickets/{$ticket->id}/resolution",['root_cause'=>'Configuration','solution'=>'Correct setting'])->assertCreated(); $this->patchJson("/api/tickets/{$ticket->id}/status",['status'=>'resolved'])->assertOk(); $this->patchJson("/api/tickets/{$ticket->id}/status",['status'=>'closed'])->assertUnprocessable(); $this->patchJson("/api/tickets/{$ticket->id}/status",['status'=>'closed','verification_notes'=>'Verified'])->assertOk(); $this->assertDatabaseCount('ticket_logs',4); }
    public function test_reporter_cannot_assign_or_resolve(): void { $reporter=$this->actor('reporter'); $support=$this->actor('support'); $ticket=$this->ticket($reporter); $this->actingAs($reporter)->patchJson("/api/tickets/{$ticket->id}/assign",['assigned_to'=>$support->id])->assertForbidden(); $this->postJson("/api/tickets/{$ticket->id}/resolution",['root_cause'=>'Cause','solution'=>'Fix'])->assertForbidden(); }
    public function test_admin_lists_all_tickets_and_new_ticket_without_filters(): void {
        $admin=$this->actor('admin'); $reporter=$this->actor('reporter'); $first=$this->ticket($reporter);
        $this->actingAs($admin)->getJson('/api/tickets')->assertOk()->assertJsonCount(1,'data.data')->assertJsonPath('data.data.0.id',$first->id);
        $created=$this->postJson('/api/tickets',['category_id'=>$first->category_id,'title'=>'New incident','description'=>'Example','priority'=>'medium'])->assertCreated()->json('data.id');
        $response=$this->getJson('/api/tickets')->assertOk()->assertJsonCount(2,'data.data');
        $this->assertContains($created,array_column($response->json('data.data'),'id'));
    }
    public function test_valid_combined_filters_and_pagination(): void {
        $admin=$this->actor('admin');$reporter=$this->actor('reporter');$ticket=$this->ticket($reporter);
        $this->actingAs($admin)->getJson('/api/tickets?search=API&status=open&priority=high&category_id='.$ticket->category_id.'&per_page=1')
            ->assertOk()->assertJsonCount(1,'data.data')->assertJsonPath('data.total',1)->assertJsonPath('data.data.0.id',$ticket->id);
        $this->getJson('/api/tickets?status=closed')->assertOk()->assertJsonCount(0,'data.data');
    }
    public function test_invalid_filters_are_rejected(): void {
        $this->actingAs($this->actor('admin'))->getJson('/api/tickets?status=bogus&priority=urgent&category_id=abc&search[]=x')
            ->assertUnprocessable()->assertJsonValidationErrors(['status','priority','category_id','search']);
    }
    public function test_support_sees_all_and_reporter_only_own_tickets(): void {
        $reporter=$this->actor('reporter');$other=$this->actor('reporter');$support=$this->actor('support');
        $mine=$this->ticket($reporter);$foreign=$this->ticket($other);
        $this->actingAs($support)->getJson('/api/tickets')->assertOk()->assertJsonCount(2,'data.data');
        $this->actingAs($reporter)->getJson('/api/tickets')->assertOk()->assertJsonCount(1,'data.data')->assertJsonPath('data.data.0.id',$mine->id);
        $this->getJson('/api/tickets/'.$foreign->id)->assertForbidden();
    }
}

