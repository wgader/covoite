<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Notification;
use App\Entity\User;
use App\Repository\NotificationRepository;
use App\Security\Voter\NotificationVoter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Exception\MissingMandatoryParametersException;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
#[Route('/notifications')]
final class NotificationController extends AbstractController
{
    // ── LISTE ──────────────────────────────────────────────────────────────
    #[Route('', name: 'app_notifications', methods: ['GET'])]
    public function index(NotificationRepository $repo, #[CurrentUser] User $me): Response
    {
        // On recupere la liste AVANT de tout marquer comme lu, pour pouvoir surligner les nouvelles
        $notifications = $repo->findLatestFor($me);
        $response = $this->render('notification/index.html.twig', ['notifications' => $notifications]);
        $repo->markAllRead($me);

        return $response;
    }

    // ── OUVRIR UNE NOTIFICATION (la marque comme lue puis va sur la page concernee) ──
    #[Route('/{id}', name: 'app_notification_open', requirements: ['id' => '\d+'], methods: ['GET'])]
    #[IsGranted(NotificationVoter::OPEN, subject: 'notification')]
    public function open(Notification $notification, EntityManagerInterface $em): \Symfony\Component\HttpFoundation\RedirectResponse
    {
        if (!$notification->isRead()) {
            $notification->setIsRead(true)->setReadAt(new \DateTimeImmutable());
            $em->flush();
        }

        // Le lien est une route de l'application (jamais une URL saisie) : pas de redirection vers un autre site
        if ($notification->getRoute() === null) {
            return $this->redirectToRoute('app_notifications');
        }
        try {
            return $this->redirectToRoute($notification->getRoute(), $notification->getRouteParams());
        } catch (RouteNotFoundException|MissingMandatoryParametersException) {
            // Route renommee ou supprimee depuis : on revient a la liste
            return $this->redirectToRoute('app_notifications');
        }
    }
}
