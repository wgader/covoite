<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Conversation;
use App\Enum\ConversationType;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;

/**
 * Conversations : lecture seule (pour retrouver les messages d'une discussion signalee).
 * Un message precis se supprime depuis l'ecran "Messages".
 *
 * @extends AbstractAdminCrudController<Conversation>
 */
class ConversationCrudController extends AbstractAdminCrudController
{
    public static function getEntityFqcn(): string
    {
        return Conversation::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Conversation')
            ->setEntityLabelInPlural('Conversations')
            ->setDefaultSort(['createdAt' => 'DESC']);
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
        yield ChoiceField::new('type', 'Type')->setChoices(ConversationType::choices());
        yield AssociationField::new('participants', 'Participants');
        yield AssociationField::new('trip', 'Trajet lie');
        yield AssociationField::new('messages', 'Messages');
        yield DateTimeField::new('createdAt', 'Creee le');
    }
}
