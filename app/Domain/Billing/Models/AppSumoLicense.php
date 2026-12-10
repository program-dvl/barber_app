<?php

namespace App\Domain\Billing\Models;

use App\Domain\PlatformAccess\Models\Business;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;
use LogicException;

class AppSumoLicense extends Model
{
    protected $table = 'appsumo_licenses';

    protected $fillable = ['code_digest', 'batch_reference', 'monthly_email_limit'];

    protected $hidden = ['code_digest'];

    protected static function booted(): void
    {
        static::creating(fn (self $license) => $license->public_id ??= (string) Str::ulid());

        static::updating(function (self $license): void {
            if ($license->isDirty(['public_id', 'code_digest', 'batch_reference', 'monthly_email_limit'])
                || ($license->getRawOriginal('claimed_at') && $license->isDirty(['business_id', 'claimed_at', 'claimed_by_user_id']))
                || ($license->getRawOriginal('revoked_at') && $license->isDirty('revoked_at'))) {
                throw new LogicException('AppSumo license history is retained.');
            }
        });

        static::deleting(fn () => throw new LogicException('AppSumo license history is retained.'));
    }

    protected function casts(): array
    {
        return [
            'monthly_email_limit' => 'integer',
            'claimed_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function isActive(): bool
    {
        return $this->business_id !== null && $this->claimed_at !== null && $this->revoked_at === null;
    }
}
