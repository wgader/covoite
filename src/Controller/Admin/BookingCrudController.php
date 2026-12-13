<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Booking;
use App\Enum\BookingStatus;
use App\Enum\CancelledBy;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\MoneyField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;

/**
 * Reservations : lecture seule. Ce sont des traces financieres (montant, commission) :
 * elles ne se creent, ne se modifient et ne se suppriment jamais a la main.
 *
 * @extends AbstractAdminCrudController<Booking>
 */
class BookingCrudController extends AbstractAdminCrudController
{
    public static function getEntityFqcn(): string
    {
        return Booking::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Reservation')
            ->setEntityLabelInPlural('Reservations')
            ->setSearchFields(['id', 'passenger.firstName', 'passenger.lastName', 'passenger.email', 'trip.departureCity', 'trip.arrivalCity'])
            ->setDefaultSort(['createdAt' => 'DESC']);
    }

    public function configureActions(Actions $actions): Actions
    {
        return $actions
            ->disable(Action::NEW, Action::EDIT, Action::DELETE, Action::BATCH_DELETE)
            ->add(Crud::PAGE_INDEX, Action::DETAIL);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(ChoiceFilter::new('status', 'Statut')->setChoices(BookingStatus::choices()))
            ->add('passenger')
            ->add('createdAt');
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id');
        yield AssociationField::new('trip', 'Trajet');
        yield AssociationField::new('passenger', 'Passager');
        yield IntegerField::new('seats', 'Places');
        yield MoneyField::new('amount', 'Montant')->setCurrency('EUR')->setStoredAsCents(false);
        yield MoneyField::new('platformFee', 'Commission')->setCurrency('EUR')->setStoredAsCents(false)->hideOnIndex();
        yield MoneyField::new('driverEarns', 'Pour le conducteur')->setCurrency('EUR')->setStoredAsCents(false)->hideOnIndex();
        yield ChoiceField::new('status', 'Statut')->setChoices(BookingStatus::choices());
        yield TextareaField::new('message', 'Message au conducteur')->onlyOnDetail();
        yield ChoiceField::new('cancelledBy', 'Annulee par')->setChoices(CancelledBy::choices())->onlyOnDetail();
        yield TextField::new('cancelledReason', 'Motif d\'annulation')->onlyOnDetail();
        yield DateTimeField::new('createdAt', 'Demandee le');
    }
}
