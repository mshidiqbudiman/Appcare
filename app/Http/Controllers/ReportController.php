<?php
namespace App\Http\Controllers;

use App\Models\Ticket;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReportController extends Controller {
    public function index(Request $request) {
        if (!$request->user()->hasRole('admin') && !$request->user()->hasRole('support')) return response()->json(['message'=>'Forbidden.'],403);
        $d=$request->validate(['from'=>'nullable|date_format:Y-m-d','to'=>'nullable|date_format:Y-m-d|after_or_equal:from']);
        $filter=function ($q) use ($d) { if (!empty($d['from'])) $q->whereDate('tickets.created_at','>=',$d['from']); if (!empty($d['to'])) $q->whereDate('tickets.created_at','<=',$d['to']); return $q; };
        $base=$filter(Ticket::query());
        $total=(clone $base)->count();
        $statuses=(clone $base)->select('status',DB::raw('COUNT(*) AS total'))->groupBy('status')->pluck('total','status');
        $priorities=(clone $base)->select('priority',DB::raw('COUNT(*) AS total'))->groupBy('priority')->pluck('total','priority');
        $critical=(clone $base)->where('priority','critical')->whereIn('status',['open','in_progress'])->count();
        $categories=$filter(DB::table('tickets')->join('categories','categories.id','=','tickets.category_id'))->select('categories.name',DB::raw('COUNT(*) AS total'))->groupBy('categories.id','categories.name')->orderByDesc('total')->get();
        $trend=(clone $base)->selectRaw('DATE(tickets.created_at) AS day, COUNT(*) AS total')->groupByRaw('DATE(tickets.created_at)')->orderBy('day')->get();
        $workload=DB::table('users')->leftJoin('tickets',function($join) use ($d) { $join->on('tickets.assigned_to','=','users.id'); if (!empty($d['from'])) $join->whereDate('tickets.created_at','>=',$d['from']); if (!empty($d['to'])) $join->whereDate('tickets.created_at','<=',$d['to']); })->where(fn($q)=>$q->where('users.role','support')->orWhereExists(fn($r)=>$r->selectRaw('1')->from('role_user')->join('roles','roles.id','=','role_user.role_id')->whereColumn('role_user.user_id','users.id')->where('roles.name','support')))->select('users.id','users.name',DB::raw('COUNT(tickets.id) AS total'),DB::raw("COUNT(tickets.id) FILTER (WHERE tickets.status IN ('open','in_progress')) AS active"))->groupBy('users.id','users.name')->orderBy('users.name')->get();
        $average=$filter(DB::table('tickets'))->whereIn('tickets.status',['resolved','closed'])->whereNotNull('tickets.resolved_at')->selectRaw('AVG(EXTRACT(EPOCH FROM (tickets.resolved_at - tickets.created_at)) / 3600) AS hours')->value('hours');
        $recent=(clone $base)->with(['category:id,name','reporter:id,name','assignee:id,name'])->latest()->limit(8)->get();
        $criticalTickets=(clone $base)->with('category:id,name')->where('priority','critical')->whereIn('status',['open','in_progress'])->latest()->limit(8)->get();
        return response()->json(['data'=>['summary'=>['total'=>$total,'open'=>$statuses['open']??0,'in_progress'=>$statuses['in_progress']??0,'resolved'=>$statuses['resolved']??0,'closed'=>$statuses['closed']??0,'cancelled'=>$statuses['cancelled']??0,'critical_unresolved'=>$critical,'average_resolution_hours'=>$average===null?null:round((float)$average,1)],'by_status'=>$statuses,'by_priority'=>$priorities,'categories'=>$categories,'workload'=>$workload,'trend'=>$trend,'recent'=>$recent,'critical_tickets'=>$criticalTickets]]);
    }
}
