<?php

namespace App\Model;

use App\Service\PlaceSearch;
use Symfony\Component\HttpFoundation\InputBag;

/**
 * Criteres de la recherche de trajets, lus dans l'URL (/trajets?from=...&to=...) par TripSearch::fromQuery().
 *
 * Tout ce qui vient de l'URL peut avoir ete modifie a la main : les methodes ci-dessous
 * nettoient et bornent chaque valeur avant qu'elle serve a la requete SQL.
 */
final class TripSearch
{
    /** Rayons proposes sur la page de resultats (km) */
    public const array RADII = [5, 10, 20, 30, 50];
    public const array SORTS = ['depart', 'prix', 'proche'];

    public function __construct(
        public string $from = '',
        public string $to = '',
        public string $date = '',
        public string $seats = '1',
        public string $tri = 'depart',
        // Remplis quand l'utilisateur choisit un lieu dans les suggestions (adresse, magasin, gare...)
        public string $fromCity = '',
        public string $fromLat = '',
        public string $fromLng = '',
        public string $toCity = '',
        public string $toLat = '',
        public string $toLng = '',
        // Rayon autour du depart / de l'arrivee choisis (en km)
        public string $rayon = '20',
    ) {
        [$this->from, $this->to, $this->fromCity, $this->toCity] = array_map(PlaceSearch::clean(...), [$from, $to, $fromCity, $toCity]);
        [$this->fromLat, $this->fromLng, $this->toLat, $this->toLng] = array_map(
            static fn (string $c): string => is_numeric($c) && abs((float) $c) <= 180 ? $c : '',
            [$fromLat, $fromLng, $toLat, $toLng],
        );
        $this->date = preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1 ? $date : '';
    }

    /** @param InputBag<string> $query */
    public static function fromQuery(InputBag $query): self
    {
        $get = static fn (string $key, string $default = ''): string => is_string($v = $query->all()[$key] ?? $default) ? $v : $default;

        return new self(
            from: $get('from'), to: $get('to'), date: $get('date'), seats: $get('seats', '1'), tri: $get('tri', 'depart'),
            fromCity: $get('fromCity'), fromLat: $get('fromLat'), fromLng: $get('fromLng'),
            toCity: $get('toCity'), toLat: $get('toLat'), toLng: $get('toLng'),
            rayon: $get('rayon', '20'),
        );
    }

    public function seats(): int
    {
        return min(8, max(1, (int) $this->seats));
    }

    public function radius(): int
    {
        return in_array((int) $this->rayon, self::RADII, true) ? (int) $this->rayon : 20;
    }

    /** Lieu choisi dans la liste -> on cherche sur sa ville ("Leclerc Corgnac" -> "Limoges"), sinon sur le texte tape. */
    public function fromText(): string
    {
        return trim($this->fromCity) !== '' ? trim($this->fromCity) : trim($this->from);
    }

    public function toText(): string
    {
        return trim($this->toCity) !== '' ? trim($this->toCity) : trim($this->to);
    }

    /** @return array{0: float, 1: float}|null [latitude, longitude] du depart choisi */
    public function fromPoint(): ?array
    {
        return $this->fromLat !== '' && $this->fromLng !== '' ? [(float) $this->fromLat, (float) $this->fromLng] : null;
    }

    /** @return array{0: float, 1: float}|null */
    public function toPoint(): ?array
    {
        return $this->toLat !== '' && $this->toLng !== '' ? [(float) $this->toLat, (float) $this->toLng] : null;
    }

    public function hasPoint(): bool
    {
        return $this->fromPoint() !== null || $this->toPoint() !== null;
    }

    /** "Le plus proche" n'a de sens que si on connait un point GPS. */
    public function sort(): string
    {
        $sort = in_array($this->tri, self::SORTS, true) ? $this->tri : 'depart';

        return $sort === 'proche' && !$this->hasPoint() ? 'depart' : $sort;
    }

    /**
     * Le lieu choisi, garde pour les liens de tri et la barre de recherche (sans les valeurs vides). @return array<string, string>
     *
     * @return array<string, string>
     */
    public function place(): array
    {
        return array_filter([
            'fromCity' => $this->fromCity, 'fromLat' => $this->fromLat, 'fromLng' => $this->fromLng,
            'toCity'   => $this->toCity,   'toLat'   => $this->toLat,   'toLng'   => $this->toLng,
        ], static fn (string $v): bool => $v !== '');
    }
}
