<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('telegram_bots', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            // Identifiant numérique Telegram : jamais une clé primaire (AD-10).
            $table->bigInteger('telegram_bot_id')->unique();
            $table->string('username')->nullable();
            // Chiffrés par le cast `encrypted` (INV-4) ; jamais lus par l'interface.
            $table->text('token_encrypted');
            $table->text('webhook_secret')->nullable();
            $table->foreignId('default_team_id')->constrained('teams')->restrictOnDelete();
            $table->string('status')->default('webhook_not_configured');
            $table->timestampTz('token_registered_at')->nullable();
            $table->timestampTz('status_checked_at')->nullable();
            $table->timestampTz('webhook_last_error_at')->nullable();
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('telegram_bots');
    }
};
