<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\User;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGenerator;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Base commune des ecrans d'administration.
 *
 * Les actions de moderation (suspendre, reactiver...) sont des boutons POST. EasyAdmin n'y met pas
 * de jeton CSRF : on verifie donc que la requete vient bien de notre site (en-tete Origin / Referer),
 * en plus du cookie de session SameSite=Lax qui n'est jamais envoye par un formulaire d'un autre site.
 *
 * @template TEntity of object
 *
 * @extends AbstractCrudController<TEntity>
 */
#[IsGranted('ROLE_ADMIN')]
abstract class AbstractAdminCrudController extends AbstractCrudController
{
    public function __construct(protected readonly AdminUrlGenerator $adminUrls)
    {
    }

    /** L'administrateur connecte. */
    protected function admin(): User
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw new AccessDeniedHttpException();
        }

        return $user;
    }

    /** Refuse une action POST qui ne vient pas d'une page de notre site. */
    protected function assertSameOrigin(Request $request): void
    {
        $origin = $request->headers->get('Origin') ?? $request->headers->get('Referer');
        if ($origin === null || parse_url($origin, PHP_URL_HOST) !== $request->getHost()) {
            throw new AccessDeniedHttpException('Action refusee : la demande ne vient pas de l\'administration.');
        }
    }

    /** Message de confirmation puis retour a la liste. */
    protected function done(string $message): RedirectResponse
    {
        $this->addFlash('success', $message);

        return $this->redirect($this->adminUrls->setController(static::class)->setAction(Crud::PAGE_INDEX)->generateUrl());
    }

    /** Bouton d'action POST avec fenetre de confirmation. */
    protected function moderationAction(string $name, string $label, string $icon, string $confirmation, ?callable $displayIf = null): Action
    {
        $action = Action::new($name, $label, $icon)
            ->linkToCrudAction($name)
            ->renderAsForm()
            ->askConfirmation($confirmation, $label);

        return $displayIf !== null ? $action->displayIf($displayIf) : $action;
    }
}
