<?php

declare(strict_types=1);

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Security\Core\Validator\Constraints\UserPassword;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * Supprimer SON compte : il faut retaper son mot de passe (un onglet laisse ouvert ne suffit pas).
 * UserPassword compare la saisie au mot de passe de l'utilisateur connecte.
 *
 * @extends AbstractType<array<string, mixed>>
 */
class DeleteAccountFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('password', PasswordType::class, [
            'label'       => 'Confirmez avec votre mot de passe',
            'attr'        => ['autocomplete' => 'current-password'],
            'constraints' => [
                new NotBlank(message: 'Indiquez votre mot de passe.'),
                new UserPassword(message: 'Mot de passe incorrect : votre compte n\'a pas ete supprime.'),
            ],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([]);
    }
}
