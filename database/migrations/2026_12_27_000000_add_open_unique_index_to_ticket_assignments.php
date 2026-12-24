<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * La base garantit une seule ligne d'affectation ouverte par ticket (Q71 §8),
 * comme pour les conversations.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE UNIQUE INDEX ticket_assignments_open_unique ON ticket_assignments (ticket_id) WHERE unassigned_at IS NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX ticket_assignments_open_unique');
    }
};
