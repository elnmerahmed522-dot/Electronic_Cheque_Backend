<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class RsaKey extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'public_key',
        'fingerprint',
        'status',
        'key_type',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
