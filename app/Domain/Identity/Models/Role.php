<?php

namespace App\Domain\Identity\Models;

use App\Domain\Identity\Enums\RoleName;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property RoleName $name
 */
class Role extends Model
{
    public $timestamps = false;

    protected $fillable = ['name'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'name' => RoleName::class,
        ];
    }

    /**
     * @return HasMany<User, $this>
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public static function idFor(RoleName $name): int
    {
        return static::query()->where('name', $name->value)->valueOrFail('id');
    }
}
