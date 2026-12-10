<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class TicketLog extends Model { protected $fillable = ['ticket_id','user_id','action','notes','previous_status','new_status']; public function ticket() { return $this->belongsTo(Ticket::class); } public function user() { return $this->belongsTo(User::class); } }
