<?php

use App\Domain\Identity\Enums\RoleName;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Les cinq rôles de docs/04 sont des données de référence : ils existent
     * dès la migration, sans seeder (aucun compte par défaut, INV-4).
     */
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
        });

        DB::table('roles')->insert(array_map(
            fn (RoleName $role): array => ['name' => $role->value],
            RoleName::cases(),
        ));
    }

    public function down(): void
    {
        Schema::dropIfExists('roles');
    }
};
