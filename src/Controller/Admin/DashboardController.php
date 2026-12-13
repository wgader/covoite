<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\User;
use App\Enum\BookingStatus;
use App\Repository\AdminLogRepository;
use App\Repository\BookingRepository;
use App\Repository\ReviewRepository;
use App\Repository\TripRepository;
use App\Repository\UserRepository;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminDashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\Dashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\MenuItem;
use EasyCorp\Bundle\EasyAdminBundle\Config\UserMenu;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractDashboardController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Administration de Covoite (EasyAdmin), reservee aux administrateurs (ROLE_ADMIN).
 * Accueil : chiffres cles + dernieres actions de moderation.
 */
#[AdminDashboard(routePath: '/admin', routeName: 'admin')]
#[IsGranted('ROLE_ADMIN')]
class DashboardController extends AbstractDashboardController
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly TripRepository $trips,
        private readonly BookingRepository $bookings,
        private readonly ReviewRepository $reviews,
        private readonly AdminLogRepository $logs,
    ) {
    }

    public function index(): Response
    {
        return $this->render('admin/dashboard.html.twig', [
            'stats' => [
                'Membres'               => $this->users->count(['deletedAt' => null]),
                'Membres suspendus'     => $this->users->countSuspended(),
                'Trajets a venir'       => $this->trips->countUpcoming(),
                'Demandes en attente'   => $this->bookings->count(['status' => BookingStatus::Pending]),
                'Avis publies'          => $this->reviews->count(['deletedAt' => null, 'suspendedAt' => null]),
            ],
            'logs' => $this->logs->findBy([], ['createdAt' => 'DESC'], 10),
        ]);
    }

    public function configureDashboard(): Dashboard
    {
        return Dashboard::new()
            ->setTitle('Covoite <small>administration</small>')
            ->setLocales(['fr']);
    }

    public function configureUserMenu(UserInterface $user): UserMenu
    {
        return parent::configureUserMenu($user)
            ->setName($user instanceof User ? (string) $user->getFirstName() : $user->getUserIdentifier());
    }

    public function configureMenuItems(): iterable
    {
        yield MenuItem::linkToDashboard('Tableau de bord', 'fa fa-gauge');
        yield MenuItem::linkToRoute('Retour au site', 'fa fa-arrow-left', 'app_home');

        yield MenuItem::section('Membres');
        yield MenuItem::linkTo(UserCrudController::class, 'Membres', 'fa fa-users');
        yield MenuItem::linkTo(VehicleCrudController::class, 'Vehicules', 'fa fa-car');

        yield MenuItem::section('Trajets');
        yield MenuItem::linkTo(TripCrudController::class, 'Trajets', 'fa fa-road');
        yield MenuItem::linkTo(BookingCrudController::class, 'Reservations', 'fa fa-ticket');

        yield MenuItem::section('Moderation');
        yield MenuItem::linkTo(ReviewCrudController::class, 'Avis', 'fa fa-star');
        yield MenuItem::linkTo(MessageCrudController::class, 'Messages', 'fa fa-envelope');
        yield MenuItem::linkTo(ConversationCrudController::class, 'Conversations', 'fa fa-comments');
        yield MenuItem::linkTo(NotificationCrudController::class, 'Notifications', 'fa fa-bell');
        yield MenuItem::linkTo(AdminLogCrudController::class, 'Journal de moderation', 'fa fa-shield');
    }
}
