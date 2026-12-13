<?php
namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserManagementTest extends TestCase {
    use RefreshDatabase;
    protected function setUp(): void { parent::setUp(); if (config('database.default')!=='pgsql' || config('database.connections.pgsql.database')!=='appcare_test') $this->fail('Tests require appcare_test.'); }
    private function user(string $role): User { return User::factory()->create(['role'=>$role])->refresh(); }
    public function test_admin_adds_support_to_existing_reporter_without_duplicate_account_or_role(): void {
        $admin=$this->user('admin'); $reporter=$this->user('reporter'); $support=$this->user('support');
        $password='existing-password'; $reporter->update(['password'=>\Illuminate\Support\Facades\Hash::make($password)]);
        $this->actingAs($reporter)->postJson("/api/users/{$reporter->id}/roles",['role'=>'support'])->assertForbidden();
        $this->actingAs($support)->postJson("/api/users/{$reporter->id}/roles",['role'=>'support'])->assertForbidden();
        $this->actingAs($admin)->postJson("/api/users/{$reporter->id}/roles",['role'=>'support'])->assertOk()->assertJsonPath('data.roles.0','support')->assertJsonPath('data.roles.1','reporter');
        $this->postJson("/api/users/{$reporter->id}/roles",['role'=>'support'])->assertOk();
        $this->assertSame(1,$reporter->roles()->where('name','support')->count());
        $this->assertSame(1,User::where('email',$reporter->email)->count());
        $this->getJson('/api/users?search='.$reporter->email)->assertOk()->assertJsonCount(1,'data.users.data');
        $this->getJson('/api/users?role=support&search='.$reporter->email)->assertOk()->assertJsonCount(1,'data.users.data');
        $this->postJson('/api/users',['name'=>'Duplicate','email'=>$reporter->email,'role'=>'support','password'=>'password123','password_confirmation'=>'password123'])->assertUnprocessable()->assertJsonValidationErrors('email');
        \Illuminate\Support\Facades\Auth::forgetGuards();
        $this->postJson('/spa/login',['email'=>$reporter->email,'password'=>$password])->assertOk()->assertJsonPath('data.id',$reporter->id);
        $this->getJson('/api/reports')->assertOk();
        $this->getJson('/api/support-agents')->assertOk()->assertJsonFragment(['id'=>$reporter->id,'name'=>$reporter->name,'role'=>'reporter']);
        $category=\App\Models\Category::create(['name'=>'Combined role category']);
        $ticket=$this->postJson('/api/tickets',['category_id'=>$category->id,'title'=>'Owned incident','description'=>'Can still report','priority'=>'low'])->assertCreated()->json('data.id');
        $this->patchJson("/api/tickets/{$ticket}/cancel",['reason'=>'No longer needed'])->assertOk();
    }
    private function payload(string $email): array { return ['name'=>'New User','email'=>$email,'password'=>'test-only-password','password_confirmation'=>'test-only-password']; }

    public function test_public_registration_normalizes_email_hashes_password_and_forces_reporter_role(): void {
        $payload=$this->payload('  New.User@Example.Test  ')+['role'=>'admin','is_active'=>false];
        $this->postJson('/api/register',$payload)->assertCreated()->assertJsonPath('data.email','new.user@example.test')->assertJsonPath('data.role','reporter')->assertJsonPath('data.is_active',true)->assertJsonMissingPath('data.password');
        $user=User::where('email','new.user@example.test')->firstOrFail();
        $this->assertTrue(Hash::check('test-only-password',$user->password));
        $this->assertNotSame('test-only-password',$user->password);
        $this->postJson('/api/register',$this->payload('NEW.USER@example.test'))->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->postJson('/api/register',$this->payload('other@example.test')+['role'=>'support'])->assertCreated()->assertJsonPath('data.role','reporter');
        $bad=$this->payload('bad@example.test');$bad['password_confirmation']='mismatch';
        $this->postJson('/api/register',$bad)->assertUnprocessable()->assertJsonValidationErrors('password');
    }
    public function test_admin_management_create_edit_status_and_protection(): void {
        $admin=$this->user('admin');$reporter=$this->user('reporter');$support=$this->user('support');
        $this->getJson('/api/users')->assertUnauthorized();
        $this->actingAs($reporter)->getJson('/api/users')->assertForbidden();
        $this->postJson('/api/users',$this->payload('forbidden@example.test')+['role'=>'support'])->assertForbidden();
        $this->actingAs($admin);
        $created=$this->postJson('/api/users',$this->payload('  Support.New@Example.Test  ')+['role'=>'support'])->assertCreated()->assertJsonPath('data.email','support.new@example.test')->assertJsonPath('data.role','support')->assertJsonMissingPath('data.password')->json('data.id');
        $this->assertTrue(Hash::check('test-only-password',User::findOrFail($created)->password));
        $this->postJson('/api/users',$this->payload('bad-role@example.test')+['role'=>'admin'])->assertUnprocessable()->assertJsonValidationErrors('role');
        $this->patchJson("/api/users/{$created}",['name'=>'Updated Name','email'=>' UPDATED@Example.Test ','role'=>'admin'])->assertOk()->assertJsonPath('data.email','updated@example.test')->assertJsonPath('data.role','support');
        $this->patchJson("/api/users/{$created}/status",['is_active'=>false])->assertOk()->assertJsonPath('data.is_active',false);
        $this->assertDatabaseHas('users',['id'=>$created,'is_active'=>false]);
        $this->patchJson("/api/users/{$created}/status",['is_active'=>true])->assertOk()->assertJsonPath('data.is_active',true);
        $this->patchJson("/api/users/{$admin->id}/status",['is_active'=>false])->assertForbidden();
        $this->patchJson("/api/users/{$admin->id}",['name'=>'Changed','email'=>'changed@example.test'])->assertForbidden();
        $this->assertSame($admin->email,$admin->refresh()->email);
        $this->assertSame('support',$support->refresh()->role);
    }
    public function test_inactive_account_cannot_login_or_use_existing_session_or_token(): void {
        $user=$this->user('reporter');
        $this->postJson('/spa/login',['email'=>$user->email,'password'=>'password'])->assertOk();
        $user->update(['is_active'=>false]);
        $this->getJson('/api/user')->assertForbidden();
        \Illuminate\Support\Facades\Auth::forgetGuards();
        $this->postJson('/spa/login',['email'=>$user->email,'password'=>'password'])->assertUnauthorized();
        $this->postJson('/api/login',['email'=>$user->email,'password'=>'password'])->assertUnauthorized();
        $token=$user->createToken('test')->plainTextToken;
        $this->withToken($token)->getJson('/api/user')->assertForbidden();
    }
    public function test_user_search_filters_summary_and_pagination_exclude_hashes(): void {
        $admin=$this->user('admin');
        for($i=0;$i<17;$i++) $this->user('reporter')->update(['name'=>'Search Person '.$i]);
        $inactive=$this->user('support');$inactive->update(['name'=>'Search Support','is_active'=>false]);
        $this->actingAs($admin)->getJson('/api/users?search=Search&per_page=10')->assertOk()->assertJsonPath('data.users.total',18)->assertJsonCount(10,'data.users.data')->assertJsonPath('data.summary.inactive',1)->assertJsonMissingPath('data.users.data.0.password');
        $this->getJson('/api/users?role=support&status=inactive')->assertOk()->assertJsonPath('data.users.total',1)->assertJsonPath('data.users.data.0.id',$inactive->id);
        $this->getJson('/api/users?search='.$inactive->email)->assertOk()->assertJsonPath('data.users.total',1);
        $this->getJson('/api/users?per_page=10&page=2')->assertOk()->assertJsonPath('data.users.current_page',2);
    }
    public function test_registration_is_rate_limited(): void {
        for($i=0;$i<5;$i++) $this->postJson('/api/register',$this->payload("rate-{$i}@example.test"))->assertCreated();
        $this->postJson('/api/register',$this->payload('rate-last@example.test'))->assertStatus(429)->assertJsonPath('message','Too many requests. Please try again later.');
    }
}
