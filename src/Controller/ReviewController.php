<?php

namespace App\Controller;

use App\Entity\Review;
use App\Enum\BookingStatus;
use App\Enum\ReviewType;
use App\Form\ReviewFormType;
use App\Entity\Booking;
use App\Enum\NotificationType;
use App\Repository\ReviewRepository;
use App\Security\Voter\BookingVoter;
use App\Service\NotificationService;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class ReviewController extends AbstractController
{
    #[Route('/reservations/{id}/avis', name: 'app_review_create', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    #[IsGranted(BookingVoter::REVIEW, subject: 'booking')]
    public function create(
        Booking                $booking,
        Request                $request,
        EntityManagerInterface $em,
        ReviewRepository       $reviewRepo,
        NotificationService    $notifier,
        #[CurrentUser] User    $user,
    ): Response {
        $trip        = $booking->getTrip();
        $isPassenger = $this->isGranted(BookingVoter::PASSENGER, $booking);

        // Retour vers la page du trajet dans "Mes trajets" (vue passager ou vue conducteur)
        $backUrl = $isPassenger
            ? $this->generateUrl('app_ride_passenger', ['id' => $booking->getId()])
            : $this->generateUrl('app_ride_driver', ['id' => $trip->getId()]);

        if ($booking->getStatus() !== BookingStatus::Completed) {
            $this->addFlash('error', 'Vous ne pouvez laisser un avis que sur un trajet termine.');
            return $this->redirect($backUrl);
        }

        $existing = $reviewRepo->findOneBy(['booking' => $booking, 'author' => $user]);
        if ($existing) {
            $this->addFlash('error', 'Vous avez deja laisse un avis pour ce trajet.');
            return $this->redirect($backUrl);
        }

        if ($isPassenger) {
            $type   = ReviewType::Driver;
            $target = $trip->getDriver();
        } else {
            $type   = ReviewType::Passenger;
            $target = $booking->getPassenger();
        }

        $form = $this->createForm(ReviewFormType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $review = new Review();
            $review->setRating($form->get('rating')->getData());
            $review->setComment($form->get('comment')->getData());
            $review->setType($type);
            $review->setBooking($booking);
            $review->setAuthor($user);
            $review->setTarget($target);
            $review->setIsAutomatic(false);
            $review->setCreatedAt(new \DateTimeImmutable());

            $em->persist($review);

            $stars = str_repeat('★', $review->getRating()) . str_repeat('☆', 5 - $review->getRating());
            $notifier->notify($target, NotificationType::NewReview,
                $user->getFirstName() . ' vous a laisse un avis : ' . $stars . ' apres le trajet '
                . $trip->getDepartureCity() . ' → ' . $trip->getArrivalCity() . '.',
                'app_profile_show', ['id' => $target->getId()]);

            $em->flush();

            $this->addFlash('success', 'Votre avis a bien ete enregistre. Merci !');
            return $this->redirect($backUrl);
        }

        return $this->render('review/create.html.twig', [
            'booking'    => $booking,
            'trip'       => $trip,
            'target'     => $target,
            'type'       => $type,
            'reviewForm' => $form,
            'backUrl'    => $backUrl,
        ]);
    }
}