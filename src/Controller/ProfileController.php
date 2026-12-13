<?php

namespace App\Controller;

use App\Entity\User;
use App\Form\DeleteAccountFormType;
use App\Form\ProfileFormType;
use App\Repository\ReviewRepository;
use App\Repository\TripRepository;
use App\Security\Voter\UserVoter;
use App\Service\AvatarUploader;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class ProfileController extends AbstractController
{
    // ── PROFIL (public) + edition directe si c'est le mien ─────────────────
    #[Route('/profil/{id}', name: 'app_profile_show', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function show(User $user, Request $request, TripRepository $tripRepo, ReviewRepository $reviews, EntityManagerInterface $em, AvatarUploader $avatars): Response
    {
        if ($user->getDeletedAt() instanceof \DateTimeImmutable || $user->getSuspendedAt() instanceof \DateTimeImmutable) {
            throw $this->createNotFoundException('Ce profil n\'existe pas.');
        }

        // Le profil est public, mais seul son proprietaire peut le modifier (UserVoter)
        $isMe = $this->isGranted(UserVoter::EDIT, $user);
        $form = null;

        // Le formulaire n'existe QUE si je regarde mon propre profil
        if ($isMe) {
            $form = $this->createForm(ProfileFormType::class, $user);
            $form->handleRequest($request);

            if ($form->isSubmitted() && $form->isValid()) {
                // Photo : nouvelle photo envoyee, ou case "Supprimer ma photo" cochee
                $file = $form->get('avatarFile')->getData();
                if ($file !== null || $form->get('removeAvatar')->getData()) {
                    $old = $user->getAvatar();
                    try {
                        $user->setAvatar($file !== null ? $avatars->upload($file) : null);
                        $avatars->remove($old);
                    } catch (\Throwable) {
                        $this->addFlash('error', 'La photo n\'a pas pu etre enregistree. Essayez avec une autre image.');
                    }
                }

                $em->flush();
                $this->addFlash('success', 'Profil mis a jour.');

                return $this->redirectToRoute('app_profile_show', ['id' => $user->getId()]);
            }

            if ($form->isSubmitted()) {
                // Formulaire invalide : Doctrine garde les mauvaises valeurs en memoire
                // mais on ne flush pas, donc rien n'est enregistre en base.
                $em->refresh($user);
            }
        } elseif ($request->isMethod('POST')) {
            throw $this->createAccessDeniedException();
        }

        $rating = $reviews->ratingFor($user);

        return $this->render('profile/show.html.twig', [
            'user'          => $user,
            'isMe'          => $isMe,
            'profileForm'   => $form,
            // Fenetre "Supprimer mon compte" (uniquement sur mon profil)
            'deleteForm'    => $isMe ? $this->createForm(DeleteAccountFormType::class, null, [
                'action' => $this->generateUrl('app_account_delete'),
            ]) : null,
            'editing'       => $form instanceof \Symfony\Component\Form\FormInterface && $form->isSubmitted() && !$form->isValid(),
            'reviews'       => $reviews->findVisibleFor($user, 6),
            'reviewCount'   => $rating['count'] ?? 0,
            'avgRating'     => $rating['avg'] ?? null,
            'upcomingTrips' => $tripRepo->findUpcomingBy($user, 3),
        ], new Response(null, $form instanceof \Symfony\Component\Form\FormInterface && $form->isSubmitted() && !$form->isValid() ? 422 : 200));
    }

    // ── RACCOURCI "Mon profil" ─────────────────────────────────────────────
    #[Route('/compte/profil', name: 'app_profile_me', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function me(#[CurrentUser] User $me): \Symfony\Component\HttpFoundation\RedirectResponse
    {
        return $this->redirectToRoute('app_profile_show', ['id' => $me->getId()]);
    }
}
