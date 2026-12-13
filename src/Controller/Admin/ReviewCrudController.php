<?php

namespace App\Controller\Admin;

use App\Entity\Review;
use App\Enum\ReviewType;
use App\Service\Moderation;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\NullFilter;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGenerator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Avis : moderation (un avis insultant est suspendu ou supprime, il ne compte plus dans la note).
 * Les avis sont ecrits par les membres : pas de "Creer" ni "Modifier".
 *
 * @extends AbstractAdminCrudController<Review>
 */
class ReviewCrudController extends AbstractAdminCrudController
{
    public function __construct(AdminUrlGenerator $adminUrls, private readonly Moderation $moderation)
    {
        parent::__construct($adminUrls);
    }

    public static function getEntityFqcn(): string
    {
        return Review::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Avis')
            ->setEntityLabelInPlural('Avis')
            ->setSearchFields(['id', 'comment', 'author.firstName', 'author.lastName', 'target.firstName', 'target.lastName'])
            ->setDefaultSort(['createdAt' => 'DESC']);
    }

    public function configureActions(Actions $actions): Actions
    {
        $visible = static fn (Review $r): bool => !$r->getDeletedAt() instanceof \DateTimeImmutable;

        $suspend = $this->moderationAction('suspend', 'Suspendre', 'fa fa-eye-slash',
            'L\'avis est masque et ne compte plus dans la note du membre. C\'est reversible.',
            static fn (Review $r): bool => $visible($r) && !$r->getSuspendedAt() instanceof \DateTimeImmutable)->asWarningAction();
        $unsuspend = $this->moderationAction('unsuspend', 'Reactiver', 'fa fa-eye',
            'L\'avis est de nouveau affiche.',
            static fn (Review $r): bool => $visible($r) && $r->getSuspendedAt() instanceof \DateTimeImmutable)->asSuccessAction();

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
            ->add(ChoiceFilter::new('rating', 'Note')->setChoices(['1' => 1, '2' => 2, '3' => 3, '4' => 4, '5' => 5]))
            ->add(ChoiceFilter::new('type', 'Type')->setChoices(ReviewType::choices()))
            ->add(NullFilter::new('suspendedAt', 'Suspendu')->setChoiceLabels('Non', 'Oui'))
            ->add(NullFilter::new('deletedAt', 'Supprime')->setChoiceLabels('Non', 'Oui'));
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id');
        yield AssociationField::new('author', 'Auteur');
        yield AssociationField::new('target', 'Pour');
        yield IntegerField::new('rating', 'Note /5');
        yield TextareaField::new('comment', 'Commentaire');
        yield ChoiceField::new('type', 'Type')->setChoices(ReviewType::choices());
        yield AssociationField::new('booking', 'Reservation')->onlyOnDetail();
        yield DateTimeField::new('createdAt', 'Ecrit le');
        yield DateTimeField::new('suspendedAt', 'Suspendu le');
        yield DateTimeField::new('deletedAt', 'Supprime le')->onlyOnDetail();
    }

    #[AdminRoute('/{id}/suspendre', name: 'suspend', options: ['methods' => ['POST']])]
    public function suspend(Review $review, Request $request): Response
    {
        $this->assertSameOrigin($request);
        $this->moderation->suspendReview($review, $this->admin());

        return $this->done('Avis suspendu.');
    }

    #[AdminRoute('/{id}/reactiver', name: 'unsuspend', options: ['methods' => ['POST']])]
    public function unsuspend(Review $review, Request $request): Response
    {
        $this->assertSameOrigin($request);
        $this->moderation->unsuspendReview($review, $this->admin());

        return $this->done('Avis de nouveau visible.');
    }

    public function deleteEntity(EntityManagerInterface $entityManager, $entityInstance): void
    {
        $this->moderation->deleteReview($entityInstance, $this->admin());
    }
}
