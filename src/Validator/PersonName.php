<?php

namespace App\Validator;

use Symfony\Component\Validator\Attribute\HasNamedArguments;
use Symfony\Component\Validator\Constraints\Compound;

/**
 * Prenom ou nom : lettres, espaces, tirets et apostrophes. Exemple : #[PersonName('le prenom')]
 * Regroupe les regles de TextRules pour pouvoir les poser directement sur une entite :
 * elles s'appliquent alors partout (formulaires du site ET administration EasyAdmin).
 */
#[\Attribute(\Attribute::TARGET_PROPERTY | \Attribute::IS_REPEATABLE)]
final class PersonName extends Compound
{
    #[HasNamedArguments]
    public function __construct(
        public string $what = 'le nom',
        public bool $required = true,
        ?array $groups = null,
        mixed $payload = null,
    ) {
        parent::__construct(null, $groups, $payload);
    }

    protected function getConstraints(array $options): array
    {
        return TextRules::name($this->what, $this->required);
    }
}
