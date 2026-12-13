<?php

namespace App\Security\Voter;

use App\Entity\Booking;
use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Droits sur une reservation :
 *  - BOOKING_PASSENGER : c'est MA reservation (la voir, l'annuler) ;
 *  - BOOKING_DRIVER    : c'est une reservation sur MON trajet (accepter, refuser, retirer le passager) ;
 *  - BOOKING_REVIEW    : j'ai participe a ce trajet (passager ou conducteur) et je peux laisser un avis.
 *
 * Utilisation : #[IsGranted(BookingVoter::DRIVER, subject: 'booking')]
 *
 * @extends Voter<string, Booking>
 */
final class BookingVoter extends Voter
{
    public const string PASSENGER = 'BOOKING_PASSENGER';
    public const string DRIVER    = 'BOOKING_DRIVER';
    public const string REVIEW    = 'BOOKING_REVIEW';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return in_array($attribute, [self::PASSENGER, self::DRIVER, self::REVIEW], true) && $subject instanceof Booking;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();
        $trip = $subject->getTrip();
        if (!$user instanceof User || $trip === null || $trip->getDeletedAt() !== null) {
            return false;
        }

        $isPassenger = $subject->getPassenger()?->getId() === $user->getId();
        $isDriver    = $trip->getDriver()?->getId() === $user->getId();

        return match ($attribute) {
            self::PASSENGER => $isPassenger,
            self::DRIVER    => $isDriver,
            self::REVIEW    => $isPassenger || $isDriver,
            default         => false,
        };
    }
}
