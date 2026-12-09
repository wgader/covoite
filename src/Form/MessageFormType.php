<?php

namespace App\Form;

use App\Entity\Message;
use App\Validator\TextRules;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Ecrire un message dans une discussion.
 * Seul le texte vient du formulaire : l'expediteur, la conversation et la date sont fixes par le controleur.
 */
class MessageFormType extends AbstractType
{
    public const MAX_LENGTH = 2000;

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('content', TextareaType::class, [
            'label'       => 'Votre message',
            'trim'        => true,
            'empty_data'  => '',
            'attr'        => ['rows' => 1, 'maxlength' => self::MAX_LENGTH],
            'constraints' => TextRules::text('le message', required: true, max: self::MAX_LENGTH),
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Message::class,
        ]);
    }
}
