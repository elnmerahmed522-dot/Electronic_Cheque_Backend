<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ElectronicCheque extends Model
{
    use HasFactory;

    protected $fillable = [
        'issuer_id',
        'receiver_id',
        'payee_name',
        'payee_account',
        'amount',
        'currency',
        'status',
        'issue_date',
        'maturity_date',
        'expiry_date',
        'activated_at',
        'digital_signature',
        'qr_code',
        'qr_code_image',
        'memo',
        'payee_email',
        'guest_pin_hash',
        'guest_token',
        'guest_token_expires_at',
        'pin_attempts',
    ];

    protected $casts = [
        'issue_date' => 'date',
        'maturity_date' => 'date',
        'expiry_date' => 'date',
        'activated_at' => 'datetime',
        'guest_token_expires_at' => 'datetime',
    ];

    public function issuer()
    {
        return $this->belongsTo(User::class, 'issuer_id');
    }

    public function receiver()
    {
        return $this->belongsTo(User::class, 'receiver_id');
    }

    public function approval()
    {
        return $this->hasOne(ChequeApproval::class, 'cheque_id');
    }

    public function transactions()
    {
        return $this->hasMany(Transaction::class, 'cheque_id');
    }
}
