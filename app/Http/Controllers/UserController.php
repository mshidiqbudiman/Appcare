<?php
namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class UserController extends Controller {
    private function admin(Request $request): bool { return $request->user()?->role==='admin'; }
    private function forbidden(): JsonResponse { return response()->json(['message'=>'Forbidden.'],403); }
    private function normalizeEmail(Request $request): void {
        if (is_string($request->input('email'))) $request->merge(['email'=>mb_strtolower(trim($request->input('email')))]);
    }
    private function emailRules(?User $except=null): array {
        return ['required','email','max:255',function ($attribute,$value,$fail) use ($except) {
            $query=User::whereRaw('LOWER(email) = ?',[$value]);
            if ($except) $query->where('id','!=',$except->id);
            if ($query->exists()) $fail('The email has already been taken.');
        }];
    }
    private function safe(User $user): array { return $user->only(['id','name','email','role','is_active','created_at']); }
    private function duplicateEmail(): never { throw ValidationException::withMessages(['email'=>'The email has already been taken.']); }

    public function register(Request $request): JsonResponse {
        $this->normalizeEmail($request);
        $data=$request->validate(['name'=>'required|string|max:255','email'=>$this->emailRules(),'password'=>'required|string|min:8|confirmed']);
        try { $user=User::create(['name'=>trim($data['name']),'email'=>$data['email'],'password'=>Hash::make($data['password']),'role'=>'reporter','is_active'=>true]); }
        catch (UniqueConstraintViolationException $e) { $this->duplicateEmail(); }
        return response()->json(['data'=>$this->safe($user)],201);
    }
    public function index(Request $request): JsonResponse {
        if (!$this->admin($request)) return $this->forbidden();
        $data=$request->validate(['search'=>'sometimes|string|max:100','role'=>['sometimes',Rule::in(['admin','support','reporter'])],'status'=>['sometimes',Rule::in(['active','inactive'])],'page'=>'sometimes|integer|min:1','per_page'=>'sometimes|integer|min:1|max:100']);
        $base=User::query();
        $summary=['total'=>(clone $base)->count(),'reporters'=>(clone $base)->where('role','reporter')->count(),'support_agents'=>(clone $base)->where('role','support')->count(),'active'=>(clone $base)->where('is_active',true)->count(),'inactive'=>(clone $base)->where('is_active',false)->count()];
        $query=User::query()->select(['id','name','email','role','is_active','created_at']);
        if (!empty($data['search'])) { $term='%'.addcslashes(trim($data['search']),'%_\\').'%';$query->where(fn($q)=>$q->where('name','ilike',$term)->orWhere('email','ilike',$term)); }
        if (!empty($data['role'])) $query->where('role',$data['role']);
        if (!empty($data['status'])) $query->where('is_active',$data['status']==='active');
        return response()->json(['data'=>['summary'=>$summary,'users'=>$query->orderByDesc('created_at')->orderByDesc('id')->paginate($data['per_page']??15)]]);
    }
    public function store(Request $request): JsonResponse {
        if (!$this->admin($request)) return $this->forbidden();
        $this->normalizeEmail($request);
        $data=$request->validate(['name'=>'required|string|max:255','email'=>$this->emailRules(),'role'=>['required',Rule::in(['reporter','support'])],'password'=>'required|string|min:8|confirmed']);
        try { $user=User::create(['name'=>trim($data['name']),'email'=>$data['email'],'role'=>$data['role'],'password'=>Hash::make($data['password']),'is_active'=>true]); }
        catch (UniqueConstraintViolationException $e) { $this->duplicateEmail(); }
        return response()->json(['data'=>$this->safe($user)],201);
    }
    public function update(Request $request, User $user): JsonResponse {
        if (!$this->admin($request) || $user->role==='admin') return $this->forbidden();
        $this->normalizeEmail($request);
        $data=$request->validate(['name'=>'required|string|max:255','email'=>$this->emailRules($user)]);
        try { $user->update(['name'=>trim($data['name']),'email'=>$data['email']]); }
        catch (UniqueConstraintViolationException $e) { $this->duplicateEmail(); }
        return response()->json(['data'=>$this->safe($user->refresh())]);
    }
    public function status(Request $request, User $user): JsonResponse {
        if (!$this->admin($request) || $user->role==='admin' || $user->id===$request->user()->id) return $this->forbidden();
        $data=$request->validate(['is_active'=>'required|boolean']);
        DB::transaction(function () use ($user,$data) {
            $locked=User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            if ($locked->role==='admin') abort(403);
            $locked->update(['is_active'=>$data['is_active']]);
            if (!$data['is_active']) $locked->tokens()->delete();
        });
        return response()->json(['data'=>$this->safe($user->refresh())]);
    }
}
