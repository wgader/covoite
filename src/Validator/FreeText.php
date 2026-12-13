<?php

namespace App\Validator;

use Symfony\Component\Validator\Attribute\HasNamedArguments;
use Symfony\Component\Validator\Constraints\Compound;

/**
 * Texte libre sur plusieurs lignes (bio, message...). Exemple : #[FreeText('la description', max: 500)]
 * Regroupe les regles de TextRules pour pouvoir les poser directement sur une entite :
 * elles s'appliquent alors partout (formulaires du site ET administration EasyAdmin).
 */
#[\Attribute(\Attribute::TARGET_PROPERTY | \Attribute::IS_REPEATABLE)]
final class FreeText extends Compound
{
    #[HasNamedArguments]
    public function __construct(
        public string $what = 'le texte',
        public bool $required = false,
        public int $max = 1000,
        public int $min = 0,
        ?array $groups = null,
        mixed $payload = null,
    ) {
        parent::__construct(null, $groups, $payload);
    }

    protected function getConstraints(array $options): array
    {
        return TextRules::text($this->what, $this->required, $this->max, $this->min);
    }
}
