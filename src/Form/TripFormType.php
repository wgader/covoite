<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Trip;
use App\Entity\User;
use App\Entity\Vehicle;
use App\Enum\LuggageSize;
use Doctrine\ORM\EntityRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Positive;

/**
 * Formulaire de publication / modification d'un trajet.
 * Il est affiche en plusieurs etapes par templates/trip/_wizard.html.twig,
 * mais cote Symfony c'est un seul formulaire, envoye en une fois a la fin.
 *
 * Les regles de validation des champs sont sur l'entite Trip (#[Assert\...], #[City]...) :
 * elles s'appliquent aussi a l'administration.
 *
 * @extends AbstractType<Trip>
 */
class TripFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $driver = $options['driver'];

        $builder
            // ── Depart (rempli automatiquement par l'autocompletion d'adresse)
            ->add('departureAddress', TextType::class)
            ->add('departureCity', TextType::class)
            ->add('departurePostalCode', TextType::class)
            ->add('departureLat', HiddenType::class, ['required' => false])
            ->add('departureLng', HiddenType::class, ['required' => false])

            // ── Arrivee
            ->add('arrivalAddress', TextType::class)
            ->add('arrivalCity', TextType::class)
            ->add('arrivalPostalCode', TextType::class)
            ->add('arrivalLat', HiddenType::class, ['required' => false])
            ->add('arrivalLng', HiddenType::class, ['required' => false])

            // ── Date et heure (un seul champ, rempli par les selecteurs date + heure en JS)
            ->add('departureAt', DateTimeType::class, [
                'widget'      => 'single_text',
                'input'       => 'datetime_immutable',
                'invalid_message' => 'Date ou heure invalide.',
            ])

            // ── Places et prix
            ->add('availableSeats', IntegerType::class, [
                'invalid_message' => 'Le nombre de places doit etre un nombre entier.',
                'constraints' => [new Positive(message: 'Au moins une place.')],
            ])
            ->add('price', NumberType::class, [
                'scale'       => 2,
                'invalid_message' => 'Le prix doit etre un nombre (ex : 12,50).',
            ])

            // ── Confort
            ->add('luggageAllowed', EnumType::class, [
                'class'        => LuggageSize::class,
                'required'     => false,
                'expanded'     => true,   // boutons "pastilles" au lieu d'une liste deroulante
                'placeholder'  => false,
                'choice_label' => fn (LuggageSize $s): string => match ($s) {
                    LuggageSize::None   => 'Aucun',
                    LuggageSize::Small  => 'Petit sac',
                    LuggageSize::Medium => 'Valise cabine',
                    LuggageSize::Large  => 'Grande valise',
                    LuggageSize::Xl     => 'Volumineux',
                },
            ])
            ->add('avoidHighway', CheckboxType::class, [
                'required' => false,
            ])
            ->add('bio', TextareaType::class, [
                'required'    => false,
            ]);

        if ($driver !== null) {
            $builder->add('vehicle', EntityType::class, [
                'class'         => Vehicle::class,
                'required'      => false,
                'expanded'      => true,  // cartes cliquables
                'placeholder'   => false,
                // Seuls MES vehicules sont proposes (query_builder) : envoyer l'id du vehicule d'un autre = erreur
                'invalid_message' => 'Ce vehicule n\'est pas a vous.',
                'query_builder' => fn (EntityRepository $er): \Doctrine\ORM\QueryBuilder => $er->createQueryBuilder('v')
                    ->where('v.owner = :driver')
                    ->setParameter('driver', $driver)
                    ->orderBy('v.isDefault', \SortDirection::Descending),
                'choice_label'  => fn (Vehicle $v): string => $v->getBrand() . ' ' . $v->getModel(),
                // Infos lues par le JavaScript (places max, couleur affichee sur la carte)
                'choice_attr'   => fn (Vehicle $v): array => [
                    'data-seats' => $v->getSeats(),
                    'data-color' => $v->getColor(),
                ],
            ]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Trip::class,
            'driver'     => null,
        ]);
        $resolver->setAllowedTypes('driver', ['null', User::class]);
    }
}
