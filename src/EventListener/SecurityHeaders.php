<?php

declare(strict_types=1);

namespace App\EventListener;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * En-tetes de securite ajoutes a toutes les pages :
 *  - X-Frame-Options : interdit d'afficher Covoite dans une <iframe> d'un autre site (anti "clickjacking") ;
 *  - X-Content-Type-Options : le navigateur ne "devine" pas le type d'un fichier (ex : photo de profil piegee) ;
 *  - Referrer-Policy : les autres sites ne voient pas l'adresse complete des pages (ids, liens signes...) ;
 *  - Permissions-Policy : seule notre page peut demander la position GPS, pas de camera ni micro.
 */
#[AsEventListener(event: KernelEvents::RESPONSE)]
final class SecurityHeaders
{
    public function __invoke(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $headers = $event->getResponse()->headers;
        $headers->set('X-Frame-Options', 'SAMEORIGIN');
        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $headers->set('Permissions-Policy', 'geolocation=(self), camera=(), microphone=()');
    }
}
