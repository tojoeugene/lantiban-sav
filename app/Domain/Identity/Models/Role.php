<?php

namespace App\Domain\Identity\Models;

use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Enums\RoleName;
use App\Domain\Identity\RolePermissions;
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

    /**
     * @return list<Permission>
     */
    public function permissions(): array
    {
        return RolePermissions::for($this->name);
    }

    public function hasPermission(Permission $permission): bool
    {
        return RolePermissions::allows($this->name, $permission);
    }

    public static function idFor(RoleName $name): int
    {
        return static::query()->where('name', $name->value)->valueOrFail('id');
    }
}
