<?php

namespace App\Controller;

use App\Entity\Trip;
use App\Entity\User;
use App\Enum\BookingStatus;
use App\Form\TripFormType;
use App\Repository\ReviewRepository;
use App\Security\Voter\TripVoter;
use App\Service\BookingManager;
use App\Service\PastTripsCloser;
use App\Service\TripManager;
use App\Service\TripMapFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Un trajet : sa page publique, sa publication, sa modification, son annulation et sa cloture.
 * La recherche est dans TripSearchController, les regles metier dans TripManager.
 */
final class TripController extends AbstractController
{
    public function __construct(private readonly TripManager $manager)
    {
    }

    // ── PAGE PUBLIQUE D'UN TRAJET ──────────────────────────────────────────
    #[Route('/trajets/{id}', name: 'app_trip_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(Trip $trip, ReviewRepository $reviews, BookingManager $bookings, TripMapFactory $mapFactory): Response
    {
        // Trajet supprime ou suspendu par la moderation : invisible
        if ($trip->getDeletedAt() instanceof \DateTimeImmutable || $trip->getSuspendedAt() instanceof \DateTimeImmutable) {
            throw $this->createNotFoundException('Ce trajet n\'existe pas.');
        }

        $driver = $trip->getDriver();
        $rating = $reviews->ratingFor($driver);
        $user   = $this->getUser();

        return $this->render('trip/show.html.twig', [
            'trip'        => $trip,
            'avgRating'   => $rating['avg'] ?? null,
            'reviewCount' => $rating['count'] ?? 0,
            'reviews'     => $reviews->findVisibleFor($driver, 3),
            'isUpcoming'  => $trip->isUpcoming(),
            // Si je suis passager de ce trajet, ma reservation (en attente, confirmee ou terminee)
            'myBooking'   => $user instanceof User
                ? $bookings->bookingOf($trip, $user, [BookingStatus::Pending, BookingStatus::Confirmed, BookingStatus::Completed])
                : null,
            'tripMap'     => $mapFactory->create($trip),
        ]);
    }

    // ── PUBLIER UN TRAJET ──────────────────────────────────────────────────
    #[Route('/trajets/nouveau', name: 'app_trip_new', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_USER')]
    public function new(Request $request, #[CurrentUser] User $user): Response
    {
        $trip = $this->manager->prepare($user);
        $form = $this->createForm(TripFormType::class, $trip, ['driver' => $user]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $problem = $this->manager->check($trip);
            if ($problem === null) {
                $this->manager->publish($trip);
                $this->addFlash('success', 'Votre trajet est publie.');

                return $this->redirectToRoute('app_ride_driver', ['id' => $trip->getId()]);
            }
            $this->addFlash('error', $problem);
        }

        return $this->render('trip/new.html.twig', ['tripForm' => $form], new Response(null, $form->isSubmitted() ? 422 : 200));
    }

    // ── MODIFIER (uniquement un trajet a venir) ────────────────────────────
    #[Route('/trajets/{id}/modifier', name: 'app_trip_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    #[IsGranted(TripVoter::MANAGE, subject: 'trip')]
    public function edit(Trip $trip, Request $request, EntityManagerInterface $em, #[CurrentUser] User $user): Response
    {
        if (!$trip->isUpcoming()) {
            $this->addFlash('error', 'Ce trajet est passe ou annule : il ne peut plus etre modifie.');

            return $this->redirectToRoute('app_ride_driver', ['id' => $trip->getId()]);
        }

        $form = $this->createForm(TripFormType::class, $trip, ['driver' => $user]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $problem = $this->manager->check($trip);
            if ($problem === null) {
                $this->manager->update($trip);
                $this->addFlash('success', 'Trajet mis a jour.');

                return $this->redirectToRoute('app_ride_driver', ['id' => $trip->getId()]);
            }
            // On reaffiche ce que l'utilisateur a saisi, mais rien n'est enregistre (pas de flush)
            $this->addFlash('error', $problem);
        }

        if ($form->isSubmitted()) {
            // Formulaire refuse : on annule les changements gardes en memoire par Doctrine
            $em->refresh($trip);
        }

        return $this->render('trip/edit.html.twig', [
            'trip'           => $trip,
            'tripForm'       => $form,
            'confirmedSeats' => $trip->getConfirmedSeats(),
        ], new Response(null, $form->isSubmitted() ? 422 : 200));
    }

    // ── MARQUER COMME TERMINE (apres l'heure de depart) ────────────────────
    #[Route('/trajets/{id}/terminer', name: 'app_trip_complete', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(TripVoter::MANAGE, subject: 'trip')]
    public function complete(Trip $trip, Request $request, EntityManagerInterface $em, PastTripsCloser $closer): \Symfony\Component\HttpFoundation\RedirectResponse
    {
        $back = $this->redirectToRoute('app_ride_driver', ['id' => $trip->getId()]);

        if (!$this->isCsrfTokenValid('complete-trip-' . $trip->getId(), $request->getPayload()->getString('_token'))) {
            $this->addFlash('error', 'Session expiree, reessayez.');
        } elseif (!$trip->isOpen()) {
            $this->addFlash('error', 'Ce trajet ne peut pas etre marque comme termine.');
        } elseif ($trip->isUpcoming()) {
            $this->addFlash('error', 'Vous pourrez terminer ce trajet apres l\'heure de depart.');
        } elseif (!$closer->close($trip)) {
            // Meme logique que la fermeture automatique (passagers prevenus, demandes en attente annulees)
            $this->addFlash('info', 'Ce trajet etait deja termine.');
        } else {
            $em->flush();
            $this->addFlash('success', 'Trajet termine. Vous pouvez maintenant noter vos passagers.');
        }

        return $back;
    }

    // ── ANNULER LE TRAJET (conducteur) ─────────────────────────────────────
    #[Route('/trajets/{id}/annuler', name: 'app_trip_cancel', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(TripVoter::MANAGE, subject: 'trip')]
    public function cancel(Trip $trip, Request $request): \Symfony\Component\HttpFoundation\RedirectResponse
    {
        if (!$this->isCsrfTokenValid('cancel-trip-' . $trip->getId(), $request->getPayload()->getString('_token'))) {
            $this->addFlash('error', 'Session expiree, reessayez.');

            return $this->redirectToRoute('app_ride_driver', ['id' => $trip->getId()]);
        }
        if (!$trip->isUpcoming()) {
            $this->addFlash('error', 'Seul un trajet a venir peut etre annule.');

            return $this->redirectToRoute('app_ride_driver', ['id' => $trip->getId()]);
        }

        $this->manager->cancel($trip);
        $this->addFlash('success', 'Trajet annule. Vos passagers ont ete prevenus.');

        return $this->redirectToRoute('app_rides', ['onglet' => 'annules']);
    }
}
