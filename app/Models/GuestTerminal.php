<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class GuestTerminal extends Model
{
    use HasFactory, SoftDeletes;

    public const PAIRING_CODE_TTL_HOURS = 24;

    protected $table = 'guest_terminals';

    protected $fillable = [
        'name',
        'is_active',
    ];

    protected $casts = [
        'pairing_code_expires_at' => 'datetime',
        'pairing_code_used_at' => 'datetime',
        'last_seen_at' => 'datetime',
        'is_active' => 'boolean',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($model) {
            if ($model->pairing_code === null) {
                $model->assignPairingCode();
            }
        });
    }

    public function assignPairingCode(): void
    {
        do {
            $code = str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT);
        } while (
            static::query()
                ->where('pairing_code', $code)
                ->whereNull('pairing_code_used_at')
                ->exists()
        );

        $this->pairing_code = $code;
        $this->pairing_code_expires_at = now()->addHours(self::PAIRING_CODE_TTL_HOURS);
        $this->pairing_code_used_at = null;
    }

    public function issueToken(): string
    {
        $token = bin2hex(random_bytes(32));

        $this->token_hash = hash('sha256', $token);

        return $token;
    }

    public function pairingCodeIsValid(): bool
    {
        return $this->pairing_code !== null
            && $this->pairing_code_used_at === null
            && $this->pairing_code_expires_at !== null
            && $this->pairing_code_expires_at->isFuture();
    }
}
