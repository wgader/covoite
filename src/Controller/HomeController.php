<?php

declare(strict_types=1);

namespace App\Controller;

use App\Repository\BookingRepository;
use App\Repository\TripRepository;
use App\Repository\UserRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class HomeController extends AbstractController
{
    #[Route('/', name: 'app_home', methods: ['GET'])]
    public function index(TripRepository $trips, UserRepository $users, BookingRepository $bookings): Response
    {
        return $this->render('home/index.html.twig', [
            // Seulement les trajets a venir, encore ouverts, avec au moins une place
            'trips'        => $trips->findNextAvailable(6),
            'tripCount'    => $trips->countUpcoming(),
            'userCount'    => $users->count(['deletedAt' => null]),
            'bookingCount' => $bookings->count([]),
        ]);
    }
}
