<?php

namespace App\Controller\Admin;

use App\Entity\User;
use App\Service\AvatarUploader;
use App\Service\Moderation;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\EmailField;
use EasyCorp\Bundle\EasyAdminBundle\Field\FormField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ImageField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TelephoneField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\NullFilter;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGenerator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Membres : consulter, corriger un profil, donner le role admin, suspendre / reactiver, supprimer.
 * Pas de creation ici : un membre s'inscrit lui-meme (mot de passe choisi par lui, jamais par l'admin).
 *
 * @extends AbstractAdminCrudController<User>
 */
class UserCrudController extends AbstractAdminCrudController
{
    public function __construct(AdminUrlGenerator $adminUrls, private readonly Moderation $moderation)
    {
        parent::__construct($adminUrls);
    }

    public static function getEntityFqcn(): string
    {
        return User::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Membre')
            ->setEntityLabelInPlural('Membres')
            ->setSearchFields(['id', 'email', 'firstName', 'lastName', 'phone'])
            ->setDefaultSort(['createdAt' => 'DESC']);
    }

    public function configureActions(Actions $actions): Actions
    {
        $isMe   = fn (User $u): bool => $u->getId() === $this->admin()->getId();
        $active = static fn (User $u): bool => !$u->getDeletedAt() instanceof \DateTimeImmutable;

        $suspend = $this->moderationAction('suspend', 'Suspendre', 'fa fa-ban',
            'Le membre ne pourra plus se connecter (sa session en cours est fermee). C\'est reversible.',
            fn (User $u): bool => $active($u) && !$u->getSuspendedAt() instanceof \DateTimeImmutable && !$isMe($u))->asWarningAction();
        $unsuspend = $this->moderationAction('unsuspend', 'Reactiver', 'fa fa-unlock',
            'Le membre pourra de nouveau se connecter.',
            static fn (User $u): bool => $active($u) && $u->getSuspendedAt() instanceof \DateTimeImmutable)->asSuccessAction();

        return $actions
            ->disable(Action::NEW, Action::BATCH_DELETE)
            ->add(Crud::PAGE_INDEX, Action::DETAIL)
            ->add(Crud::PAGE_INDEX, $suspend)->add(Crud::PAGE_DETAIL, $suspend)
            ->add(Crud::PAGE_INDEX, $unsuspend)->add(Crud::PAGE_DETAIL, $unsuspend)
            // Supprimer = anonymiser (comme "Supprimer mon compte"), jamais son propre compte
            ->update(Crud::PAGE_INDEX, Action::DELETE, fn (Action $a): \EasyCorp\Bundle\EasyAdminBundle\Config\Action => $a->displayIf(fn (User $u): bool => $active($u) && !$isMe($u)))
            ->update(Crud::PAGE_DETAIL, Action::DELETE, fn (Action $a): \EasyCorp\Bundle\EasyAdminBundle\Config\Action => $a->displayIf(fn (User $u): bool => $active($u) && !$isMe($u)))
            ->update(Crud::PAGE_INDEX, Action::EDIT, fn (Action $a): \EasyCorp\Bundle\EasyAdminBundle\Config\Action => $a->displayIf($active))
            ->update(Crud::PAGE_DETAIL, Action::EDIT, fn (Action $a): \EasyCorp\Bundle\EasyAdminBundle\Config\Action => $a->displayIf($active));
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(NullFilter::new('suspendedAt', 'Suspendu')->setChoiceLabels('Non', 'Oui'))
            ->add(NullFilter::new('deletedAt', 'Supprime')->setChoiceLabels('Non', 'Oui'))
            ->add('createdAt');
    }

    public function configureFields(string $pageName): iterable
    {
        yield FormField::addFieldset('Identite');
        yield IdField::new('id')->hideOnForm();
        yield ImageField::new('avatar', 'Photo')->setBasePath(AvatarUploader::PUBLIC_DIR)->hideOnForm();
        yield TextField::new('firstName', 'Prenom');
        yield TextField::new('lastName', 'Nom');
        yield EmailField::new('email', 'E-mail');
        yield TelephoneField::new('phone', 'Telephone')->hideOnIndex();
        yield DateField::new('dateOfBirth', 'Date de naissance')->hideOnIndex();
        yield TextareaField::new('bio', 'Presentation')->hideOnIndex();
        yield ChoiceField::new('roles', 'Roles')
            ->setChoices(['Membre' => 'ROLE_USER', 'Administrateur' => 'ROLE_ADMIN'])
            ->allowMultipleChoices()
            ->renderExpanded()
            ->setHelp('"Administrateur" donne l\'acces a cette administration.')
            ->hideOnIndex();

        yield FormField::addFieldset('Activite')->hideOnForm();
        yield IntegerField::new('tripsCompleted', 'Trajets faits')->hideOnForm();
        yield IntegerField::new('tripsCancelled', 'Trajets annules')->hideOnForm();
        yield BooleanField::new('smokingAllowed', 'Fumeur')->renderAsSwitch(false)->hideOnIndex()->hideOnForm();
        yield BooleanField::new('petsAllowed', 'Animaux')->renderAsSwitch(false)->hideOnIndex()->hideOnForm();
        yield DateTimeField::new('createdAt', 'Inscrit le')->hideOnForm();
        yield DateTimeField::new('suspendedAt', 'Suspendu le')->hideOnForm();
        yield DateTimeField::new('deletedAt', 'Supprime le')->hideOnForm()->hideOnIndex();
        yield TextField::new('deletedReason', 'Motif de suppression')->hideOnForm()->hideOnIndex();
    }

    // ── ACTIONS DE MODERATION ──────────────────────────────────────────────
    #[AdminRoute('/{id}/suspendre', name: 'suspend', options: ['methods' => ['POST']])]
    public function suspend(User $user, Request $request): Response
    {
        $this->assertSameOrigin($request);
        if ($user->getId() === $this->admin()->getId()) {
            $this->addFlash('danger', 'Vous ne pouvez pas suspendre votre propre compte.');

            return $this->done('Aucune modification.');
        }
        $this->moderation->suspendUser($user, $this->admin());

        return $this->done($user->getFirstName() . ' est suspendu(e).');
    }

    #[AdminRoute('/{id}/reactiver', name: 'unsuspend', options: ['methods' => ['POST']])]
    public function unsuspend(User $user, Request $request): Response
    {
        $this->assertSameOrigin($request);
        $this->moderation->unsuspendUser($user, $this->admin());

        return $this->done($user->getFirstName() . ' peut de nouveau se connecter.');
    }

    /** Bouton "Supprimer" d'EasyAdmin : anonymisation + annulations, jamais de suppression en base. */
    public function deleteEntity(EntityManagerInterface $entityManager, $entityInstance): void
    {
        if ($entityInstance->getId() === $this->admin()->getId() || $entityInstance->getDeletedAt() !== null) {
            $this->addFlash('danger', 'Ce compte ne peut pas etre supprime.');

            return;
        }
        $this->moderation->deleteUser($entityInstance, $this->admin());
    }
}
