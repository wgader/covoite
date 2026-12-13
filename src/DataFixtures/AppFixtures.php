<?php

namespace App\DataFixtures;

use App\Entity\Booking;
use App\Entity\Review;
use App\Entity\Trip;
use App\Entity\User;
use App\Entity\Vehicle;
use App\Enum\BookingStatus;
use App\Enum\LuggageSize;
use App\Enum\MusicGenre;
use App\Enum\ReviewType;
use App\Enum\TripStatus;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Donnees de demonstration :  docker compose exec php bin/console doctrine:fixtures:load -n
 *
 * Tous les comptes ont le mot de passe : Covoite2026!
 *   admin@covoite.fr   -> administrateur (back-office /admin)
 *   pierre@exemple.fr, sophie@exemple.fr, lucas@exemple.fr, emma@exemple.fr -> membres
 *
 * Les trajets ont de vraies coordonnees GPS (carte, recherche par rayon) et sont dates
 * par rapport a aujourd'hui : ils restent "a venir" quel que soit le jour du chargement.
 */
class AppFixtures extends Fixture
{
    public const PASSWORD = 'Covoite2026!';

    // Points de rendez-vous : [ville, adresse, code postal, latitude, longitude]
    private const array PLACES = [
        'angouleme' => ['Angoulême', 'Gare d\'Angoulême, Place de la Gare', '16000', '45.6534000', '0.1650000'],
        'limoges'   => ['Limoges', 'Gare des Bénédictins, Place Maison-Dieu', '87000', '45.8366000', '1.2675000'],
        'bordeaux'  => ['Bordeaux', 'Gare Saint-Jean, Rue Charles Domercq', '33800', '44.8256000', '-0.5562000'],
        'poitiers'  => ['Poitiers', 'Gare de Poitiers, Boulevard du Grand Cerf', '86000', '46.5822000', '0.3334000'],
        'cognac'    => ['Cognac', 'Place François 1er', '16100', '45.6954000', '-0.3289000'],
        'perigueux' => ['Périgueux', 'Gare de Périgueux, Rue Denis Papin', '24000', '45.1871000', '0.7072000'],
        'larochelle'=> ['La Rochelle', 'Vieux-Port, Quai Duperré', '17000', '46.1567000', '-1.1527000'],
        'paris'     => ['Paris', 'Gare Montparnasse, Place Raoul Dautry', '75015', '48.8410000', '2.3200000'],
        'toulouse'  => ['Toulouse', 'Gare Matabiau, Boulevard Pierre Semard', '31500', '43.6113000', '1.4536000'],
        'soyaux'    => ['Soyaux', 'Parking E.Leclerc, Avenue du Général de Gaulle', '16800', '45.6420000', '0.1970000'],
    ];

    public function __construct(
        private readonly UserPasswordHasherInterface $hasher,
    ) {
    }

    public function load(ObjectManager $manager): void
    {
        // ── Comptes ────────────────────────────────────────────────────
        $admin  = $this->user($manager, 'admin@covoite.fr', 'Wahel', 'Admin', '1999-04-16', ['ROLE_ADMIN']);
        $pierre = $this->user($manager, 'pierre@exemple.fr', 'Pierre', 'Martin', '1995-03-14', bio: 'Commercial, je fais souvent Angoulême - Bordeaux en semaine.', music: MusicGenre::Rock, phone: '06 12 34 56 78');
        $sophie = $this->user($manager, 'sophie@exemple.fr', 'Sophie', 'Dubois', '1998-07-22', bio: 'Étudiante à Limoges, je rentre à Angoulême le week-end.', music: MusicGenre::Pop, pets: true);
        $lucas  = $this->user($manager, 'lucas@exemple.fr', 'Lucas', 'Bernard', '1997-11-05', bio: 'Développeur, conduite calme, café offert.', music: MusicGenre::Electro);
        $emma   = $this->user($manager, 'emma@exemple.fr', 'Emma', 'Petit', '2001-01-30', bio: 'Je voyage surtout en passagère, toujours à l\'heure !', music: MusicGenre::Any);
        unset($admin);

        // ── Vehicules ──────────────────────────────────────────────────
        $v1 = $this->vehicle($manager, $pierre, 'Peugeot', '308', 'Gris', 5, LuggageSize::Medium, ac: true);
        $v2 = $this->vehicle($manager, $sophie, 'Renault', 'Clio', 'Blanc', 5, LuggageSize::Small, usb: true);
        $v3 = $this->vehicle($manager, $lucas, 'Tesla', 'Model 3', 'Noir', 5, LuggageSize::Large, ac: true, usb: true, electric: true);

        // ── Trajets a venir ────────────────────────────────────────────
        $t1 = $this->trip($manager, $pierre, $v1, 'angouleme', 'bordeaux', '+1 day 07:30', '14.00', 3, 'Départ côté parking de la gare. Pause café à Barbezieux.');
        $this->trip($manager, $sophie, $v2, 'limoges', 'angouleme', '+2 days 17:30', '11.00', 3, 'Retour du vendredi soir, petits bagages seulement.', LuggageSize::Small);
        $t3 = $this->trip($manager, $lucas, $v3, 'angouleme', 'paris', '+3 days 08:00', '35.00', 2, 'Voiture électrique, une recharge prévue vers Tours.');
        $this->trip($manager, $pierre, $v1, 'soyaux', 'poitiers', '+4 days 09:15', '12.00', 3);
        $this->trip($manager, $sophie, $v2, 'angouleme', 'limoges', '+5 days 18:00', '11.00', 3);
        $this->trip($manager, $lucas, $v3, 'bordeaux', 'toulouse', '+6 days 10:00', '22.00', 3, null, LuggageSize::Large, highway: false);
        $this->trip($manager, $pierre, $v1, 'cognac', 'larochelle', '+7 days 14:00', '10.00', 2);
        $this->trip($manager, $lucas, $v3, 'perigueux', 'bordeaux', '+8 days 07:45', '13.00', 3);

        // Reservations sur les trajets a venir : une acceptee, une en attente
        $this->booking($manager, $t1, $emma, 1, BookingStatus::Confirmed, 'Bonjour ! J\'aurai juste un sac à dos.');
        $this->booking($manager, $t3, $sophie, 1, BookingStatus::Pending, 'Est-ce que je peux vous retrouver devant la gare ?');

        // ── Un trajet deja fait, avec avis croises ─────────────────────
        $past = $this->trip($manager, $sophie, $v2, 'angouleme', 'limoges', '-6 days 08:00', '11.00', 3);
        $past->setStatus(TripStatus::Completed);
        $sophie->setTripsCompleted(1);
        $done = $this->booking($manager, $past, $emma, 1, BookingStatus::Completed);
        $this->review($manager, $done, $emma, $sophie, ReviewType::Driver, 5, 'Trajet parfait, Sophie est super ponctuelle et sympa.');
        $this->review($manager, $done, $sophie, $emma, ReviewType::Passenger, 5, 'Passagère très agréable, je recommande !');

        $manager->flush();
    }

