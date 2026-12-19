<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Récupération des fichiers reçus (story 3.4, Q47) : `error_message` garde la
 * description sûre d'un échec (méthode, code, motif), jamais affichée. Sans
 * adresse, token, identifiant ni chemin de fichier Telegram (INV-4).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attachments', function (Blueprint $table) {
            $table->text('error_message')->nullable()->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('attachments', function (Blueprint $table) {
            $table->dropColumn('error_message');
        });
    }
};
