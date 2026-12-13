<?php

namespace App\Validator;

use Symfony\Component\Validator\Attribute\HasNamedArguments;
use Symfony\Component\Validator\Constraints\Compound;

/**
 * Texte sur une ligne (adresse, marque...). Exemple : #[SingleLine('la marque', max: 100)]
 * Regroupe les regles de TextRules pour pouvoir les poser directement sur une entite :
 * elles s'appliquent alors partout (formulaires du site ET administration EasyAdmin).
 */
#[\Attribute(\Attribute::TARGET_PROPERTY | \Attribute::IS_REPEATABLE)]
final class SingleLine extends Compound
{
    #[HasNamedArguments]
    public function __construct(
        public string $what = 'ce champ',
        public bool $required = true,
        public int $min = 1,
        public int $max = 255,
        ?array $groups = null,
        mixed $payload = null,
    ) {
        parent::__construct(null, $groups, $payload);
    }

    protected function getConstraints(array $options): array
    {
        return TextRules::line($this->what, $this->required, $this->min, $this->max);
    }
}
