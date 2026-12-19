<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Tickets et leurs affectations (F09, R28, Q51, Q55). Le numéro vient d'une
 * séquence PostgreSQL qui n'appartient à aucune colonne : ni une transaction
 * annulée ni `TRUNCATE … RESTART IDENTITY` ne la remettent à zéro, et un numéro
 * pris n'est jamais réutilisé. `team_id` et `assigned_user_id` ne sont écrits
 * que par le service d'affectation (INV-7).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE SEQUENCE IF NOT EXISTS ticket_number_seq AS bigint START WITH 1 NO CYCLE');

        Schema::create('tickets', function (Blueprint $table) {
            $table->id();
            $table->string('ticket_number', 32)->unique();
            $table->foreignId('customer_id')->nullable()->constrained('customers')->restrictOnDelete();
            $table->foreignId('conversation_id')->nullable()->constrained('conversations')->restrictOnDelete();
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->string('status', 16);
            $table->string('priority', 16);
            $table->foreignId('team_id')->nullable()->constrained('teams')->restrictOnDelete();
            $table->foreignId('assigned_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->date('due_at')->nullable();
            $table->timestampTz('resolved_at')->nullable();
            $table->timestampTz('closed_at')->nullable();
            $table->timestampsTz();

            $table->index(['created_at', 'id']);
            $table->index(['team_id', 'status']);
            $table->index(['assigned_user_id', 'status']);
            $table->index('created_by');
            $table->index('due_at');
            $table->index('customer_id');
            $table->index('conversation_id');
        });

        Schema::create('ticket_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained('tickets')->restrictOnDelete();
            $table->foreignId('team_id')->nullable()->constrained('teams')->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('assigned_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('assigned_at');
            $table->timestampTz('unassigned_at')->nullable();

            $table->index(['ticket_id', 'assigned_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_assignments');
        Schema::dropIfExists('tickets');

        DB::statement('DROP SEQUENCE IF EXISTS ticket_number_seq');
    }
};
