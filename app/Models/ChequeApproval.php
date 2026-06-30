<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ChequeApproval extends Model
{
    use HasFactory;

    protected $fillable = [
        'cheque_id',
        'admin_id',
        'approval_status',
        'notes',
        'approval_date',
    ];

    protected $casts = [
        'approval_date' => 'datetime',
    ];

    public function cheque()
    {
        return $this->belongsTo(ElectronicCheque::class, 'cheque_id');
    }

    public function admin()
    {
        return $this->belongsTo(User::class, 'admin_id');
    }
}
