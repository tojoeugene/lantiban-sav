<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Envoi des réponses (story 3.2, Q45) : `send_failure` retient le motif d'un
 * échec, qui choisit le texte français. L'index partiel sert la file d'envoi
 * par chat : la plus ancienne réponse en attente d'un chat.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->string('send_failure', 32)->nullable()->after('error_message');
        });

        DB::statement("CREATE INDEX messages_outbound_pending_index ON messages (telegram_chat_id, id) WHERE direction = 'outgoing' AND send_status = 'pending'");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS messages_outbound_pending_index');

        Schema::table('messages', function (Blueprint $table) {
            $table->dropColumn('send_failure');
        });
    }
};
