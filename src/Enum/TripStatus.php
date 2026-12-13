<?php

declare(strict_types=1);

namespace App\Enum;

enum TripStatus: string
{
    case Active = 'active';
    case Full = 'full';
    case Cancelled = 'cancelled';
    case Completed = 'completed';

    /** Libelle en francais (administration, filtres...) */
    public function label(): string
    {
        return match ($this) {
            self::Active => 'Actif',
            self::Full => 'Complet',
            self::Cancelled => 'Annule',
            self::Completed => 'Termine',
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
