<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Ticket extends Model {
    protected $fillable = ['ticket_number','reporter_id','assigned_to','category_id','title','description','priority','status','resolved_at','closed_at'];
    protected function casts(): array { return ['resolved_at'=>'datetime','closed_at'=>'datetime']; }
    public function reporter() { return $this->belongsTo(User::class,'reporter_id'); }
    public function assignee() { return $this->belongsTo(User::class,'assigned_to'); }
    public function category() { return $this->belongsTo(Category::class); }
    public function logs() { return $this->hasMany(TicketLog::class); }
    public function resolution() { return $this->hasOne(Resolution::class); }
}
