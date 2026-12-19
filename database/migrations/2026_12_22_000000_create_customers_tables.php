<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Fiches clients et identités Telegram liées (F12, Q50, Q54). Une identité
 * peut être liée à plusieurs fiches ; la paire est unique, ce qui départage
 * deux liaisons simultanées. Aucune fiche n'est supprimée en V1.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 255);
            $table->string('email', 255)->nullable();
            $table->string('phone', 50)->nullable();
            $table->text('notes')->nullable();
            $table->timestampsTz();
        });

        Schema::create('customer_identities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained('customers')->restrictOnDelete();
            $table->foreignId('telegram_participant_id')->constrained('telegram_participants')->restrictOnDelete();
            $table->timestampsTz();

            $table->unique(['customer_id', 'telegram_participant_id']);
            $table->index('telegram_participant_id');
        });

        // Sert les conversations liées d'une fiche (Q54 §9).
        Schema::table('messages', function (Blueprint $table) {
            $table->index(['sender_participant_id', 'conversation_id'], 'messages_sender_conversation_index');
        });
    }

    public function down(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->dropIndex('messages_sender_conversation_index');
        });

        Schema::dropIfExists('customer_identities');
        Schema::dropIfExists('customers');
    }
};
