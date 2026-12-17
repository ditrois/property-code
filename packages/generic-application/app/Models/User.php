<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Traits\HasActivityLogs;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasActivityLogs, HasFactory, Notifiable, SoftDeletes;

    public function canAccessPanel(Panel $panel): bool
    {
        return true;
    }

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'github_username',
        'password',
        'whatsapp_number',
        'role',
        'sorting_logic',
        'sorting_randomized_at',
        'posting_sosmed_as_id',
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
            'sorting_randomized_at' => 'datetime',
        ];
    }

    public function socialMediaPosts()
    {
        return $this->hasMany(SocialMediaPost::class, 'created_by');
    }

    public function properties()
    {
        return $this->hasMany(Property::class, 'property_lister_id');
    }

    public function buyerPropertyMatches()
    {
        return $this->hasMany(BuyerPropertyMatch::class, 'assigned_user_id');
    }

    public function postingSosmedAs()
    {
        return $this->belongsTo(User::class, 'posting_sosmed_as_id');
    }
}
