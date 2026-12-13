<?php

namespace App\Service;

use App\Entity\Booking;
use App\Entity\Trip;
use App\Entity\User;
use App\Enum\BookingStatus;
use App\Enum\CancelledBy;
use App\Enum\NotificationType;
use App\Enum\TripStatus;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Regles metier d'une reservation : demande, acceptation, refus, annulation.
 * Chaque methode renvoie null si tout s'est bien passe, sinon le message d'erreur a afficher.
 * Les droits (qui peut faire quoi) sont verifies AVANT, dans les controleurs (BookingVoter).
 */
final readonly class BookingManager
{
    /** Commission de la plateforme */
    private const float FEE_RATE = 0.10;

    public function __construct(
        private EntityManagerInterface $em,
        private NotificationService $notifier,
    ) {
    }

    /** Pourquoi ce membre ne peut pas reserver ce trajet (ou null s'il peut). */
    public function cannotBook(Trip $trip, User $passenger): ?string
    {
        if ($trip->getDriver()?->getId() === $passenger->getId()) {
            return 'Vous ne pouvez pas reserver votre propre trajet.';
        }
        if ($trip->getStatus() !== TripStatus::Active || $trip->getDeletedAt() instanceof \DateTimeImmutable || !$trip->isUpcoming()) {
            return 'Ce trajet n\'est plus disponible a la reservation.';
        }
        if ($trip->getAvailableSeats() < 1) {
            return 'Il n\'y a plus de place sur ce trajet.';
        }

        return null;
    }

    /**
     * Reservation de ce passager sur ce trajet, s'il en a une dans l'un des statuts demandes
     * (par defaut : en cours = en attente ou confirmee).
     *
     * @param BookingStatus[] $statuses
     */
    public function bookingOf(Trip $trip, User $passenger, array $statuses = [BookingStatus::Pending, BookingStatus::Confirmed]): ?Booking
    {
        foreach ($trip->getBookings() as $booking) {
            if ($booking->getPassenger()?->getId() === $passenger->getId()
                && in_array($booking->getStatus(), $statuses, true)) {
                return $booking;
            }
        }

        return null;
    }

    /** Le passager demande des places : la reservation est creee "en attente" et le conducteur prevenu. */
    public function request(Trip $trip, User $passenger, int $seats, ?string $message): Booking|string
    {
        // Le trajet a pu se remplir pendant que la page etait ouverte
        $this->em->refresh($trip);
        if ($seats > $trip->getAvailableSeats() || $trip->getStatus() !== TripStatus::Active) {
            return 'Il ne reste plus assez de places sur ce trajet.';
        }

        $amount = round((float) $trip->getPrice() * $seats, 2);
        $fee    = round($amount * self::FEE_RATE, 2);

        $booking = new Booking()
            ->setTrip($trip)
            ->setPassenger($passenger)
            ->setSeats($seats)
            ->setAmount((string) $amount)
            ->setPlatformFee((string) $fee)
            ->setDriverEarns((string) round($amount - $fee, 2))
            ->setStatus(BookingStatus::Pending)
            ->setMessage($message)
            ->setCreatedAt(new \DateTimeImmutable());
        $this->em->persist($booking);

        $this->notifier->notify($trip->getDriver(), NotificationType::BookingRequested,
            $passenger->getFirstName() . ' demande ' . $seats . ' place' . ($seats > 1 ? 's' : '') . ' pour votre trajet '
            . $trip->getRouteLabel() . '. Acceptez ou refusez sa demande.',
            'app_ride_driver', ['id' => $trip->getId()]);

        $this->em->flush();

        return $booking;
    }

    /**
     * Le conducteur accepte une demande.
     * Transaction + verrou sur le trajet : si deux demandes sont acceptees au meme moment
     * (deux onglets, double clic), la 2e attend la 1re et relit le VRAI nombre de places.
     */
    public function confirm(Booking $booking): ?string
    {
        $trip = $booking->getTrip();
        if ($booking->getStatus() !== BookingStatus::Pending || !$trip->isUpcoming()) {
            return 'Cette demande ne peut plus etre acceptee.';
        }

        $accepted = $this->em->wrapInTransaction(function () use ($trip, $booking): bool {
            $this->em->refresh($trip, LockMode::PESSIMISTIC_WRITE);
            $this->em->refresh($booking);

            if ($booking->getStatus() !== BookingStatus::Pending || $booking->getSeats() > $trip->getAvailableSeats()) {
                return false;
            }

            $booking->setStatus(BookingStatus::Confirmed);
            $trip->setAvailableSeats($trip->getAvailableSeats() - $booking->getSeats());
            if ($trip->getAvailableSeats() === 0) {
                $trip->setStatus(TripStatus::Full);
            }

            return true; // wrapInTransaction() fait le flush et le commit
        });

        if (!$accepted) {
            return 'Il ne reste pas assez de places pour accepter cette demande.';
        }

        $this->notifier->notify($booking->getPassenger(), NotificationType::BookingConfirmed,
            $trip->getDriver()?->getFirstName() . ' a accepte votre demande pour ' . $trip->getRouteLabel() . '. Bon voyage !',
            'app_ride_passenger', ['id' => $booking->getId()]);
        $this->em->flush();

        return null;
    }

    public function refuse(Booking $booking): ?string
    {
        if ($booking->getStatus() !== BookingStatus::Pending) {
            return 'Cette demande a deja ete traitee.';
        }

        $this->markCancelled($booking, CancelledBy::Driver, null);

        $trip = $booking->getTrip();
        $this->notifier->notify($booking->getPassenger(), NotificationType::BookingRefused,
            $trip->getDriver()?->getFirstName() . ' ne peut pas vous prendre pour ' . $trip->getRouteLabel() . '. D\'autres trajets vous attendent sur Covoite.',
            'app_ride_passenger', ['id' => $booking->getId()]);
        $this->em->flush();

        return null;
    }

    /** Le passager annule sa reservation (avant le depart). */
    public function cancelByPassenger(Booking $booking, ?string $reason): ?string
    {
        if (!in_array($booking->getStatus(), [BookingStatus::Pending, BookingStatus::Confirmed], true) || !$booking->getTrip()->isUpcoming()) {
            return 'Cette reservation ne peut plus etre annulee.';
        }

        $this->markCancelled($booking, CancelledBy::Passenger, $reason);

        $trip = $booking->getTrip();
        $this->notifier->notify($trip->getDriver(), NotificationType::BookingCancelled,
            $booking->getPassenger()?->getFirstName() . ' a annule sa reservation pour ' . $trip->getRouteLabel() . '.'
            . ($reason !== null ? ' Motif : « ' . $reason . ' »' : ''),
            'app_ride_driver', ['id' => $trip->getId()]);
        $this->em->flush();

        return null;
    }

    /** Le conducteur retire un passager confirme (avant le depart). */
    public function removePassenger(Booking $booking, ?string $reason): ?string
    {
        if ($booking->getStatus() !== BookingStatus::Confirmed || !$booking->getTrip()->isUpcoming()) {
            return 'Ce passager ne peut plus etre retire.';
        }

        $this->markCancelled($booking, CancelledBy::Driver, $reason);

        $trip = $booking->getTrip();
        $this->notifier->notify($booking->getPassenger(), NotificationType::PassengerRemoved,
            $trip->getDriver()?->getFirstName() . ' vous a retire du trajet ' . $trip->getRouteLabel() . '.'
            . ($reason !== null ? ' Motif : « ' . $reason . ' »' : ''),
            'app_ride_passenger', ['id' => $booking->getId()]);
        $this->em->flush();

        return null;
    }

    /** Annule la reservation et rend ses places si elle etait confirmee (le trajet complet se rouvre). */
    private function markCancelled(Booking $booking, CancelledBy $by, ?string $reason): void
    {
        if ($booking->getStatus() === BookingStatus::Confirmed) {
            $trip = $booking->getTrip();
            $trip->setAvailableSeats($trip->getAvailableSeats() + $booking->getSeats());
            if ($trip->getStatus() === TripStatus::Full) {
                $trip->setStatus(TripStatus::Active);
            }
        }

        $booking->setStatus(BookingStatus::Cancelled);
        $booking->setCancelledBy($by);
        $booking->setCancelledAt(new \DateTimeImmutable());
        $booking->setCancelledReason($reason);
    }
}
