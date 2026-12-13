<?php

namespace App\Controller\Admin;

use App\Entity\Message;
use App\Service\Moderation;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\NullFilter;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGenerator;

/**
 * Messages : lecture seule, et suppression d'un message signale (il disparait de la discussion).
 *
 * @extends AbstractAdminCrudController<Message>
 */
class MessageCrudController extends AbstractAdminCrudController
{
    public function __construct(AdminUrlGenerator $adminUrls, private readonly Moderation $moderation)
    {
        parent::__construct($adminUrls);
    }

    public static function getEntityFqcn(): string
    {
        return Message::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Message')
            ->setEntityLabelInPlural('Messages')
            ->setSearchFields(['id', 'content', 'sender.firstName', 'sender.lastName', 'sender.email'])
            ->setDefaultSort(['sentAt' => 'DESC']);
    }

    public function configureActions(Actions $actions): Actions
    {
        $visible = static fn (Message $m): bool => !$m->getDeletedAt() instanceof \DateTimeImmutable;

        return $actions
            ->disable(Action::NEW, Action::EDIT, Action::BATCH_DELETE)
            ->add(Crud::PAGE_INDEX, Action::DETAIL)
            ->update(Crud::PAGE_INDEX, Action::DELETE, static fn (Action $a): \EasyCorp\Bundle\EasyAdminBundle\Config\Action => $a->displayIf($visible))
            ->update(Crud::PAGE_DETAIL, Action::DELETE, static fn (Action $a): \EasyCorp\Bundle\EasyAdminBundle\Config\Action => $a->displayIf($visible));
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add('sender')
            ->add('sentAt')
            ->add(NullFilter::new('deletedAt', 'Supprime')->setChoiceLabels('Non', 'Oui'));
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id');
        yield AssociationField::new('sender', 'Expediteur');
        yield AssociationField::new('conversation', 'Conversation');
        yield TextareaField::new('content', 'Message')->setMaxLength(Crud::PAGE_INDEX === $pageName ? 80 : 2000);
        yield DateTimeField::new('sentAt', 'Envoye le');
        yield DateTimeField::new('deletedAt', 'Supprime le');
        yield TextField::new('deletedReason', 'Motif')->onlyOnDetail();
    }

    /** "Supprimer" : le message est masque (comme quand son auteur le supprime), et l'action est tracee. */
    public function deleteEntity(EntityManagerInterface $entityManager, $entityInstance): void
    {
        $this->moderation->deleteMessage($entityInstance, $this->admin());
    }
}
