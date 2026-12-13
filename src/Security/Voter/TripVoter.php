<?php

namespace App\Security\Voter;

use App\Entity\Trip;
use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Qui a le droit de gerer un trajet (le modifier, l'annuler, le terminer, voir son "plan de route") ?
 * Uniquement son conducteur, et seulement si le trajet n'a pas ete supprime.
 *
 * Utilisation dans un controleur : #[IsGranted(TripVoter::MANAGE, subject: 'trip')]
 *
 * @extends Voter<string, Trip>
 */
final class TripVoter extends Voter
{
    public const string MANAGE = 'TRIP_MANAGE';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return $attribute === self::MANAGE && $subject instanceof Trip;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();
        if (!$user instanceof User) {
            return false;
        }

        return $subject->getDeletedAt() === null
            && $subject->getDriver()?->getId() === $user->getId();
    }
}
