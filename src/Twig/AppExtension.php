<?php

namespace App\Twig;

use App\Enum\LuggageSize;
use App\Enum\MusicGenre;
use App\Entity\User;
use App\Repository\MessageRepository;
use App\Repository\NotificationRepository;
use App\Service\AvatarUploader;
use App\Service\LivePublisher;
use Symfony\Component\Asset\Packages;
use Symfony\Bundle\SecurityBundle\Security;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;
use Twig\TwigFunction;

final class AppExtension extends AbstractExtension
{
    private const array DAYS_SHORT   = ['dim.', 'lun.', 'mar.', 'mer.', 'jeu.', 'ven.', 'sam.'];
    private const array DAYS_LONG    = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];
    private const array MONTHS_SHORT = ['janv.', 'fevr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'aout', 'sept.', 'oct.', 'nov.', 'dec.'];
    private const array MONTHS_LONG  = ['janvier', 'fevrier', 'mars', 'avril', 'mai', 'juin', 'juillet', 'aout', 'septembre', 'octobre', 'novembre', 'decembre'];

    public function __construct(
        private readonly MessageRepository $messageRepo,
        private readonly NotificationRepository $notificationRepo,
        private readonly Security $security,
        private readonly Packages $assets,
    ) {}

    public function getFunctions(): array
    {
        return [
            new TwigFunction('unread_messages_count', $this->getUnreadCount(...)),
            new TwigFunction('unread_notifications_count', $this->getUnreadNotificationsCount(...)),
            // Sujet Mercure prive de l'utilisateur connecte (evenements en direct)
            new TwigFunction('live_topic', fn (User $user): string => LivePublisher::topicFor($user)),
            new TwigFunction('avatar_url', $this->avatarUrl(...)),
        ];
    }

    public function getFilters(): array
    {
        return [
            // {{ trip.departureAt|date_fr }}          -> "lun. 19 oct."
            // {{ trip.departureAt|date_fr('long') }}  -> "lundi 19 octobre"
            new TwigFilter('date_fr', $this->formatDateFr(...)),
            // {{ trip.luggageAllowed|luggage_label }} -> "Bagage moyen"
            new TwigFilter('luggage_label', $this->luggageLabel(...)),
            // {{ user.musicGenre|music_label }}       -> "Rap"
            new TwigFilter('music_label', $this->musicLabel(...)),
        ];
    }

    /** URL publique de la photo de profil (via asset()), ou null si le membre n'en a pas. */
    public function avatarUrl(?User $user): ?string
    {
        $file = $user?->getAvatar();

        return $file !== null && $file !== '' ? $this->assets->getUrl(AvatarUploader::PUBLIC_DIR . $file) : null;
    }

    public function getUnreadCount(): int
    {
        $user = $this->security->getUser();

        return $user instanceof User ? $this->messageRepo->countUnreadFor($user) : 0;
    }

    public function getUnreadNotificationsCount(): int
    {
        $user = $this->security->getUser();

        return $user instanceof User ? $this->notificationRepo->countUnread($user) : 0;
    }

    public function formatDateFr(?\DateTimeInterface $date, string $format = 'short'): string
    {
        if (!$date instanceof \DateTimeInterface) {
            return '';
        }

        $dayIndex   = (int) $date->format('w');      // 0 = dimanche
        $monthIndex = (int) $date->format('n') - 1;  // 0 = janvier
        $day        = $date->format('j');

        if ($format === 'long') {
            return self::DAYS_LONG[$dayIndex] . ' ' . $day . ' ' . self::MONTHS_LONG[$monthIndex];
        }

        if ($format === 'long_year') {
            return self::DAYS_LONG[$dayIndex] . ' ' . $day . ' ' . self::MONTHS_LONG[$monthIndex] . ' ' . $date->format('Y');
        }

        return self::DAYS_SHORT[$dayIndex] . ' ' . $day . ' ' . self::MONTHS_SHORT[$monthIndex];
    }

    public function luggageLabel(?LuggageSize $size): string
    {
        return match ($size) {
            LuggageSize::None   => 'Pas de bagage',
            LuggageSize::Small  => 'Petit bagage',
            LuggageSize::Medium => 'Bagage moyen',
            LuggageSize::Large  => 'Grand bagage',
            LuggageSize::Xl     => 'Tres grand bagage',
            null                => 'Non precise',
        };
    }

    public function musicLabel(?MusicGenre $genre): string
    {
        return match ($genre) {
            MusicGenre::Rap       => 'Rap',
            MusicGenre::Rnb       => 'RnB',
            MusicGenre::Rock      => 'Rock',
            MusicGenre::Pop       => 'Pop',
            MusicGenre::Electro   => 'Electro',
            MusicGenre::Classique => 'Classique',
            MusicGenre::Jazz      => 'Jazz',
            MusicGenre::Variete   => 'Variete',
            MusicGenre::Silence   => 'Plutot le silence',
            MusicGenre::Any       => 'Tout me va',
            null                  => 'Pas de preference',
        };
    }
}
