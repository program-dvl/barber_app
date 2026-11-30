<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DemoVerification extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $hidden = ['payload', 'code_hash'];

    protected function casts(): array
    {
        return ['payload' => 'encrypted:array', 'expires_at' => 'datetime', 'sent_at' => 'datetime', 'verified_at' => 'datetime'];
    }
}
