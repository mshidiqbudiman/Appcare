<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;


    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'is_active',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }
    public function reportedTickets() { return $this->hasMany(Ticket::class, 'reporter_id'); }
    public function assignedTickets() { return $this->hasMany(Ticket::class, 'assigned_to'); }
    public function ticketLogs() { return $this->hasMany(TicketLog::class); }
    public function resolutions() { return $this->hasMany(Resolution::class, 'resolved_by'); }
    public function knowledgeArticles() { return $this->hasMany(KnowledgeArticle::class, 'created_by'); }
    public function roles() { return $this->belongsToMany(Role::class); }
    public function hasRole(string $role): bool { return $this->role === $role || $this->roles()->where('name', $role)->exists(); }
    public function roleNames(): array { return $this->roles()->pluck('name')->push($this->role)->unique()->values()->all(); }
}
