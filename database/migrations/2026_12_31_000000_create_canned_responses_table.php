<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Réponses prédéfinies, partagées par toute l'entreprise (F16, Q14, Q67) : le
 * titre n'est pas unique (Q77). Aucun lien vers un message : le texte choisi est
 * recopié dans le brouillon, la suppression ne touche donc rien d'envoyé.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('canned_responses', function (Blueprint $table) {
            $table->id();
            $table->string('title', 100);
            // La limite de 4 096 caractères est vérifiée à l'enregistrement.
            $table->text('content');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('canned_responses');
    }
};
