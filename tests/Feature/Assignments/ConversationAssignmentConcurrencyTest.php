<?php

use App\Domain\Activity\Models\ActivityLog;
use App\Domain\Assignments\AssignmentService;
use App\Domain\Assignments\Models\ConversationAssignment;
use App\Domain\Conversations\Models\Conversation;
use App\Domain\Identity\Enums\RoleName;
use App\Domain\Identity\Models\User;
use App\Domain\Teams\Models\Team;
use App\Domain\Telegram\Models\TelegramBot;
use Database\Factories\ConversationFactory;
use Database\Factories\TelegramChatFactory;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/*
 * Deux réaffectations simultanées (E05-REQ-05). `RefreshDatabase` cache à une
 * seconde connexion les données de la première : elles sont donc validées par
 * la seconde, puis effacées à la main.
 */

it('waits for the other writer, then records the value it replaces (E05-REQ-05)', function () {
    $default = DB::getDefaultConnection();
    config(['database.connections.pgsql_concurrent' => config('database.connections.pgsql')]);
    $other = DB::connection('pgsql_concurrent');
    // Enfants d'abord ; les rôles viennent des migrations et restent.
    $tables = ['conversation_assignments', 'conversations', 'telegram_chats', 'telegram_bots', 'team_members', 'users', 'teams'];

    try {
        DB::setDefaultConnection('pgsql_concurrent');

        $support = Team::query()->create(['name' => 'Support']);
        $hery = User::factory()->withRole(RoleName::Agent)->create(['name' => 'Hery R.']);
        $fanja = User::factory()->withRole(RoleName::Agent)->create(['name' => 'Fanja']);
        $lova = User::factory()->withRole(RoleName::Agent)->create(['name' => 'Lova']);
        $lina = User::factory()->withRole(RoleName::Supervisor)->create(['name' => 'Lina']);
        $logistique = Team::query()->create(['name' => 'Logistique']);
        $support->members()->attach([$hery->id, $fanja->id, $lina->id]);
        $logistique->members()->attach([$lova->id, $lina->id]);
        $bot = TelegramBot::factory()->create(['default_team_id' => $support->id]);
        $chat = TelegramChatFactory::new()->private()->create(['telegram_bot_id' => $bot->id]);
        $id = ConversationFactory::new()->forChat($chat)->inTeam($support)->assignedTo($hery)->create()->id;
        ConversationAssignment::query()->create([
            'conversation_id' => $id,
            'team_id' => $support->id,
            'user_id' => $hery->id,
            'assigned_by' => $lina->id,
            'assigned_at' => now()->subHour(),
        ]);

        DB::setDefaultConnection($default);

        $by = User::query()->findOrFail($lina->id);
        $target = Team::query()->findOrFail($logistique->id);
        $stale = Conversation::query()->findOrFail($id);
        $service = app(AssignmentService::class);

        $other->beginTransaction();
        $other->table('conversations')->where('id', $id)->lockForUpdate()->first();

        DB::statement("SET LOCAL lock_timeout = '200ms'");

        try {
            $service->assignConversation($by, $stale, $target, $lova->id);
            $this->fail('The service did not wait for the row lock.');
        } catch (QueryException $exception) {
            expect($exception->getCode())->toBe('55P03');
        }

        $other->table('conversations')->where('id', $id)->update(['assigned_user_id' => $fanja->id]);
        $other->table('conversation_assignments')->where('conversation_id', $id)->update(['unassigned_at' => now()]);
        $other->table('conversation_assignments')->insert([
            'conversation_id' => $id,
            'team_id' => $support->id,
            'user_id' => $fanja->id,
            'assigned_by' => $lina->id,
            'assigned_at' => now(),
        ]);
        $other->commit();

        expect($service->assignConversation($by, $stale, $target, $lova->id))->toBeTrue();

        expect(ActivityLog::query()->where('subject_id', $id)->sole()->details['from'])
            ->toEqual(['team_id' => $support->id, 'user_id' => $fanja->id])
            ->and(ConversationAssignment::query()->where('conversation_id', $id)->whereNull('unassigned_at')->sole()->user_id)
            ->toBe($lova->id)
            ->and(ConversationAssignment::query()->where('conversation_id', $id)->count())->toBe(3);
    } finally {
        DB::setDefaultConnection($default);

        try {
            // Les deux transactions rendent leurs verrous avant l'effacement.
            if ($other->transactionLevel() > 0) {
                $other->rollBack(0);
            }
            DB::rollBack(0);

            foreach ($tables as $table) {
                $other->table($table)->delete();
            }

            $left = array_sum(array_map(fn (string $table): int => $other->table($table)->count(), $tables));
        } finally {
            DB::purge('pgsql_concurrent');

            // `RefreshDatabase` attend une transaction ouverte en fin de test.
            DB::beginTransaction();
        }
    }

    expect($left)->toBe(0);
});
