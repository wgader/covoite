<?php

declare(strict_types=1);

namespace App\Enum;

enum CancelledBy: string
{
    case Driver = 'driver';
    case Passenger = 'passenger';

    case Admin = 'admin';

    /** Libelle en francais (administration, filtres...) */
    public function label(): string
    {
        return match ($this) {
            self::Driver => 'Conducteur',
            self::Passenger => 'Passager',
            self::Admin => 'Administrateur',
        };
    }

    /** @return array<string, self> libelle => cas, pour les listes de choix (EasyAdmin ChoiceField) */
    public static function choices(): array
    {
        $choices = [];
        foreach (self::cases() as $case) {
            $choices[$case->label()] = $case;
        }

        return $choices;
    }
}
