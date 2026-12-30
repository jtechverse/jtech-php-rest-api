<?php

declare(strict_types=1);

namespace App\Models;

use Jtech\Database\Model;

class User extends Model
{
    protected ?string $connection = 'main';
    protected string $table = 'users';
    protected string $primaryKey = 'id';

    protected bool $timestamps = true;
    protected bool $softDeletes = false;
    protected bool $incrementing = false;
    protected bool $usesUlids = true;
    protected string $keyType = 'string';

    protected array $fillable = [
        'name',
        'username',
        'email',
        'password',
        'role',
        'is_active',
    ];

    protected array $hidden = [
        'password',
    ];

    protected array $casts = [
        'is_active' => 'bool',
    ];

    public function isActive(): bool
    {
        return (bool) $this->is_active;
    }

    public function apiToken()
    {
        return $this->belongsTo(ApiToken::class, 'id', 'user_id');
    }
}
