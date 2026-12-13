<?php

declare(strict_types=1);

namespace App\Enum;

enum LuggageSize: string
{
    case None = 'none';
    case Small = 'small';
    case Medium = 'medium';
    case Large = 'large';
    case Xl = 'xl';

    /** Libelle en francais (administration, filtres...) */
    public function label(): string
    {
        return match ($this) {
            self::None => 'Aucun',
            self::Small => 'Petit',
            self::Medium => 'Moyen',
            self::Large => 'Grand',
            self::Xl => 'Tres grand',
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
