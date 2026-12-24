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
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/*
 * Deux réaffectations simultanées (E05-REQ-05). `RefreshDatabase` cache à une
 * seconde connexion les données de la première : `withCommittedFixtures` les
 * valide par la seconde, puis les efface.
 */

it('waits for the other writer, then records the value it replaces (E05-REQ-05)', function () {
    $tables = ['notifications', 'conversation_assignments', 'conversations', 'telegram_chats', 'telegram_bots', 'team_members', 'users', 'teams'];

    withCommittedFixtures($tables, function (Connection $other, Closure $commit): void {
        [$support, $logistique, $hery, $fanja, $lova, $lina, $id] = $commit(function (): array {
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

            return [$support, $logistique, $hery, $fanja, $lova, $lina, $id];
        });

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
    });
});
