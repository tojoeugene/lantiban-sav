<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Boîte de conversations (story 3.1, Q44 §1) : le fil et le dernier message de
 * la liste classent les messages par date Telegram, sinon par date
 * d'enregistrement, puis par identifiant. L'index suit cette expression pour que
 * les deux lectures n'aient pas à trier toute la conversation.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE INDEX messages_conversation_timeline_index ON messages (conversation_id, (COALESCE(telegram_date, created_at)), id)');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS messages_conversation_timeline_index');
    }
};
