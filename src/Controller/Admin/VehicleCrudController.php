<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Vehicle;
use App\Enum\LuggageSize;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;

/**
 * Vehicules : lecture seule (chaque membre gere ses vehicules depuis "Mes vehicules").
 *
 * @extends AbstractAdminCrudController<Vehicle>
 */
class VehicleCrudController extends AbstractAdminCrudController
{
    public static function getEntityFqcn(): string
    {
        return Vehicle::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Vehicule')
            ->setEntityLabelInPlural('Vehicules')
            ->setSearchFields(['id', 'brand', 'model', 'color', 'owner.firstName', 'owner.lastName', 'owner.email']);
    }

    public function configureActions(Actions $actions): Actions
    {
        return $actions
            ->disable(Action::NEW, Action::EDIT, Action::DELETE, Action::BATCH_DELETE)
            ->add(Crud::PAGE_INDEX, Action::DETAIL);
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id');
        yield AssociationField::new('owner', 'Proprietaire');
        yield TextField::new('brand', 'Marque');
        yield TextField::new('model', 'Modele');
        yield TextField::new('color', 'Couleur');
        yield IntegerField::new('seats', 'Places');
        yield ChoiceField::new('trunkSize', 'Coffre')->setChoices(LuggageSize::choices());
        yield BooleanField::new('isElectric', 'Electrique')->renderAsSwitch(false);
        yield BooleanField::new('hasAc', 'Climatisation')->renderAsSwitch(false)->hideOnIndex();
        yield BooleanField::new('hasUsb', 'Prise USB')->renderAsSwitch(false)->hideOnIndex();
        yield BooleanField::new('isDefault', 'Par defaut')->renderAsSwitch(false);
    }
}
