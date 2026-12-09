<?php

namespace App\Controller;

use App\Model\TripSearch;
use App\Repository\ReviewRepository;
use App\Service\TripFinder;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Page de resultats de la recherche de trajets.
 * Les criteres sont lus et nettoyes par TripSearch, la recherche est faite par TripFinder.
 */
final class TripSearchController extends AbstractController
{
    #[Route('/trajets', name: 'app_search', methods: ['GET'])]
    public function __invoke(Request $request, TripFinder $finder, ReviewRepository $reviews): Response
    {
        $search = TripSearch::fromQuery($request->query);
        ['trips' => $trips, 'distances' => $distances] = $finder->find($search);

        // Note moyenne de chaque conducteur (affichee sur les cartes), en une seule requete
        $drivers = [];
        foreach ($trips as $trip) {
            $drivers[$trip->getDriver()->getId()] = $trip->getDriver();
        }

        return $this->render('trip/search.html.twig', [
            'trips'     => $trips,
            'ratings'   => $reviews->ratingsFor(array_values($drivers)),
            'from'      => $search->from,
            'to'        => $search->to,
            'date'      => $search->date,
            'seats'     => $search->seats(),
            'sort'      => $search->sort(),
            'total'     => count($trips),
            'place'     => $search->place(),
            'hasPoint'  => $search->hasPoint(),
            'radius'    => $search->radius(),
            'radii'     => TripSearch::RADII,
            'distances' => $distances,
        ]);
    }
}
