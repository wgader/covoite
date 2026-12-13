<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Entity\User;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * UserChecker bloque la CONNEXION d'un compte suspendu ou supprime. Mais un membre deja connecte
 * garderait sa session : a chaque requete, on verifie donc son compte (recharge depuis la base
 * par le pare-feu) et on le deconnecte s'il vient d'etre suspendu ou supprime.
 */
#[AsEventListener(event: KernelEvents::REQUEST, priority: 7)] // juste apres le pare-feu (priorite 8)
final readonly class LogoutBlockedUser
{
    public function __construct(
        private Security $security,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function __invoke(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $user = $this->security->getUser();
        if (!$user instanceof User || (!$user->getSuspendedAt() instanceof \DateTimeImmutable && !$user->getDeletedAt() instanceof \DateTimeImmutable)) {
            return;
        }

        $this->security->logout(false);
        $session = $event->getRequest()->getSession();
        if ($session instanceof FlashBagAwareSessionInterface) {
            $session->getFlashBag()->add('error', 'Votre compte a ete suspendu. Contactez l\'equipe Covoite pour en savoir plus.');
        }
        $event->setResponse(new RedirectResponse($this->urls->generate('app_login')));
    }
}
