<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Pièces jointes reçues (story 2.4, Q40) : la référence du fichier Telegram,
 * au statut `pending`. Rien n'est téléchargé à la réception ; `storage_path`
 * reste vide jusqu'au Lot 3.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('message_id')->constrained('messages')->restrictOnDelete();
            $table->text('telegram_file_id')->nullable();
            $table->string('storage_path')->nullable();
            $table->text('original_name')->nullable();
            $table->string('mime_type')->nullable();
            $table->bigInteger('size')->nullable();
            $table->string('status')->default('pending');
            $table->timestampsTz();

            $table->index('message_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attachments');
    }
};
