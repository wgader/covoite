<?php

namespace App\Validator;

use Symfony\Component\Validator\Attribute\HasNamedArguments;
use Symfony\Component\Validator\Constraints\Compound;

/**
 * Nom de ville. Exemple : #[City('la ville de depart')]
 * Regroupe les regles de TextRules pour pouvoir les poser directement sur une entite :
 * elles s'appliquent alors partout (formulaires du site ET administration EasyAdmin).
 */
#[\Attribute(\Attribute::TARGET_PROPERTY | \Attribute::IS_REPEATABLE)]
final class City extends Compound
{
    #[HasNamedArguments]
    public function __construct(
        public string $what = 'la ville',
        public bool $required = true,
        ?array $groups = null,
        mixed $payload = null,
    ) {
        parent::__construct(null, $groups, $payload);
    }

    protected function getConstraints(array $options): array
    {
        return TextRules::city($this->what, $this->required);
    }
}
