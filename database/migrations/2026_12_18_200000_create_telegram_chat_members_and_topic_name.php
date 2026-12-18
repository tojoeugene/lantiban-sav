<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Groupes (story 2.3) : membres des chats et nom des sujets (Q34, Q36, Q39).
 * L'unicité d'un membre par chat est dans la base, pas seulement dans le code
 * (docs/04 §4).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('telegram_chat_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('telegram_chat_id')->constrained('telegram_chats')->restrictOnDelete();
            $table->foreignId('telegram_participant_id')->constrained('telegram_participants')->restrictOnDelete();
            $table->string('status')->nullable();
            $table->timestampTz('joined_at')->nullable();
            $table->timestampTz('left_at')->nullable();

            $table->unique(['telegram_chat_id', 'telegram_participant_id']);
            $table->index('telegram_participant_id');
        });

        Schema::table('conversations', function (Blueprint $table) {
            // Nom du sujet : 128 caractères au plus côté Telegram.
            $table->string('topic_name')->nullable()->after('telegram_message_thread_id');
        });
    }

    public function down(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            $table->dropColumn('topic_name');
        });
        Schema::dropIfExists('telegram_chat_members');
    }
};
