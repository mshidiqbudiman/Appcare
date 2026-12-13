<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
class KnowledgeArticle extends Model { use SoftDeletes; protected $fillable = ['ticket_id','category_id','title','problem','checks','solution','created_by']; public function ticket() { return $this->belongsTo(Ticket::class); } public function category() { return $this->belongsTo(Category::class); } public function creator() { return $this->belongsTo(User::class,'created_by'); } }
