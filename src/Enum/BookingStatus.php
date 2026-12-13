<?php

declare(strict_types=1);

namespace App\Enum;

enum BookingStatus: string
{
    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case Cancelled = 'cancelled';
    case Completed = 'completed';

    /** Libelle en francais (administration, filtres...) */
    public function label(): string
    {
        return match ($this) {
            self::Pending => 'En attente',
            self::Confirmed => 'Confirmee',
            self::Cancelled => 'Annulee',
            self::Completed => 'Terminee',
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
