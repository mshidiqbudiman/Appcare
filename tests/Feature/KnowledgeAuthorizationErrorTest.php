<?php
namespace Tests\Feature;

use App\Models\{Category,KnowledgeArticle,Ticket,User};
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class KnowledgeAuthorizationErrorTest extends TestCase {
    use RefreshDatabase;
    protected function setUp(): void { parent::setUp(); if (config('database.default')!=='pgsql' || config('database.connections.pgsql.database')!=='appcare_test') $this->fail('Tests require appcare_test.'); }
    private function user(string $role): User { return User::factory()->create(['role'=>$role])->refresh(); }
    private function ticket(User $owner): Ticket {
        $category=Category::create(['name'=>'Knowledge test '.uniqid()]);
        return Ticket::create(['ticket_number'=>'TEST-'.uniqid(),'reporter_id'=>$owner->id,'category_id'=>$category->id,'title'=>'Test issue','description'=>'Test','priority'=>'medium','status'=>'open']);
    }
    public function test_knowledge_search_matches_title_problem_and_solution_and_can_be_empty(): void {
        $support=$this->user('support');
        $this->actingAs($support);
        KnowledgeArticle::create(['title'=>'Needle title','problem'=>'Unrelated problem','solution'=>'Unrelated solution','created_by'=>$support->id]);
        KnowledgeArticle::create(['title'=>'Unrelated title','problem'=>'Needle problem','solution'=>'Unrelated solution','created_by'=>$support->id]);
        KnowledgeArticle::create(['title'=>'Another title','problem'=>'Another problem','solution'=>'Needle solution','created_by'=>$support->id]);

        $this->getJson('/api/knowledge-articles?search=NEEDLE')->assertOk()->assertJsonPath('data.total',3);
        $this->getJson('/api/knowledge-articles?search=missing')->assertOk()->assertJsonPath('data.total',0)->assertJsonCount(0,'data.data');
    }
    public function test_knowledge_category_filter_combines_with_search_and_keeps_legacy_articles(): void {
        $support=$this->user('support');
        $network=Category::create(['name'=>'Network '.uniqid()]);
        $hardware=Category::create(['name'=>'Hardware '.uniqid()]);
        $matching=KnowledgeArticle::create(['category_id'=>$network->id,'title'=>'VPN problem','problem'=>'Connection drops','solution'=>'Reconnect VPN','created_by'=>$support->id]);
        KnowledgeArticle::create(['category_id'=>$network->id,'title'=>'Network printer','problem'=>'Printer offline','solution'=>'Restart printer','created_by'=>$support->id]);
        KnowledgeArticle::create(['category_id'=>$hardware->id,'title'=>'VPN hardware','problem'=>'Device failure','solution'=>'Replace device','created_by'=>$support->id]);
        $legacy=KnowledgeArticle::create(['title'=>'Legacy article','problem'=>'Old issue','solution'=>'Old solution','created_by'=>$support->id]);
        $this->actingAs($support);

        $all=$this->getJson('/api/knowledge-articles')->assertOk()->assertJsonPath('data.total',4)->json('data.data');
        $this->assertNull(collect($all)->firstWhere('id',$legacy->id)['category']);
        $this->assertSame($network->name,collect($all)->firstWhere('id',$matching->id)['category']['name']);
        $filtered=$this->getJson('/api/knowledge-articles?category_id='.$network->id.'&search=VPN')->assertOk()->assertJsonPath('data.total',1)->json('data.data');
        $this->assertSame($matching->id,$filtered[0]['id']);
        $this->getJson('/api/knowledge-articles?category_id='.$network->id.'&search=missing')->assertOk()->assertJsonPath('data.total',0);
        $this->getJson('/api/knowledge-articles?category_id=999999')->assertUnprocessable();
    }
    public function test_staff_can_create_categorized_article_and_uncategorized_article(): void {
        $support=$this->user('support');
        $category=Category::create(['name'=>'Application '.uniqid()]);
        $payload=['title'=>'New article','problem'=>'Problem','solution'=>'Solution'];
        $this->actingAs($support)->postJson('/api/knowledge-articles',$payload+['category_id'=>$category->id])
            ->assertCreated()->assertJsonPath('data.category_id',$category->id);
        $this->postJson('/api/knowledge-articles',$payload)->assertCreated()->assertJsonPath('data.category_id',null);
        $this->postJson('/api/knowledge-articles',$payload+['category_id'=>999999])->assertUnprocessable()->assertJsonValidationErrors('category_id');
    }
    public function test_knowledge_article_hides_foreign_link_but_preserves_authorized_links(): void {
        $reporter=$this->user('reporter');$other=$this->user('reporter');$support=$this->user('support');$admin=$this->user('admin');
        $foreign=$this->ticket($other);$mine=$this->ticket($reporter);
        $foreignArticle=KnowledgeArticle::create(['ticket_id'=>$foreign->id,'title'=>'Foreign article','problem'=>'Problem','solution'=>'Solution','created_by'=>$support->id]);
        $mineArticle=KnowledgeArticle::create(['ticket_id'=>$mine->id,'title'=>'Mine article','problem'=>'Problem','solution'=>'Solution','created_by'=>$support->id]);
        $this->actingAs($reporter);
        DB::enableQueryLog();DB::flushQueryLog();
        $articles=$this->getJson('/api/knowledge-articles')->assertOk()->json('data.data');
        $ticketQueries=collect(DB::getQueryLog())->filter(fn($query)=>str_contains(strtolower($query['query']),'from "tickets"'))->count();
        $this->assertSame(1,$ticketQueries);
        DB::disableQueryLog();
        $byId=collect($articles)->keyBy('id');
        $this->assertFalse($byId[$foreignArticle->id]['can_view_linked_ticket']);
        $this->assertNull($byId[$foreignArticle->id]['ticket_id']);
        $this->assertTrue($byId[$mineArticle->id]['can_view_linked_ticket']);
        $this->assertSame($mine->id,$byId[$mineArticle->id]['ticket_id']);
        $this->getJson("/api/tickets/{$foreign->id}")->assertForbidden();
        $this->getJson("/api/tickets/{$mine->id}")->assertOk();
        $supportArticles=collect($this->actingAs($support)->getJson('/api/knowledge-articles')->assertOk()->json('data.data'))->keyBy('id');
        $this->assertTrue($supportArticles[$foreignArticle->id]['can_view_linked_ticket']);
        $adminArticles=collect($this->actingAs($admin)->getJson('/api/knowledge-articles')->assertOk()->json('data.data'))->keyBy('id');
        $this->assertSame($foreign->id,$adminArticles[$foreignArticle->id]['ticket_id']);
        $this->assertSame($foreign->id,$foreignArticle->refresh()->ticket_id);
    }
    public function test_unexpected_database_exception_is_safe_for_api_and_spa_and_logs_are_sanitized(): void {
        $marker='private-test-marker';
        Log::spy();
        User::creating(function () use ($marker) { throw new QueryException('pgsql','insert into users (private_field) values (?)',[$marker],new \PDOException('Database internal detail')); });
        $response=$this->postJson('/api/register',['name'=>'Example User','email'=>'safe@example.test','password'=>'test-only-password','password_confirmation'=>'test-only-password']);
        $response->assertStatus(500)->assertExactJson(['message'=>'Something went wrong. Please try again later.']);
        $this->assertStringNotContainsString($marker,$response->getContent());
        Log::shouldHaveReceived('error')->once()->withArgs(fn($message,$context)=>$message==='Unhandled application exception' && !str_contains(json_encode($context),$marker) && $context['type']===QueryException::class);
        User::flushEventListeners();
        $user=$this->user('reporter');
        User::retrieved(function () use ($marker) { throw new QueryException('pgsql','select * from users where private_field = ?',[$marker],new \PDOException('Database internal detail')); });
        $response=$this->postJson('/spa/login',['email'=>$user->email,'password'=>'test-only-password']);
        $response->assertStatus(500)->assertExactJson(['message'=>'Something went wrong. Please try again later.']);
        $this->assertStringNotContainsString($marker,$response->getContent());
    }
    public function test_validation_errors_remain_field_level(): void {
        $this->postJson('/api/register',['name'=>'Example','email'=>'invalid','password'=>'short','password_confirmation'=>'different'])
            ->assertUnprocessable()->assertJsonValidationErrors(['email','password']);
        $this->getJson('/api/user')->assertUnauthorized()->assertJsonPath('message','Please sign in to continue.');
        $this->getJson('/api/does-not-exist')->assertNotFound()->assertJsonPath('message','The requested resource was not found.');
    }
}
