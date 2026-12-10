<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class KnowledgeArticle extends Model { protected $fillable = ['ticket_id','title','problem','solution','created_by']; public function ticket() { return $this->belongsTo(Ticket::class); } public function creator() { return $this->belongsTo(User::class,'created_by'); } }
