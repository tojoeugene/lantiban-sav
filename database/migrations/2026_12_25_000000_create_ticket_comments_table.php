<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Commentaires internes d'un ticket (F09, R32, Q24, Q58). Une table à part :
 * un commentaire n'est jamais un message, n'a ni direction, ni statut
 * d'envoi, ni identifiant Telegram, et ne peut pas atteindre la file Telegram
 * (INV-2). Ni modification ni suppression en V1 : pas de colonne de
 * suppression. La longueur est aussi gardée en base (1 à 4 096 caractères).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ticket_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained('tickets')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->text('body');
            $table->timestampsTz();

            $table->index(['ticket_id', 'id']);
        });

        DB::statement('ALTER TABLE ticket_comments ADD CONSTRAINT ticket_comments_body_length CHECK (char_length(body) BETWEEN 1 AND 4096)');
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_comments');
    }
};
