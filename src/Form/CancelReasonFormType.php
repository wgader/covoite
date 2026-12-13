<?php

declare(strict_types=1);

namespace App\Form;

use App\Validator\TextRules;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Motif (facultatif) quand on annule une reservation ou qu'on retire un passager.
 *
 * Le champ est cache : le texte est saisi dans la fenetre de confirmation (base.html.twig,
 * data-confirm-reason) puis recopie dans ce champ juste avant l'envoi du formulaire.
 *
 * @extends AbstractType<array<string, mixed>>
 */
class CancelReasonFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('reason', HiddenType::class, [
            'required'    => false,
            'attr'        => ['data-confirm-reason-field' => true],
            'constraints' => TextRules::text('le motif', max: 255),
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([]);
    }
}
