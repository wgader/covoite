<?php

namespace App\Security\Voter;

use App\Entity\User;
use App\Repository\BookingRepository;
use App\Repository\MessageRepository;
use App\Repository\TripRepository;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Droits d'un utilisateur connecte sur un AUTRE membre (le sujet) :
 *  - USER_EDIT    : modifier ce profil = c'est le mien ;
 *  - USER_CONTACT : lui ecrire. Pas question d'ecrire a n'importe qui en changeant l'id dans l'URL :
 *                   il faut deja une conversation avec lui, OU un trajet en commun (reservation),
 *                   OU qu'il propose un trajet a venir (on contacte le conducteur depuis l'annonce).
 *
 * @extends Voter<string, User>
 */
final class UserVoter extends Voter
{
    public const string EDIT    = 'USER_EDIT';
    public const string CONTACT = 'USER_CONTACT';

    public function __construct(
        private readonly MessageRepository $messages,
        private readonly BookingRepository $bookings,
        private readonly TripRepository $trips,
    ) {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return in_array($attribute, [self::EDIT, self::CONTACT], true) && $subject instanceof User;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $me = $token->getUser();
        if (!$me instanceof User) {
            return false;
        }
        $isMe = $me->getId() === $subject->getId();

        if ($attribute === self::EDIT) {
            return $isMe;
        }

        // CONTACT : jamais soi-meme, ni un compte supprime ou suspendu
        if ($isMe || $subject->getDeletedAt() !== null || $subject->getSuspendedAt() !== null) {
            return false;
        }

        return $this->messages->findConversationBetween($me, $subject) instanceof \App\Entity\Conversation
            || $this->bookings->existsBetween($me, $subject)
            || $this->trips->hasUpcomingTripsBy($subject);
    }
}
