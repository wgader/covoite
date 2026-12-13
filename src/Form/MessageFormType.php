<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Message;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Ecrire un message dans une discussion.
 * Seul le texte vient du formulaire : l'expediteur, la conversation et la date sont fixes par le controleur.
 * Les regles (obligatoire, 2000 caracteres max...) sont sur l'entite Message.
 *
 * @extends AbstractType<Message>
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
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Message::class,
        ]);
    }
}
