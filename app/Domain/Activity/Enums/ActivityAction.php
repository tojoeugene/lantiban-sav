<?php

namespace App\Domain\Activity\Enums;

/**
 * Actions inscrites à l'historique (F18, docs/04) : `<sujet>.<verbe_au_passé>`.
 */
enum ActivityAction: string
{
    case MessageSent = 'message.sent';
    case MessageRetried = 'message.retried';
}
