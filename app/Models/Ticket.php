<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
class Ticket extends Model {
    public function scopeVisibleTo(Builder $query, User $user): Builder { return !$user->hasRole('support') && !$user->hasRole('admin') ? $query->where('reporter_id',$user->id) : $query; }
    public function canBeViewedBy(User $user): bool { return $user->hasRole('support') || $user->hasRole('admin') || $this->reporter_id===$user->id; }
    protected $fillable = ['ticket_number','reporter_id','assigned_to','category_id','title','description','priority','status','resolved_at','closed_at'];
    protected function casts(): array { return ['resolved_at'=>'datetime','closed_at'=>'datetime']; }
    public function reporter() { return $this->belongsTo(User::class,'reporter_id'); }
    public function assignee() { return $this->belongsTo(User::class,'assigned_to'); }
    public function category() { return $this->belongsTo(Category::class); }
    public function logs() { return $this->hasMany(TicketLog::class); }
    public function resolution() { return $this->hasOne(Resolution::class); }
}
