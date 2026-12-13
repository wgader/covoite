<?php

namespace App\Service;

use App\Entity\Trip;
use App\Entity\User;
use App\Enum\BookingStatus;
use App\Enum\CancelledBy;
use App\Enum\NotificationType;
use App\Enum\TripStatus;
use App\Repository\TripRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Regles metier d'un trajet : publication, modification, annulation.
 * Les controleurs ne font que verifier les droits, lire le formulaire et afficher le resultat.
 */
final readonly class TripManager
{
    public function __construct(
        private EntityManagerInterface $em,
        private TripRepository $trips,
        private NotificationService $notifier,
    ) {
    }

    /** Nouveau trajet pre-rempli pour l'assistant : vehicule par defaut + 3 places. */
    public function prepare(User $driver): Trip
    {
        $trip = new Trip()->setDriver($driver)->setAvailableSeats(3);

        foreach ($driver->getVehicles() as $vehicle) {
            if ($vehicle->isDefault()) {
                $trip->setVehicle($vehicle);
                $trip->setAvailableSeats(min(3, max(1, (int) $vehicle->getSeats() - 1)));
                break;
            }
        }

        return $trip;
    }

    /**
     * Regles verifiees cote serveur (le JavaScript de l'assistant peut etre contourne).
     * Renvoie le message d'erreur a afficher, ou null si tout va bien.
     */
    public function check(Trip $trip): ?string
    {
        $now = new \DateTimeImmutable();
        $at  = $trip->getDepartureAt();

        if (!$at instanceof \DateTimeImmutable || $at <= $now->modify('+15 minutes')) {
            return 'Le depart doit etre au moins 15 minutes dans le futur.';
        }
        if ($at > $now->modify('+1 year')) {
            return 'Vous ne pouvez pas publier un trajet a plus d\'un an.';
        }

        // Depart et arrivee au meme endroit
        $same = static fn (?string $a, ?string $b): bool => mb_strtolower(trim((string) $a)) === mb_strtolower(trim((string) $b));
        if ($same($trip->getDepartureCity(), $trip->getArrivalCity()) && $same($trip->getDepartureAddress(), $trip->getArrivalAddress())) {
            return 'Le point de depart et le point d\'arrivee sont identiques.';
        }
        if ($trip->getDepartureLat() !== null && $trip->getDepartureLng() !== null && $trip->getArrivalLat() !== null && $trip->getArrivalLng() !== null) {
            $km = GeoDistance::km((float) $trip->getDepartureLat(), (float) $trip->getDepartureLng(), (float) $trip->getArrivalLat(), (float) $trip->getArrivalLng());
            if ($km < 1) {
                return 'Le depart et l\'arrivee sont a moins d\'1 km : ce n\'est pas un covoiturage.';
            }
        }

        // Annonce en double ou trajets qui se chevauchent (meme conducteur, a moins de 2 h d'ecart)
        $overlap = $trip->getDriver() instanceof \App\Entity\User ? $this->trips->findOverlapping($trip->getDriver(), $at, $trip->getId()) : [];
        if ($overlap !== []) {
            $other = $overlap[0];
            $isCopy = $same($other->getDepartureCity(), $trip->getDepartureCity()) && $same($other->getArrivalCity(), $trip->getArrivalCity());

            return ($isCopy ? 'Vous avez deja publie ce trajet' : 'Vous avez deja un trajet a cette heure-la')
                . ' (' . $other->getDepartureCity() . ' → ' . $other->getArrivalCity()
                . ', le ' . $other->getDepartureAt()?->format('d/m') . ' a ' . $other->getDepartureAt()?->format('H\hi') . ').'
                . ' Laissez au moins 2 h entre deux departs, ou modifiez l\'annonce existante.';
        }

        return null;
    }

    public function publish(Trip $trip): void
    {
        $trip->setStatus(TripStatus::Active);
        $this->capSeatsToVehicle($trip);

        $this->em->persist($trip);
        $this->em->flush();
    }

    /** availableSeats = places restantes : on ne touche pas aux places deja confirmees. */
    public function update(Trip $trip): void
    {
        $this->capSeatsToVehicle($trip);
        $trip->setStatus($trip->getAvailableSeats() > 0 ? TripStatus::Active : TripStatus::Full);

        $this->em->flush();
    }

    /** Le conducteur annule : toutes les reservations sont annulees et les passagers prevenus. */
    public function cancel(Trip $trip): void
    {
        $trip->setStatus(TripStatus::Cancelled);
        $driver = $trip->getDriver();

        foreach ($trip->getBookings() as $booking) {
            if (!in_array($booking->getStatus(), [BookingStatus::Pending, BookingStatus::Confirmed], true)) {
                continue;
            }
            $booking->setStatus(BookingStatus::Cancelled);
            $booking->setCancelledBy(CancelledBy::Driver);
            $booking->setCancelledAt(new \DateTimeImmutable());

            $this->notifier->notify($booking->getPassenger(), NotificationType::TripCancelled,
                $driver?->getFirstName() . ' a annule le trajet ' . $trip->getRouteLabel() . '. Cherchez un autre trajet sur Covoite.',
                'app_ride_passenger', ['id' => $booking->getId()]);
        }

        $driver?->setTripsCancelled(($driver->getTripsCancelled() ?? 0) + 1);

        $this->em->flush();
    }

    /**
     * Places restantes + places deja confirmees <= places du vehicule moins le conducteur.
     * (Sans ca, un conducteur avec 2 passagers confirmes dans une 5 places pourrait remettre 4 places en ligne.)
     */
    private function capSeatsToVehicle(Trip $trip): void
    {
        $vehicle = $trip->getVehicle();
        if (!$vehicle instanceof \App\Entity\Vehicle) {
            return;
        }

        $max = max(0, $vehicle->getSeats() - 1 - $trip->getConfirmedSeats());
        if ($trip->getAvailableSeats() > $max) {
            $trip->setAvailableSeats($max);
        }
    }
}
