<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Mentions (R18, Q64, Q74) : compte, position et longueur en unités UTF-16, sur
 * une note ou sur un commentaire. La table est complète dès maintenant
 * (docs/04) pour que les mentions Telegram n'aient rien à y changer. La base
 * impose un seul parent, le compte qui correspond au type, une position valide
 * et une seule mention par position d'un même texte.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('message_mentions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('message_id')->nullable()->constrained('messages')->restrictOnDelete();
            $table->foreignId('ticket_comment_id')->nullable()->constrained('ticket_comments')->restrictOnDelete();
            $table->foreignId('mentioned_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->bigInteger('mentioned_telegram_user_id')->nullable();
            $table->string('mention_type', 20);
            $table->integer('offset');
            $table->integer('length');
            $table->timestampsTz();

            $table->unique(['message_id', 'offset']);
            $table->unique(['ticket_comment_id', 'offset']);
        });

        DB::statement('ALTER TABLE message_mentions ADD CONSTRAINT message_mentions_one_parent CHECK ((message_id IS NULL) <> (ticket_comment_id IS NULL))');
        DB::statement(<<<'SQL'
            ALTER TABLE message_mentions ADD CONSTRAINT message_mentions_account_matches_type CHECK (
                (mention_type = 'internal' AND mentioned_user_id IS NOT NULL AND mentioned_telegram_user_id IS NULL)
                OR (mention_type = 'telegram' AND mentioned_telegram_user_id IS NOT NULL AND mentioned_user_id IS NULL AND message_id IS NOT NULL)
            )
            SQL);
        // `offset` est un mot réservé de PostgreSQL.
        DB::statement('ALTER TABLE message_mentions ADD CONSTRAINT message_mentions_range CHECK ("offset" >= 0 AND "length" > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('message_mentions');
    }
};
