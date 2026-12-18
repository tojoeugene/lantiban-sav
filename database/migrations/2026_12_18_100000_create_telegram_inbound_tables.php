<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Réception Telegram (story 2.2) : updates bruts, chats, participants,
 * conversations et messages. Les identifiants Telegram sont en bigint et ne
 * sont jamais une clé primaire (AD-10) ; les unicités sont dans la base, pas
 * seulement dans le code (docs/04 §4).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('telegram_updates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('telegram_bot_id')->constrained('telegram_bots')->restrictOnDelete();
            $table->bigInteger('update_id');
            $table->string('update_type', 64);
            $table->jsonb('payload');
            $table->string('status')->default('received');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->text('error_message')->nullable();
            $table->timestampTz('received_at');
            $table->timestampTz('processed_at')->nullable();

            $table->unique(['telegram_bot_id', 'update_id']);
            $table->index('status');
        });

        Schema::create('telegram_chats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('telegram_bot_id')->constrained('telegram_bots')->restrictOnDelete();
            $table->bigInteger('telegram_chat_id');
            $table->string('type');
            $table->string('title')->nullable();
            $table->string('username')->nullable();
            $table->boolean('is_forum')->default(false);
            $table->timestampsTz();

            $table->unique(['telegram_bot_id', 'telegram_chat_id']);
        });

        Schema::create('telegram_participants', function (Blueprint $table) {
            $table->id();
            $table->bigInteger('telegram_user_id')->unique();
            $table->string('username')->nullable();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('language_code')->nullable();
            $table->boolean('is_bot')->default(false);
            $table->timestampTz('updated_from_telegram_at')->nullable();
            $table->timestampsTz();
        });

        Schema::create('conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('telegram_chat_id')->constrained('telegram_chats')->restrictOnDelete();
            $table->bigInteger('telegram_message_thread_id')->nullable();
            $table->foreignId('team_id')->nullable()->constrained('teams')->restrictOnDelete();
            $table->foreignId('assigned_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('status')->default('open');
            $table->string('priority')->default('normal');
            $table->unsignedInteger('unread_count')->default(0);
            $table->timestampTz('last_message_at')->nullable();
            $table->timestampsTz();

            // Une conversation sans sujet par chat : les valeurs nulles sont
            // comparées égales (PostgreSQL 15+).
            $table->unique(['telegram_chat_id', 'telegram_message_thread_id'])->nullsNotDistinct();
            $table->index('status');
            $table->index('team_id');
            $table->index('assigned_user_id');
        });

        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained('conversations')->restrictOnDelete();
            // Chat de la conversation : porte l'unicité du message Telegram dans
            // son chat, y compris quand le chat a plusieurs conversations (sujets).
            $table->foreignId('telegram_chat_id')->constrained('telegram_chats')->restrictOnDelete();
            $table->bigInteger('telegram_message_id')->nullable();
            $table->foreignId('sender_participant_id')->nullable()->constrained('telegram_participants')->restrictOnDelete();
            $table->foreignId('sender_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('direction');
            $table->string('message_type', 32);
            $table->text('content')->nullable();
            $table->foreignId('reply_to_message_id')->nullable()->constrained('messages')->nullOnDelete();
            $table->timestampTz('telegram_date')->nullable();
            $table->timestampTz('edited_at')->nullable();
            $table->string('send_status')->nullable();
            $table->timestampTz('send_attempted_at')->nullable();
            $table->text('error_message')->nullable();
            $table->jsonb('raw_payload')->nullable();
            $table->timestampsTz();

            // Les valeurs nulles restent distinctes : notes internes et
            // réponses en attente n'ont pas encore d'identifiant Telegram.
            $table->unique(['telegram_chat_id', 'telegram_message_id']);
            $table->index(['conversation_id', 'telegram_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('messages');
        Schema::dropIfExists('conversations');
        Schema::dropIfExists('telegram_participants');
        Schema::dropIfExists('telegram_chats');
        Schema::dropIfExists('telegram_updates');
    }
};
