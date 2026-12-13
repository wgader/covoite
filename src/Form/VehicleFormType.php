<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Vehicle;
use App\Enum\LuggageSize;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;

/**
 * Les regles de validation des champs sont sur l'entite Vehicle (#[Assert\...], #[PersonName]...) :
 * elles s'appliquent aussi a l'administration.
 *
 * @extends AbstractType<Vehicle>
 */
class VehicleFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('brand', TextType::class, [
                'label'       => 'Marque',
                'attr' => ['placeholder' => 'Peugeot, Renault...'],
            ])
            ->add('model', TextType::class, [
                'label'       => 'Modele',
                'attr' => ['placeholder' => '208, Clio...'],
            ])
            ->add('color', TextType::class, [
                'label'       => 'Couleur',
                'attr' => ['placeholder' => 'Gris, Blanc...'],
            ])
            ->add('seats', IntegerType::class, [
                'label'       => 'Places (conducteur inclus)',
                'invalid_message' => 'Le nombre de places doit etre un nombre entier.',
                'attr' => ['min' => 2, 'max' => 9],
            ])
            ->add('trunkSize', EnumType::class, [
                'class'        => LuggageSize::class,
                'label'        => 'Taille du coffre',
                'expanded'     => true,
                'choice_label' => fn (LuggageSize $s): string => match ($s) {
                    LuggageSize::None   => 'Aucun',
                    LuggageSize::Small  => 'Petit',
                    LuggageSize::Medium => 'Moyen',
                    LuggageSize::Large  => 'Grand',
                    LuggageSize::Xl     => 'Tres grand',
                },
            ])
            ->add('isElectric', CheckboxType::class, [
                'label'    => 'Vehicule electrique',
                'required' => false,
            ])
            ->add('hasAc', CheckboxType::class, [
                'label'    => 'Climatisation',
                'required' => false,
            ])
            ->add('hasUsb', CheckboxType::class, [
                'label'    => 'Prises USB',
                'required' => false,
            ])
            ->add('isDefault', CheckboxType::class, [
                'label'    => 'Vehicule par defaut',
                'required' => false,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Vehicle::class,
        ]);
    }
}
