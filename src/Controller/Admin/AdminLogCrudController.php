<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\AdminLog;
use App\Enum\AdminActionType;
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
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;

/**
 * Journal de moderation : rempli automatiquement par le service Moderation.
 * En lecture seule : personne ne peut effacer ou modifier une trace.
 *
 * @extends AbstractAdminCrudController<AdminLog>
 */
class AdminLogCrudController extends AbstractAdminCrudController
{
    public static function getEntityFqcn(): string
    {
        return AdminLog::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Action de moderation')
            ->setEntityLabelInPlural('Journal de moderation')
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
            ->add(ChoiceFilter::new('action', 'Action')->setChoices(AdminActionType::choices()))
            ->add('adminUser')
            ->add('createdAt');
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->hideOnIndex();
        yield DateTimeField::new('createdAt', 'Date');
        yield AssociationField::new('adminUser', 'Administrateur');
        yield ChoiceField::new('action', 'Action')->setChoices(AdminActionType::choices());
        yield TextField::new('targetType', 'Element');
        yield IntegerField::new('targetId', 'N°');
        yield TextareaField::new('reason', 'Motif')->onlyOnDetail();
    }
}
