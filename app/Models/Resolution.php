<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Resolution extends Model { protected $fillable = ['ticket_id','root_cause','solution','verification_notes','resolved_by']; public function ticket() { return $this->belongsTo(Ticket::class); } public function resolver() { return $this->belongsTo(User::class,'resolved_by'); } }
