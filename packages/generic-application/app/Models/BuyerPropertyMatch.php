<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BuyerPropertyMatch extends Model
{
    use HasFactory;

    protected $fillable = [
        'property_id',
        'people_id',
        'assigned_user_id',
        'score',
        'reason',
        'suggested_follow_up',
        'github_issue_url',
    ];

    protected $casts = [
        'score' => 'integer',
    ];

    public function property()
    {
        return $this->belongsTo(Property::class);
    }

    public function buyer()
    {
        return $this->belongsTo(People::class, 'people_id');
    }

    public function assignedUser()
    {
        return $this->belongsTo(User::class, 'assigned_user_id');
    }
}
