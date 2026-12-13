<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\User;
use App\Enum\MusicGenre;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TelType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Image;

/**
 * Les regles de validation des champs sont sur l'entite User (#[Assert\...], #[PersonName]...) :
 * elles s'appliquent aussi a l'administration.
 *
 * @extends AbstractType<User>
 */
class ProfileFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('firstName', TextType::class, [
                'label'       => 'Prenom',
            ])
            ->add('lastName', TextType::class, [
                'label'       => 'Nom',
            ])
            ->add('phone', TelType::class, [
                'label'    => 'Telephone',
                'required' => false,
                'attr'     => ['placeholder' => '06 12 34 56 78'],
            ])
            ->add('bio', TextareaType::class, [
                'label'    => 'A propos de vous',
                'required' => false,
                'attr'     => ['placeholder' => 'Etudiant a Limoges, je fais souvent Angouleme - Limoges...', 'rows' => 4],
            ])
            // L'entite User stocke un \DateTime (mutable) -> input 'datetime'
            ->add('dateOfBirth', DateType::class, [
                'label'       => 'Date de naissance',
                'widget'      => 'single_text',
                'input'       => 'datetime',
                'invalid_message' => 'Date de naissance invalide.',
            ])
            // Photo de profil : un FICHIER (pas enregistre directement dans l'entite : voir ProfileController)
            ->add('avatarFile', FileType::class, [
                'label'    => 'Photo de profil',
                'mapped'   => false,
                'required' => false,
                'attr'     => ['accept' => 'image/jpeg,image/png,image/webp'],
                'constraints' => [
                    // Image verifie le VRAI contenu du fichier (et pas juste son extension)
                    new Image(
                        maxSize: '4M',
                        mimeTypes: ['image/jpeg', 'image/png', 'image/webp'],
                        minWidth: 100,
                        maxWidth: 8000,
                        maxHeight: 8000,
                        minHeight: 100,
                        maxSizeMessage: 'Photo trop lourde ({{ size }} {{ suffix }}). Maximum : {{ limit }} {{ suffix }}.',
                        mimeTypesMessage: 'Format accepte : JPEG, PNG ou WebP.',
                        uploadIniSizeErrorMessage: 'Photo trop lourde pour le serveur.',
                        maxWidthMessage: 'Photo trop grande (8000 pixels maximum).',
                        minWidthMessage: 'Photo trop petite (100 pixels minimum).',
                        maxHeightMessage: 'Photo trop grande (8000 pixels maximum).',
                        minHeightMessage: 'Photo trop petite (100 pixels minimum).',
                    ),
                ],
            ])
            ->add('removeAvatar', CheckboxType::class, [
                'label'    => 'Supprimer ma photo',
                'mapped'   => false,
                'required' => false,
            ])
            ->add('musicGenre', EnumType::class, [
                'class'        => MusicGenre::class,
                'label'        => 'Musique en voiture',
                'required'     => false,
                'placeholder'  => 'Pas de preference',
                'choice_label' => fn (MusicGenre $m): string => match ($m) {
                    MusicGenre::Rap       => 'Rap',
                    MusicGenre::Rnb       => 'RnB',
                    MusicGenre::Rock      => 'Rock',
                    MusicGenre::Pop       => 'Pop',
                    MusicGenre::Electro   => 'Electro',
                    MusicGenre::Classique => 'Classique',
                    MusicGenre::Jazz      => 'Jazz',
                    MusicGenre::Variete   => 'Variete',
                    MusicGenre::Silence   => 'Plutot le silence',
                    MusicGenre::Any       => 'Tout me va',
                },
            ])
            // Les champs sont des bool non-nullables -> une case a cocher, pas un select avec "vide"
            ->add('smokingAllowed', CheckboxType::class, [
                'label'    => 'Cigarette acceptee',
                'required' => false,
            ])
            ->add('petsAllowed', CheckboxType::class, [
                'label'    => 'Animaux acceptes',
                'required' => false,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => User::class,
        ]);
    }
}
