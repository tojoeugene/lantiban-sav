<?php

namespace App\Domain\Tickets;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;

/**
 * Numéro de ticket (R28, Q55 §4) : `<préfixe>-<nombre sur 6 chiffres>`, le
 * nombre venant de la séquence PostgreSQL `ticket_number_seq`. Une seule
 * séquence sert tous les préfixes ; un numéro pris par une transaction annulée
 * n'est jamais réutilisé. Au-delà de 999 999 le nombre garde tous ses chiffres.
 */
class TicketNumbers
{
    public function next(?ConnectionInterface $db = null): string
    {
        $row = ($db ?? DB::connection())->selectOne("select nextval('ticket_number_seq') as n");

        return sprintf('%s-%06d', config('sav.ticket_number_prefix'), (int) $row->n);
    }
}
