<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Notifications internes (F15, Q62, Q72). `data` ne porte que des identifiants
 * et des valeurs d'enum (INV-4). La base garantit une seule notification par
 * événement et par destinataire ; aucune n'est supprimée en V1.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->uuid('event_id');
            $table->string('type', 50);
            $table->jsonb('data');
            $table->timestampTz('read_at')->nullable();
            $table->timestampsTz();

            $table->unique(['user_id', 'event_id']);
            $table->index(['user_id', 'id']);
        });

        DB::statement('CREATE INDEX notifications_unread_index ON notifications (user_id) WHERE read_at IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
    }
};
