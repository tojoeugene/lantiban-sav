<?php

namespace App\Domain\Identity\Enums;

/**
 * Seul endroit où vivent les noms de rôle (docs/04, AD-3). La table
 * rôle → permissions de la story 1.2 s'appuie sur cette enum.
 */
enum RoleName: string
{
    case Admin = 'admin';
    case Supervisor = 'supervisor';
    case Agent = 'agent';
    case Intervenant = 'intervenant';
    case Observer = 'observer';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Administrateur',
            self::Supervisor => 'Superviseur',
            self::Agent => 'Agent relation client',
            self::Intervenant => 'Intervenant',
            self::Observer => 'Observateur',
        };
    }
}
