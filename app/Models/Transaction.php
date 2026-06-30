<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Transaction extends Model
{
    use HasFactory;

    protected $fillable = [
        'cheque_id',
        'amount',
        'transaction_type',
        'status',
        'transaction_date',
    ];

    protected $casts = [
        'transaction_date' => 'datetime',
    ];

    public function cheque()
    {
        return $this->belongsTo(ElectronicCheque::class, 'cheque_id');
    }

    // Accessor to get the relevant user for the transaction
    public function getUserAttribute()
    {
        // For now, let's return the issuer as the primary user associated with the transaction's cheque
        // Or we could be more specific based on transaction type
        if ($this->transaction_type === 'deposit') {
            return $this->cheque->receiver;
        }
        return $this->cheque->issuer;
    }
}
