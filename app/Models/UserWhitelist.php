<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['email', 'comunidades', 'used_at'])]
class UserWhitelist extends Model
{
    protected $table = 'user_whitelist';

    protected function casts(): array
    {
        return [
            'comunidades' => 'array',
            'used_at' => 'datetime',
        ];
    }
}
