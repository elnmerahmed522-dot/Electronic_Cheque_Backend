<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes;

    /**
     * The attributes that are mass assignable.
     *
     * NOTE: 'role' and 'is_active' are intentionally EXCLUDED to prevent
     * privilege escalation via mass assignment. Set these explicitly
     * in admin-only controllers.
     *
     * @var list<string>
     */
    protected $fillable = [
        'full_name',
        'email',
        'phone',
        'password',
        'last_login_at',
        'avatar',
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
            'password'          => 'hashed',
            'is_active'         => 'boolean',
            'last_login_at'     => 'datetime',
        ];
    }

    // Relationships
    public function bankAccounts()
    {
        return $this->hasMany(BankAccount::class);
    }

    public function issuedCheques()
    {
        return $this->hasMany(ElectronicCheque::class, 'issuer_id');
    }

    public function receivedCheques()
    {
        return $this->hasMany(ElectronicCheque::class, 'receiver_id');
    }

    public function otpVerifications()
    {
        return $this->hasMany(OtpVerification::class);
    }

    public function auditLogs()
    {
        return $this->hasMany(AuditLog::class);
    }

    // Role Helpers
    public function isCustomer()
    {
        return $this->role === 'customer';
    }

    public function isBankAdmin()
    {
        return $this->role === 'bank_admin';
    }

    public function isReceiver()
    {
        return $this->role === 'receiver';
    }
}
