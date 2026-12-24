<?php

namespace App\Domain\Tickets\Enums;

/**
 * Vue de la liste des tickets (F10, Q53, Q59). Une vue ne filtre jamais les
 * statuts. Exportée en TypeScript (AD-11).
 */
enum TicketListView: string
{
    case Mine = 'mes-tickets';
    case Requested = 'mes-demandes';
    case Team = 'mon-equipe';
    case Unassigned = 'non-affectes';
    case All = 'tous';

    public function label(): string
    {
        return match ($this) {
            self::Mine => 'Mes tickets',
            self::Requested => 'Mes demandes',
            self::Team => 'Mon équipe',
            self::Unassigned => 'Non affectés',
            self::All => 'Tous',
        };
    }
}
