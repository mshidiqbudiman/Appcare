<?php
namespace Tests\Feature;

use App\Models\{Category,Ticket,User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ReportAndSpaTest extends TestCase {
    use RefreshDatabase;
    protected function setUp(): void { parent::setUp(); if (config('database.default')!=='pgsql' || config('database.connections.pgsql.database')!=='appcare_test') $this->fail('Tests require appcare_test PostgreSQL database.'); }
    private function user(string $role): User { return User::create(['name'=>ucfirst($role),'email'=>uniqid().'@example.test','password'=>Hash::make('test-only-password'),'role'=>$role]); }
    public function test_spa_login_rejects_wrong_password_and_unknown_email(): void {
        $user=$this->user('support');
        $this->postJson('/spa/login',['email'=>$user->email,'password'=>'incorrect-test-value'])->assertUnauthorized()->assertJsonPath('message','Incorrect email or password.');
        $this->postJson('/spa/login',['email'=>'unknown@example.test','password'=>'incorrect-test-value'])->assertUnauthorized()->assertJsonPath('message','Incorrect email or password.');
        $this->getJson('/api/user')->assertUnauthorized()->assertJsonPath('message','Please sign in to continue.');
    }
    public function test_spa_session_login_preserves_token_api(): void {
        $user=$this->user('support');
        $this->postJson('/spa/login',['email'=>$user->email,'password'=>'test-only-password'])->assertOk()->assertJsonPath('data.role','support');
        $this->getJson('/api/user')->assertOk()->assertJsonPath('data.id',$user->id);
        $this->postJson('/spa/logout')->assertOk();
        \Illuminate\Support\Facades\Auth::forgetGuards();
        $this->getJson('/api/user')->assertUnauthorized();
        $this->postJson('/api/login',['email'=>$user->email,'password'=>'test-only-password'])->assertOk()->assertJsonStructure(['data'=>['token']]);
    }
    public function test_reporting_is_staff_only_and_uses_database_data(): void {
        $reporter=$this->user('reporter'); $support=$this->user('support'); $idle=$this->user('support');
        $category=Category::create(['name'=>'API Integration']);
        Ticket::create(['ticket_number'=>'TEST-REPORT-1','reporter_id'=>$reporter->id,'assigned_to'=>$support->id,'category_id'=>$category->id,'title'=>'Synthetic issue','description'=>'Test','priority'=>'critical','status'=>'open']);
        $this->getJson('/api/reports')->assertUnauthorized();
        $this->actingAs($reporter)->getJson('/api/reports')->assertForbidden();
        $this->actingAs($support)->getJson('/api/reports')->assertOk()->assertJsonPath('data.summary.total',1)->assertJsonPath('data.summary.critical_unresolved',1)->assertJsonCount(2,'data.workload');
        $this->getJson('/api/reports?from=2000-01-01&to=2000-01-02')->assertOk()->assertJsonPath('data.summary.total',0);
        $this->getJson('/api/support-agents')->assertOk()->assertJsonCount(2,'data');
    }
    public function test_cancelled_tickets_are_totalled_but_not_active_or_resolved(): void {
        $reporter=$this->user('reporter'); $support=$this->user('support'); $category=Category::create(['name'=>'Cancellation report']);
        $ticket=Ticket::create(['ticket_number'=>'TEST-CANCEL-REPORT','reporter_id'=>$reporter->id,'assigned_to'=>$support->id,'category_id'=>$category->id,'title'=>'Cancelled issue','description'=>'Test','priority'=>'critical','status'=>'cancelled']);
        $this->actingAs($support)->getJson('/api/reports')->assertOk()->assertJsonPath('data.summary.total',1)->assertJsonPath('data.summary.cancelled',1)->assertJsonPath('data.summary.critical_unresolved',0)->assertJsonPath('data.summary.average_resolution_hours',null)->assertJsonPath('data.workload.0.active',0);
        $this->assertSame('cancelled',$ticket->refresh()->status);
    }
}
