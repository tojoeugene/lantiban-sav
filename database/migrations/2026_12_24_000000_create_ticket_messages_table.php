<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Messages liés à un ticket (F09, R31, Q51, Q56). Un message peut l'être à
 * plusieurs tickets, un ticket à plusieurs messages, mais jamais deux fois au
 * même : l'unicité est la garde finale contre deux ajouts simultanés. Un lien
 * ne se retire pas en V1 (Q51 §8) : pas de date, pas de suppression.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ticket_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained('tickets')->restrictOnDelete();
            $table->foreignId('message_id')->constrained('messages')->restrictOnDelete();

            $table->unique(['ticket_id', 'message_id']);
            $table->index('message_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_messages');
    }
};
