<?php

namespace App\Controller\Admin;

use App\Entity\Trip;
use App\Enum\LuggageSize;
use App\Enum\TripStatus;
use App\Service\Moderation;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\FormField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\MoneyField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\NullFilter;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGenerator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Trajets : consulter et moderer (suspendre / reactiver / supprimer).
 * Un trajet est publie et modifie par son conducteur, jamais par l'admin : pas de "Creer" ni "Modifier".
 *
 * @extends AbstractAdminCrudController<Trip>
 */
class TripCrudController extends AbstractAdminCrudController
{
    public function __construct(AdminUrlGenerator $adminUrls, private readonly Moderation $moderation)
    {
        parent::__construct($adminUrls);
    }

    public static function getEntityFqcn(): string
    {
        return Trip::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Trajet')
            ->setEntityLabelInPlural('Trajets')
            ->setSearchFields(['id', 'departureCity', 'arrivalCity', 'departureAddress', 'arrivalAddress', 'driver.firstName', 'driver.lastName', 'driver.email'])
            ->setDefaultSort(['departureAt' => 'DESC']);
    }

    public function configureActions(Actions $actions): Actions
    {
        $visible = static fn (Trip $t): bool => !$t->getDeletedAt() instanceof \DateTimeImmutable;

        $suspend = $this->moderationAction('suspend', 'Suspendre', 'fa fa-eye-slash',
            'Le trajet disparait de la recherche et de sa page publique. C\'est reversible.',
            static fn (Trip $t): bool => $visible($t) && !$t->getSuspendedAt() instanceof \DateTimeImmutable)->asWarningAction();
        $unsuspend = $this->moderationAction('unsuspend', 'Reactiver', 'fa fa-eye',
            'Le trajet est de nouveau visible.',
            static fn (Trip $t): bool => $visible($t) && $t->getSuspendedAt() instanceof \DateTimeImmutable)->asSuccessAction();

        return $actions
            ->disable(Action::NEW, Action::EDIT, Action::BATCH_DELETE)
            ->add(Crud::PAGE_INDEX, Action::DETAIL)
            ->add(Crud::PAGE_INDEX, $suspend)->add(Crud::PAGE_DETAIL, $suspend)
            ->add(Crud::PAGE_INDEX, $unsuspend)->add(Crud::PAGE_DETAIL, $unsuspend)
            ->update(Crud::PAGE_INDEX, Action::DELETE, static fn (Action $a): \EasyCorp\Bundle\EasyAdminBundle\Config\Action => $a->displayIf($visible))
            ->update(Crud::PAGE_DETAIL, Action::DELETE, static fn (Action $a): \EasyCorp\Bundle\EasyAdminBundle\Config\Action => $a->displayIf($visible));
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(ChoiceFilter::new('status', 'Statut')->setChoices(TripStatus::choices()))
            ->add('departureAt')
            ->add('driver')
            ->add(NullFilter::new('suspendedAt', 'Suspendu')->setChoiceLabels('Non', 'Oui'))
            ->add(NullFilter::new('deletedAt', 'Supprime')->setChoiceLabels('Non', 'Oui'));
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id');
        yield AssociationField::new('driver', 'Conducteur');
        yield TextField::new('departureCity', 'Depart');
        yield TextField::new('arrivalCity', 'Arrivee');
        yield DateTimeField::new('departureAt', 'Date de depart');
        yield MoneyField::new('price', 'Prix / place')->setCurrency('EUR')->setStoredAsCents(false);
        yield IntegerField::new('availableSeats', 'Places restantes');
        yield ChoiceField::new('status', 'Statut')->setChoices(TripStatus::choices());
        yield DateTimeField::new('suspendedAt', 'Suspendu le');

        yield FormField::addFieldset('Details')->onlyOnDetail();
        yield TextField::new('departureAddress', 'Adresse de depart')->onlyOnDetail();
        yield TextField::new('arrivalAddress', 'Adresse d\'arrivee')->onlyOnDetail();
        yield AssociationField::new('vehicle', 'Vehicule')->onlyOnDetail();
        yield ChoiceField::new('luggageAllowed', 'Bagages')->setChoices(LuggageSize::choices())->onlyOnDetail();
        yield BooleanField::new('avoidHighway', 'Sans autoroute')->renderAsSwitch(false)->onlyOnDetail();
        yield TextareaField::new('bio', 'Message du conducteur')->onlyOnDetail();
        yield AssociationField::new('bookings', 'Reservations')->onlyOnDetail();
        yield DateTimeField::new('deletedAt', 'Supprime le')->onlyOnDetail();
        yield TextField::new('deletedReason', 'Motif')->onlyOnDetail();
    }

    #[AdminRoute('/{id}/suspendre', name: 'suspend', options: ['methods' => ['POST']])]
    public function suspend(Trip $trip, Request $request): Response
    {
        $this->assertSameOrigin($request);
        $this->moderation->suspendTrip($trip, $this->admin());

        return $this->done('Trajet #' . $trip->getId() . ' suspendu.');
    }

    #[AdminRoute('/{id}/reactiver', name: 'unsuspend', options: ['methods' => ['POST']])]
    public function unsuspend(Trip $trip, Request $request): Response
    {
        $this->assertSameOrigin($request);
        $this->moderation->unsuspendTrip($trip, $this->admin());

        return $this->done('Trajet #' . $trip->getId() . ' de nouveau visible.');
    }

    /** "Supprimer" : annule le trajet s'il est a venir (passagers prevenus) puis le masque. */
    public function deleteEntity(EntityManagerInterface $entityManager, $entityInstance): void
    {
        $this->moderation->deleteTrip($entityInstance, $this->admin());
    }
}
