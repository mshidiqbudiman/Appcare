<?php
namespace App\Http\Controllers;

use App\Http\Requests\ApiRequest;
use App\Support\LoginAttempts;
use App\Models\{Category,KnowledgeArticle,Ticket,User};
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class ApiController extends Controller {
    private function ok(mixed $data, int $code = 200): JsonResponse { return response()->json(['data'=>$data],$code); }
    private function fail(string $message, int $code): JsonResponse { return response()->json(['message'=>$message],$code); }
    private function canView(Ticket $ticket): bool { return $ticket->canBeViewedBy(Auth::user()); }
    private function staff(): bool { return Auth::user()->hasRole('admin') || Auth::user()->hasRole('support'); }
    private function log(Ticket $ticket, string $action, string $notes, ?string $previous = null, ?string $next = null): void { $ticket->logs()->create(['user_id'=>Auth::id(),'action'=>$action,'notes'=>$notes,'previous_status'=>$previous,'new_status'=>$next]); }

    public function login(ApiRequest $request, LoginAttempts $attempts): JsonResponse {
        $data=$request->validated();
        if ($failure=$attempts->attempt($data['email'],$data['password'],$request->ip())) return $failure;
        $user=Auth::guard('web')->user();
        $user->setAttribute('roles', $user->roleNames());
        return $this->ok(['user'=>$user,'token'=>$user->createToken($data['device_name']??'api')->plainTextToken]);
    }
    public function logout(Request $request): JsonResponse { $request->user()->currentAccessToken()?->delete(); return $this->ok(['message'=>'Logged out.']); }
    public function user(Request $request): JsonResponse { $user=$request->user(); $user->setAttribute('roles', $user->roleNames()); return $this->ok($user); }
    public function tickets(ApiRequest $request): JsonResponse {
        $d=$request->validated(); $q=Ticket::query()->with(['category','reporter','assignee']);
        if (!$this->staff()) $q->where('reporter_id',Auth::id());
        $overall=(clone $q)->count();
        foreach (['status','priority','category_id'] as $key) if (isset($d[$key])) $q->where($key,$d[$key]);
        if (isset($d['search'])) { $term='%'.addcslashes($d['search'],'%_\\').'%'; $q->where(fn($query)=>$query->where('title','ilike',$term)->orWhere('ticket_number','ilike',$term)); }
        $result=($d['sort']??'newest')==='oldest'
            ? $q->orderBy('created_at')->orderBy('id')->paginate($d['per_page']??15)
            : $q->orderByDesc('created_at')->orderByDesc('id')->paginate($d['per_page']??15);
        return $this->ok($result->toArray()+['overall_total'=>$overall]);
    }
    public function ticketSummary(): JsonResponse {
        $q=Ticket::query();
        if (!$this->staff()) $q->where('reporter_id',Auth::id());
        $counts=(clone $q)->selectRaw('status, COUNT(*) AS total')->groupBy('status')->pluck('total','status');
        return $this->ok(['total'=>$q->count(),'open'=>(int)($counts['open']??0),'in_progress'=>(int)($counts['in_progress']??0),'resolved'=>(int)($counts['resolved']??0),'closed'=>(int)($counts['closed']??0),'cancelled'=>(int)($counts['cancelled']??0)]);
    }
    public function searchTickets(ApiRequest $request): JsonResponse {
        if (!$this->staff()) return $this->fail('Forbidden.',403);
        $search=trim($request->validated()['search']);
        if (mb_strlen($search)<3) return $this->fail('Search must contain at least 3 characters.',422);
        $term='%'.addcslashes($search,'%_\\').'%';
        $q=Ticket::query()->select(['id','ticket_number','title'])
            ->where(fn($query)=>$query->where('ticket_number','ilike',$term)->orWhere('title','ilike',$term));
        if (Auth::user()->hasRole('support') && !Auth::user()->hasRole('admin')) $q->where('status','!=','open');
        return $this->ok($q->orderByDesc('created_at')->orderByDesc('id')->limit(10)->get());
    }
    public function createTicket(ApiRequest $request): JsonResponse {
        $ticket=DB::transaction(function () use ($request) { $number=DB::selectOne("SELECT nextval('incident_ticket_number_seq') AS number")->number; $ticket=Ticket::create($request->validated()+['ticket_number'=>'INC-'.now()->format('Ym').'-'.str_pad((string)$number,4,'0',STR_PAD_LEFT),'reporter_id'=>Auth::id(),'status'=>'open']); $this->log($ticket,'created','Ticket created.',null,'open'); return $ticket; });
        return $this->ok($ticket->load(['category','logs']),201);
    }
    public function ticket(Ticket $ticket): JsonResponse {
        if (!$this->canView($ticket)) return $this->fail('Forbidden.',403);
        $ticket->load(['category','reporter','assignee','resolution']);
        $ticket->setAttribute('cancellation',$ticket->status==='cancelled'
            ? $ticket->logs()->where('action','cancelled')->with('user:id,name,role')->orderByDesc('id')->first()
            : null);
        return $this->ok($ticket);
    }
    public function updateTicket(ApiRequest $request, Ticket $ticket): JsonResponse {
        if (!$this->staff() && ($ticket->reporter_id!==Auth::id() || $ticket->status!=='open')) return $this->fail('Forbidden.',403);
        if (in_array($ticket->status,['closed','cancelled'],true)) return $this->fail('Ticket cannot be edited.',409);
        $ticket->update($request->validated()); return $this->ok($ticket->refresh());
    }
    public function assign(ApiRequest $request, Ticket $ticket): JsonResponse {
        if (!$this->staff()) return $this->fail('Forbidden.',403);
        if (!in_array($ticket->status,['open','in_progress'],true)) return $this->fail('Ticket cannot be assigned.',409);
        $user=User::findOrFail($request->validated()['assigned_to']); if (!$user->hasRole('admin') && !$user->hasRole('support')) return $this->fail('Assignee must be staff.',422);
        DB::transaction(function () use ($ticket,$user) { $old=$ticket->assigned_to; $ticket->update(['assigned_to'=>$user->id]); $this->log($ticket,'assigned',"Assignment changed from ".($old??'none')." to {$user->id}."); });
        return $this->ok($ticket->refresh());
    }
    public function status(ApiRequest $request, Ticket $ticket): JsonResponse {
        if (!$this->staff()) return $this->fail('Forbidden.',403);
        $d=$request->validated();
        $failure=DB::transaction(function () use ($ticket,$d) {
            $ticket=Ticket::whereKey($ticket->id)->lockForUpdate()->firstOrFail();
            $next=['open'=>'in_progress','in_progress'=>'resolved','resolved'=>'closed'][$ticket->status]??null;
            if ($next!==$d['status']) return ['Invalid status transition.',409];
            if ($next==='resolved' && !$ticket->resolution()->exists()) return ['Resolution required.',409];
            if ($next==='closed' && empty(trim($d['verification_notes']??''))) return ['Verification required.',422];
            $old=$ticket->status; $fields=['status'=>$next]; if ($next==='resolved') $fields['resolved_at']=now(); if ($next==='closed') { $fields['closed_at']=now(); $ticket->resolution()->update(['verification_notes'=>$d['verification_notes']]); } $ticket->update($fields); $this->log($ticket,'status_changed',$next==='closed'?$d['verification_notes']:"Status changed to {$next}.",$old,$next);
            return null;
        });
        if ($failure) return $this->fail(...$failure);
        return $this->ok($ticket->refresh()->load('resolution'));
    }
    public function cancel(ApiRequest $request, Ticket $ticket): JsonResponse {
        if (!Auth::user()->hasRole('reporter') || $ticket->reporter_id!==Auth::id()) return $this->fail('Forbidden.',403);
        $reason=trim($request->validated()['reason']);
        if (mb_strlen($reason)<3) return $this->fail('Cancellation reason must be at least 3 characters.',422);
        $failure=DB::transaction(function () use ($ticket,$reason) {
            $ticket=Ticket::whereKey($ticket->id)->lockForUpdate()->firstOrFail();
            if ($ticket->reporter_id!==Auth::id()) return ['Forbidden.',403];
            if (!in_array($ticket->status,['open','in_progress'],true)) return ['Ticket cannot be cancelled.',409];
            $old=$ticket->status;
            $ticket->update(['status'=>'cancelled']);
            $this->log($ticket,'cancelled',$reason,$old,'cancelled');
            return null;
        });
        if ($failure) return $this->fail(...$failure);
        return $this->ok($ticket->refresh());
    }
    public function createLog(ApiRequest $request, Ticket $ticket): JsonResponse { if (!$this->staff()) return $this->fail('Forbidden.',403); if (!in_array($ticket->status,['open','in_progress'],true)) return $this->fail('Ticket cannot be investigated.',409); $log=$ticket->logs()->create(['user_id'=>Auth::id(),'action'=>'investigation','notes'=>$request->validated()['notes']]); return $this->ok($log,201); }
    public function logs(Ticket $ticket): JsonResponse { if (!$this->canView($ticket)) return $this->fail('Forbidden.',403); return $this->ok($ticket->logs()->with('user:id,name,role')->orderBy('created_at')->paginate(20)); }
    public function resolution(ApiRequest $request, Ticket $ticket): JsonResponse {
        if (!$this->staff()) return $this->fail('Forbidden.',403); if ($ticket->status!=='in_progress' || $ticket->resolution()->exists()) return $this->fail('Resolution cannot be recorded.',409);
        $resolution=DB::transaction(function () use ($request,$ticket) { $resolution=$ticket->resolution()->create($request->validated()+['resolved_by'=>Auth::id()]); $this->log($ticket,'resolution_recorded','Root cause and solution recorded.'); return $resolution; }); return $this->ok($resolution,201);
    }
    public function categories(): JsonResponse { return $this->ok(Category::withCount('tickets')->orderBy('name')->get()); }
    public function supportAgents(): JsonResponse { if (!$this->staff()) return $this->fail('Forbidden.',403); return $this->ok(User::whereIn('role',['admin','support'])->orWhereHas('roles',fn($q)=>$q->where('name','support'))->orderBy('name')->get(['id','name','role'])->map(fn($user)=>$user->only(['id','name','role'])+['roles'=>$user->roleNames()])); }
    public function createCategory(ApiRequest $request): JsonResponse { if (!Auth::user()->hasRole('admin')) return $this->fail('Forbidden.',403); return $this->ok(Category::create($request->validated()),201); }
    public function updateCategory(ApiRequest $request, Category $category): JsonResponse { if (!Auth::user()->hasRole('admin')) return $this->fail('Forbidden.',403); $category->update($request->validated()); return $this->ok($category->refresh()); }
    public function articles(Request $request): JsonResponse {
        $d=$request->validate(['search'=>'sometimes|string|max:100','category_id'=>'sometimes|integer|exists:categories,id','page'=>'sometimes|integer|min:1','sort'=>'sometimes|in:newest,oldest,title_asc,title_desc']);
        $q=KnowledgeArticle::with('category:id,name');
        if (!empty($d['search'])) { $term='%'.addcslashes($d['search'],'%_\\').'%'; $q->where(fn($query)=>$query->where('title','ilike',$term)->orWhere('problem','ilike',$term)->orWhere('checks','ilike',$term)->orWhere('solution','ilike',$term)); }
        if (isset($d['category_id'])) $q->where('category_id',$d['category_id']);
        $sort=$d['sort']??'newest';
        $result=match ($sort) {
            'oldest'=>$q->orderBy('created_at')->orderBy('id')->paginate(15),
            'title_asc'=>$q->orderBy('title')->orderBy('id')->paginate(15),
            'title_desc'=>$q->orderByDesc('title')->orderBy('id')->paginate(15),
            default=>$q->orderByDesc('created_at')->orderByDesc('id')->paginate(15),
        };
        $ticketIds=$result->getCollection()->pluck('ticket_id')->filter()->unique();
        $visible=Ticket::visibleTo($request->user())->whereIn('id',$ticketIds)->pluck('id')->flip();
        $result->through(function ($article) use ($visible) {
            $data=$article->toArray();
            $allowed=$article->ticket_id!==null && $visible->has($article->ticket_id);
            $data['can_view_linked_ticket']=$allowed;
            if (!$allowed) $data['ticket_id']=null;
            return $data;
        });
        return $this->ok($result);
    }
    public function createArticle(ApiRequest $request): JsonResponse { if (!$this->staff()) return $this->fail('Forbidden.',403); $d=$request->validated(); if (!empty($d['ticket_id']) && Auth::user()->hasRole('support') && !Auth::user()->hasRole('admin') && Ticket::find($d['ticket_id'])->status==='open') return $this->fail('Ticket has no investigation.',422); return $this->ok(KnowledgeArticle::create($d+['created_by'=>Auth::id()]),201); }
    public function deleteArticle(KnowledgeArticle $article): JsonResponse {
        if (!$this->staff()) return $this->fail('Forbidden.',403);
        $article->delete();
        return $this->ok(['message'=>'Article deleted.']);
    }
}
