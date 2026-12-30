<?php

declare(strict_types=1);

namespace App\Models;

use Jtech\Database\Model;

class ApiToken extends Model
{
    protected ?string $connection = 'main';
    protected string $table = 'api_tokens';
    protected string $primaryKey = 'id';

    protected bool $timestamps = true;
    protected bool $softDeletes = false;
    protected bool $usesUlids = true;
    protected bool $incrementing = false;
    protected string $keyType = 'string';

    protected array $fillable = [
        'user_id',
        'token',
        'expires_at',
        'last_used_at',
    ];

    protected array $hidden = [
        'token',
    ];

    protected array $casts = [
    ];

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }
}
