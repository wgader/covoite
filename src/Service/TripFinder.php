<?php

namespace App\Service;

use App\Entity\Trip;
use App\Model\TripSearch;
use App\Repository\TripRepository;

/**
 * Recherche de trajets (page /trajets).
 *
 * 1. La base renvoie les trajets dans un CARRE autour des points choisis (rapide, voir TripRepository::search()) ;
 * 2. ici on calcule la vraie distance et on ne garde que le CERCLE (le rayon choisi) ;
 * 3. tri "Le plus proche" : depart + arrivee les plus proches de ce que je cherche, puis le plus tot.
 */
final readonly class TripFinder
{
    public function __construct(private TripRepository $trips)
    {
    }

    /**
     * @return array{trips: list<Trip>, distances: array<int, array{from: ?float, to: ?float}>}
     */
    public function find(TripSearch $search): array
    {
        $fromPoint = $search->fromPoint();
        $toPoint   = $search->toPoint();
        $radius    = $search->radius();

        $found = $this->trips->search(
            $search->fromText(),
            $search->toText(),
            $search->date,
            $search->seats(),
            $search->sort() === 'prix' ? 'prix' : 'depart',
            $fromPoint,
            $toPoint,
            $radius,
        );

        $trips     = [];
        $distances = [];
        foreach ($found as $trip) {
            $d = [
                'from' => $this->kmFrom($fromPoint, $trip->getDepartureLat(), $trip->getDepartureLng()),
                'to'   => $this->kmFrom($toPoint, $trip->getArrivalLat(), $trip->getArrivalLng()),
            ];
            if (($d['from'] ?? 0) > $radius || ($d['to'] ?? 0) > $radius) {
                continue;
            }
            $trips[]                     = $trip;
            $distances[(int) $trip->getId()] = $d;
        }

        if ($search->sort() === 'proche') {
            $total = static fn (Trip $t): float => ($distances[$t->getId()]['from'] ?? 0) + ($distances[$t->getId()]['to'] ?? 0);
            usort($trips, static fn (Trip $a, Trip $b): int => [$total($a), $a->getDepartureAt()] <=> [$total($b), $b->getDepartureAt()]);
        }

        return ['trips' => $trips, 'distances' => $distances];
    }

    /**
     * Distance (km) entre le point cherche et un point du trajet, ou null si l'un des deux est inconnu.
     *
     * @param array{0: float, 1: float}|null $point
     */
    private function kmFrom(?array $point, ?string $lat, ?string $lng): ?float
    {
        if ($point === null || $lat === null || $lng === null) {
            return null;
        }

        return round(GeoDistance::km($point[0], $point[1], (float) $lat, (float) $lng), 1);
    }
}
