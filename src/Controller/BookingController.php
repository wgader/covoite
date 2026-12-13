<?php

namespace App\Controller;

use App\Entity\Booking;
use App\Entity\Trip;
use App\Entity\User;
use App\Form\BookingFormType;
use App\Form\CancelReasonFormType;
use App\Security\Voter\BookingVoter;
use App\Service\BookingManager;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Reservations : le passager demande / annule, le conducteur accepte / refuse / retire.
 * Les droits sont verifies par BookingVoter (#[IsGranted]), les regles metier par BookingManager.
 */
final class BookingController extends AbstractController
{
    public function __construct(private readonly BookingManager $manager)
    {
    }

    // ── DEMANDER A RESERVER ────────────────────────────────────────────────
    #[Route('/trajets/{id}/reserver', name: 'app_booking_create', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_USER')]
    public function new(Trip $trip, Request $request, #[CurrentUser] User $user): Response
    {
        $problem = $this->manager->cannotBook($trip, $user);
        if ($problem !== null) {
            $this->addFlash('error', $problem);

            return $this->redirectToRoute('app_trip_show', ['id' => $trip->getId()]);
        }

        // Une seule reservation en cours par passager et par trajet
        $existing = $this->manager->bookingOf($trip, $user);
        if ($existing instanceof \App\Entity\Booking) {
            $this->addFlash('info', 'Vous avez deja une reservation sur ce trajet.');

            return $this->redirectToRoute('app_ride_passenger', ['id' => $existing->getId()]);
        }

        $form = $this->createForm(BookingFormType::class, null, ['max_seats' => $trip->getAvailableSeats()]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $result = $this->manager->request($trip, $user, (int) $form->get('seats')->getData(), $form->get('message')->getData());

            if (is_string($result)) {
                $this->addFlash('error', $result);

                return $this->redirectToRoute('app_trip_show', ['id' => $trip->getId()]);
            }

            $this->addFlash('success', 'Demande envoyee. Le conducteur va vous repondre.');

            return $this->redirectToRoute('app_ride_passenger', ['id' => $result->getId()]);
        }

        return $this->render('booking/new.html.twig', [
            'trip'        => $trip,
            'bookingForm' => $form,
        ], new Response(null, $form->isSubmitted() ? 422 : 200));
    }

    // ── ANNULER MA RESERVATION (passager) ──────────────────────────────────
    #[Route('/reservations/{id}/annuler', name: 'app_booking_cancel', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(BookingVoter::PASSENGER, subject: 'booking')]
    public function cancel(Booking $booking, Request $request): \Symfony\Component\HttpFoundation\RedirectResponse
    {
        $reason = $this->submittedReason($request);
        if ($reason !== false && $this->done($this->manager->cancelByPassenger($booking, $reason), 'Votre reservation est annulee.')) {
            return $this->redirectToRoute('app_rides', ['onglet' => 'annules']);
        }

        return $this->redirectToRoute('app_ride_passenger', ['id' => $booking->getId()]);
    }

    // ── ACCEPTER UNE DEMANDE (conducteur) ──────────────────────────────────
    #[Route('/reservations/{id}/confirmer', name: 'app_booking_confirm', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(BookingVoter::DRIVER, subject: 'booking')]
    public function confirm(Booking $booking, Request $request): \Symfony\Component\HttpFoundation\RedirectResponse
    {
        if ($this->validToken('confirm-booking-', $booking, $request)) {
            $this->done($this->manager->confirm($booking), $booking->getPassenger()->getFirstName() . ' fait maintenant partie du trajet.');
        }

        return $this->redirectToRoute('app_ride_driver', ['id' => $booking->getTrip()->getId()]);
    }

    // ── REFUSER UNE DEMANDE (conducteur) ───────────────────────────────────
    #[Route('/reservations/{id}/refuser', name: 'app_booking_refuse', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(BookingVoter::DRIVER, subject: 'booking')]
    public function refuse(Booking $booking, Request $request): \Symfony\Component\HttpFoundation\RedirectResponse
    {
        if ($this->validToken('refuse-booking-', $booking, $request)) {
            $this->done($this->manager->refuse($booking), 'Demande refusee.');
        }

        return $this->redirectToRoute('app_ride_driver', ['id' => $booking->getTrip()->getId()]);
    }

    // ── RETIRER UN PASSAGER (conducteur, avant le depart) ──────────────────
    #[Route('/reservations/{id}/retirer-passager', name: 'app_booking_cancel_driver', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(BookingVoter::DRIVER, subject: 'booking')]
    public function cancelByDriver(Booking $booking, Request $request): \Symfony\Component\HttpFoundation\RedirectResponse
    {
        $reason = $this->submittedReason($request);
        if ($reason !== false) {
            $this->done(
                $this->manager->removePassenger($booking, $reason),
                $booking->getPassenger()->getFirstName() . ' a ete retire du trajet. Ses places sont de nouveau disponibles.',
            );
        }

        return $this->redirectToRoute('app_ride_driver', ['id' => $booking->getTrip()->getId()]);
    }

    // ── HELPERS ────────────────────────────────────────────────────────────

    /** Affiche le resultat d'une action de BookingManager (null = reussi). Renvoie true si l'action a reussi. */
    private function done(?string $error, string $success): bool
    {
        $this->addFlash($error === null ? 'success' : 'error', $error ?? $success);

        return $error === null;
    }

    /** Jeton CSRF des boutons "Accepter" / "Refuser" (un jeton par reservation). */
    private function validToken(string $prefix, Booking $booking, Request $request): bool
    {
        if ($this->isCsrfTokenValid($prefix . $booking->getId(), $request->getPayload()->getString('_token'))) {
            return true;
        }
        $this->addFlash('error', 'Session expiree, reessayez.');

        return false;
    }

    /**
     * Lit le formulaire "motif d'annulation" (CancelReasonFormType : jeton CSRF + motif facultatif).
     * Renvoie le motif (ou null s'il est vide), ou false si le formulaire est refuse (message d'erreur deja affiche).
     */
    private function submittedReason(Request $request): string|false|null
    {
        $form = $this->createForm(CancelReasonFormType::class);
        $form->handleRequest($request);

        if (!$form->isSubmitted()) {
            $this->addFlash('error', 'Formulaire manquant. Reessayez.');

            return false;
        }
        if (!$form->isValid()) {
            foreach ($form->getErrors(true) as $error) {
                $this->addFlash('error', $error->getMessage());
            }

            return false;
        }

        $reason = trim((string) $form->get('reason')->getData());

        return $reason !== '' ? $reason : null;
    }
}
