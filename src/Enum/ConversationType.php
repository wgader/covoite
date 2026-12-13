<?php

declare(strict_types=1);

namespace App\Enum;

enum ConversationType: string
{
    case Direct = 'direct';
    case Group = 'group';

    /** Libelle en francais (administration, filtres...) */
    public function label(): string
    {
        return match ($this) {
            self::Direct => 'Directe',
            self::Group => 'Groupe',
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
