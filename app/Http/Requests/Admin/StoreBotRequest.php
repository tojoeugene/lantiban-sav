<?php

namespace App\Http\Requests\Admin;

use App\Domain\Teams\Models\Team;

class StoreBotRequest extends BotRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [...$this->nameRules(), ...$this->tokenRules(), ...$this->teamRules()];
    }

    public function team(): Team
    {
        return Team::query()->findOrFail($this->integer('default_team_id'));
    }
}