    /**
     * @param list<string> $roles
     */
    private function user(ObjectManager $manager, string $email, string $first, string $last, string $birth, array $roles = ['ROLE_USER'], ?string $bio = null, ?MusicGenre $music = null, ?string $phone = null, bool $pets = false): User
    {
        $user = new User()
            ->setEmail($email)
            ->setFirstName($first)
            ->setLastName($last)
            ->setDateOfBirth(new \DateTime($birth))
            ->setRoles($roles)
            ->setBio($bio)
            ->setMusicGenre($music)
            ->setPhone($phone)
            ->setPetsAllowed($pets)
            ->setCguAcceptedAt(new \DateTimeImmutable('-1 month'))
            ->setVerifiedAt(new \DateTimeImmutable('-1 month'));
        $user->setPassword($this->hasher->hashPassword($user, self::PASSWORD));
        $manager->persist($user);

        return $user;
    }

    private function vehicle(ObjectManager $manager, User $owner, string $brand, string $model, string $color, int $seats, LuggageSize $trunk, bool $ac = false, bool $usb = false, bool $electric = false): Vehicle
    {
        $vehicle = new Vehicle()
            ->setOwner($owner)
            ->setBrand($brand)
            ->setModel($model)
            ->setColor($color)
            ->setSeats($seats)
            ->setTrunkSize($trunk)
            ->setHasAc($ac)
            ->setHasUsb($usb)
            ->setIsElectric($electric)
            ->setIsDefault(true);
        $manager->persist($vehicle);

        return $vehicle;
    }

    private function trip(ObjectManager $manager, User $driver, Vehicle $vehicle, string $from, string $to, string $when, string $price, int $seats, ?string $bio = null, LuggageSize $luggage = LuggageSize::Medium, bool $highway = true): Trip
    {
        [$fromCity, $fromAddress, $fromZip, $fromLat, $fromLng] = self::PLACES[$from];
        [$toCity, $toAddress, $toZip, $toLat, $toLng]           = self::PLACES[$to];

        $trip = new Trip()
            ->setDriver($driver)
            ->setVehicle($vehicle)
            ->setDepartureCity($fromCity)
            ->setDepartureAddress($fromAddress . ', ' . $fromZip . ' ' . $fromCity)
            ->setDeparturePostalCode($fromZip)
            ->setDepartureLat($fromLat)
            ->setDepartureLng($fromLng)
            ->setArrivalCity($toCity)
            ->setArrivalAddress($toAddress . ', ' . $toZip . ' ' . $toCity)
            ->setArrivalPostalCode($toZip)
            ->setArrivalLat($toLat)
            ->setArrivalLng($toLng)
            ->setDepartureAt(new \DateTimeImmutable($when))
            ->setPrice($price)
            ->setAvailableSeats($seats)
            ->setLuggageAllowed($luggage)
            ->setAvoidHighway(!$highway)
            ->setBio($bio)
            ->setStatus(TripStatus::Active);
        $manager->persist($trip);

        return $trip;
    }

    private function booking(ObjectManager $manager, Trip $trip, User $passenger, int $seats, BookingStatus $status, ?string $message = null): Booking
    {
        $amount = round((float) $trip->getPrice() * $seats, 2);
        $fee    = round($amount * 0.10, 2);

        $booking = new Booking()
            ->setTrip($trip)
            ->setPassenger($passenger)
            ->setSeats($seats)
            ->setAmount(number_format($amount, 2, '.', ''))
            ->setPlatformFee(number_format($fee, 2, '.', ''))
            ->setDriverEarns(number_format($amount - $fee, 2, '.', ''))
            ->setStatus($status)
            ->setMessage($message)
            ->setCreatedAt(new \DateTimeImmutable('-2 days'));
        $manager->persist($booking);

        // Une place acceptee n'est plus disponible
        if (in_array($status, [BookingStatus::Confirmed, BookingStatus::Completed], true)) {
            $trip->setAvailableSeats($trip->getAvailableSeats() - $seats);
        }

        return $booking;
    }

    private function review(ObjectManager $manager, Booking $booking, User $author, User $target, ReviewType $type, int $rating, string $comment): void
    {
        $review = new Review()
            ->setBooking($booking)
            ->setAuthor($author)
            ->setTarget($target)
            ->setType($type)
            ->setRating($rating)
            ->setComment($comment)
            ->setIsAutomatic(false)
            ->setCreatedAt(new \DateTimeImmutable('-5 days'));
        $manager->persist($review);
    }
}
