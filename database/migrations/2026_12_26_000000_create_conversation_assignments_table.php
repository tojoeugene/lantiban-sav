<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Historique des affectations de conversation (F11, R11, Q09), miroir de
 * `ticket_assignments`, écrit par le service d'affectation seulement (INV-7).
 * La base garantit une seule ligne ouverte par conversation (Q70 §6).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conversation_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained('conversations')->restrictOnDelete();
            $table->foreignId('team_id')->nullable()->constrained('teams')->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('assigned_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('assigned_at');
            $table->timestampTz('unassigned_at')->nullable();

            $table->index(['conversation_id', 'assigned_at']);
        });

        DB::statement('CREATE UNIQUE INDEX conversation_assignments_open_unique ON conversation_assignments (conversation_id) WHERE unassigned_at IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('conversation_assignments');
    }
};
