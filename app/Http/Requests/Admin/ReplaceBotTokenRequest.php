<?php

namespace App\Http\Requests\Admin;

class ReplaceBotTokenRequest extends BotRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return $this->tokenRules();
    }
}
