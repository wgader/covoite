<?php

namespace App\Service;

use App\Entity\AdminLog;
use App\Entity\Message;
use App\Entity\Review;
use App\Entity\Trip;
use App\Entity\User;
use App\Enum\AdminActionType;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Actions de moderation de l'administration (EasyAdmin).
 *
 * Rien n'est efface de la base : on SUSPEND (masque, reversible) ou on SUPPRIME "en douceur"
 * (deletedAt). Chaque action est tracee dans le journal admin (AdminLog : qui, quoi, quand).
 */
final class Moderation
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly AccountDeleter $accounts,
        private readonly TripManager $trips,
    ) {
    }

    // ── MEMBRES ────────────────────────────────────────────────────────────
    /** Le membre ne peut plus se connecter (UserChecker) et sa session en cours est fermee. */
    public function suspendUser(User $user, User $admin): void
    {
        $user->setSuspendedAt(new \DateTimeImmutable())->setSuspendedBy($admin->getId())->setSuspendedReason('Suspendu par l\'administration');
        $this->log(AdminActionType::SuspendUser, $user, $admin);
    }

    public function unsuspendUser(User $user, User $admin): void
    {
        $user->setSuspendedAt(null)->setSuspendedBy(null)->setSuspendedReason(null);
        $this->log(AdminActionType::UnsuspendUser, $user, $admin);
    }

    /** Meme suppression que "Supprimer mon compte" : trajets et reservations a venir annules, donnees anonymisees. */
    public function deleteUser(User $user, User $admin): void
    {
        $this->log(AdminActionType::DeleteUser, $user, $admin, flush: false);
        $user->setDeletedBy($admin->getId());
        $this->accounts->delete($user, 'Supprime par l\'administration');
    }

    // ── TRAJETS ────────────────────────────────────────────────────────────
    /** Le trajet disparait de la recherche et de sa page publique (reversible). */
    public function suspendTrip(Trip $trip, User $admin): void
    {
        $trip->setSuspendedAt(new \DateTimeImmutable())->setSuspendedBy($admin->getId())->setSuspendedReason('Suspendu par l\'administration');
        $this->log(AdminActionType::SuspendTrip, $trip, $admin);
    }

    public function unsuspendTrip(Trip $trip, User $admin): void
    {
        $trip->setSuspendedAt(null)->setSuspendedBy(null)->setSuspendedReason(null);
        $this->log(AdminActionType::UnsuspendTrip, $trip, $admin);
    }

    /** Un trajet a venir est d'abord annule (passagers prevenus), puis masque partout. */
    public function deleteTrip(Trip $trip, User $admin): void
    {
        if ($trip->isUpcoming()) {
            $this->trips->cancel($trip);
        }
        $trip->setDeletedAt(new \DateTimeImmutable())->setDeletedBy($admin->getId())->setDeletedReason('Supprime par l\'administration');
        $this->log(AdminActionType::DeleteTrip, $trip, $admin);
    }

    // ── AVIS ───────────────────────────────────────────────────────────────
    /** L'avis n'est plus affiche ni compte dans la note moyenne (reversible). */
    public function suspendReview(Review $review, User $admin): void
    {
        $review->setSuspendedAt(new \DateTimeImmutable())->setSuspendedBy($admin->getId())->setSuspendedReason('Suspendu par l\'administration');
        $this->log(AdminActionType::SuspendReview, $review, $admin);
    }

    public function unsuspendReview(Review $review, User $admin): void
    {
        $review->setSuspendedAt(null)->setSuspendedBy(null)->setSuspendedReason(null);
        $this->log(AdminActionType::UnsuspendReview, $review, $admin);
    }

    public function deleteReview(Review $review, User $admin): void
    {
        $review->setDeletedAt(new \DateTimeImmutable())->setDeletedBy($admin->getId())->setDeletedReason('Supprime par l\'administration');
        $this->log(AdminActionType::DeleteReview, $review, $admin);
    }

    // ── MESSAGES ───────────────────────────────────────────────────────────
    /** Le message disparait de la discussion (comme quand son auteur le supprime). */
    public function deleteMessage(Message $message, User $admin): void
    {
        $message->setDeletedAt(new \DateTimeImmutable())->setDeletedBy($admin->getId())->setDeletedReason('Supprime par l\'administration');
        $this->log(AdminActionType::DeleteMessage, $message, $admin);
    }

    private function log(AdminActionType $action, User|Trip|Review|Message $target, User $admin, bool $flush = true): void
    {
        $this->em->persist((new AdminLog())
            ->setAction($action)
            ->setTargetType(match (true) {
                $target instanceof User   => 'Membre',
                $target instanceof Trip   => 'Trajet',
                $target instanceof Review => 'Avis',
                default                   => 'Message',
            })
            ->setTargetId((int) $target->getId())
            ->setAdminUser($admin)
            ->setCreatedAt(new \DateTimeImmutable()));

        if ($flush) {
            $this->em->flush();
        }
    }
}
