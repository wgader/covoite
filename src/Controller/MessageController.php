<?php

namespace App\Controller;

use App\Entity\Conversation;
use App\Entity\ConversationParticipant;
use App\Entity\Message;
use App\Entity\Trip;
use App\Entity\User;
use App\Enum\ConversationType;
use App\Form\MessageFormType;
use App\Repository\MessageRepository;
use App\Security\Voter\MessageVoter;
use App\Security\Voter\UserVoter;
use App\Service\LivePublisher;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/messages')]
#[IsGranted('ROLE_USER')]
final class MessageController extends AbstractController
{
    // ── BOITE DE RECEPTION ─────────────────────────────────────────────────
    #[Route('', name: 'app_messages', methods: ['GET'])]
    public function inbox(MessageRepository $repo, #[CurrentUser] User $me): Response
    {
        return $this->render('message/inbox.html.twig', [
            'conversations' => $repo->findConversationsFor($me),
            'activePartnerId' => null,
        ]);
    }

    // ── DISCUSSION AVEC UN UTILISATEUR ─────────────────────────────────────
    // USER_CONTACT : pas soi-meme, pas un compte supprime/suspendu, et un lien avec ce membre (voir UserVoter)
    #[Route('/avec/{id}', name: 'app_message_thread', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    #[IsGranted(UserVoter::CONTACT, subject: 'partner', message: 'Vous ne pouvez pas ecrire a ce membre.')]
    public function thread(
        User $partner,
        Request $request,
        EntityManagerInterface $em,
        MessageRepository $repo,
        // 20 messages par minute maximum et par utilisateur (anti-spam), voir config/packages/rate_limiter.yaml
        #[Autowire(service: 'limiter.messages')]
        RateLimiterFactoryInterface $messagesLimiter,
        LivePublisher $live,
        #[CurrentUser] User $me,
        // ?trip=12 quand on ecrit depuis la page d'un trajet
        #[MapQueryParameter] int $trip = 0,
    ): Response {
        // La conversation n'est creee qu'au PREMIER message envoye (pas en ouvrant la page)
        $conversation = $repo->findConversationBetween($me, $partner);

        // Contexte trajet : celui de la conversation, sinon celui de l'URL... seulement si c'est le trajet de l'un de nous deux
        $context = $conversation?->getTrip() ?? $this->sharedTrip($em, $trip, $me, $partner);

        $message = new Message();
        $form    = $this->createForm(MessageFormType::class, $message, [
            'action' => $this->generateUrl('app_message_thread', array_filter(['id' => $partner->getId(), 'trip' => $context?->getId()])),
        ]);
        $form->handleRequest($request);

        // ── Envoi d'un message ──
        if ($form->isSubmitted() && $form->isValid()) {
            if (!$messagesLimiter->create('user-' . $me->getId())->consume()->isAccepted()) {
                $this->addFlash('error', 'Vous envoyez trop de messages. Patientez une minute.');

                return $this->redirectToRoute('app_message_thread', ['id' => $partner->getId()]);
            }

            $conversation ??= $this->createConversation($em, $me, $partner);
            if ($context instanceof \App\Entity\Trip && !$conversation->getTrip() instanceof \App\Entity\Trip) {
                $conversation->setTrip($context);
            }

            $message->setSender($me);
            $message->setConversation($conversation);
            $message->setSentAt(new \DateTimeImmutable());
            $em->persist($message);

            $this->participant($conversation, $me)?->setLastReadAt(new \DateTimeImmutable());
            $em->flush();

            // En direct : le destinataire voit le message arriver (et son compteur), sans recharger.
            // On ne transmet PAS le contenu du message : la page le recharge elle-meme depuis le serveur.
            $live->publish($partner, 'message', ['from' => $me->getId(), 'unread' => $repo->countUnreadFor($partner)]);
            $live->publish($me, 'message', ['from' => $me->getId(), 'unread' => $repo->countUnreadFor($me)]);

            return $this->redirectToRoute('app_message_thread', ['id' => $partner->getId()]);
        }

        // ── Affichage (ou message refuse : on reaffiche avec l'erreur sous le champ) ──
        // J'ouvre la conversation = je l'ai lue
        $myCp = $conversation instanceof \App\Entity\Conversation ? $this->participant($conversation, $me) : null;
        if ($myCp instanceof \App\Entity\ConversationParticipant) {
            $myCp->setLastReadAt(new \DateTimeImmutable());
            $em->flush();
        }

        return $this->render('message/thread.html.twig', [
            'conversations'   => $repo->findConversationsFor($me),
            'activePartnerId' => $partner->getId(),
            'partner'         => $partner,
            'thread'          => $conversation instanceof \App\Entity\Conversation ? $repo->findMessagesInConversation($conversation) : [],
            'trip'            => $context,
            'partnerLastRead' => $conversation instanceof \App\Entity\Conversation ? $this->participant($conversation, $partner)?->getLastReadAt() : null,
            'messageForm'     => $form,
        ], new Response(null, $form->isSubmitted() ? 422 : 200));
    }

    private function createConversation(EntityManagerInterface $em, User $me, User $partner): Conversation
    {
        $now          = new \DateTimeImmutable();
        $conversation = new Conversation();
        $conversation->setType(ConversationType::Direct);
        $conversation->setCreatedAt($now);

        foreach ([$me, $partner] as $user) {
            $cp = new ConversationParticipant();
            $cp->setUser($user);
            $cp->setConversation($conversation);
            $cp->setJoinedAt($now);
            $conversation->addParticipant($cp);
            $em->persist($cp);
        }
        $em->persist($conversation);

        return $conversation;
    }

    private function participant(Conversation $conversation, User $user): ?ConversationParticipant
    {
        foreach ($conversation->getParticipants() as $cp) {
            if ($cp->getUser()->getId() === $user->getId()) {
                return $cp;
            }
        }

        return null;
    }

    /** Un trajet (non supprime) dont l'un de nous deux est le conducteur, sinon null. */
    private function sharedTrip(EntityManagerInterface $em, int $tripId, User $me, User $partner): ?Trip
    {
        if ($tripId <= 0) {
            return null;
        }
        $trip = $em->find(Trip::class, $tripId);
        if ($trip === null || $trip->getDeletedAt() !== null) {
            return null;
        }

        return in_array($trip->getDriver()->getId(), [$me->getId(), $partner->getId()], true) ? $trip : null;
    }

    // ── SUPPRIMER UN DE MES MESSAGES (suppression "douce") ─────────────────
    #[Route('/{id}/supprimer', name: 'app_message_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(MessageVoter::DELETE, subject: 'message')]
    public function delete(Message $message, Request $request, EntityManagerInterface $em, #[CurrentUser] User $me): \Symfony\Component\HttpFoundation\RedirectResponse
    {
        // Revenir dans la meme discussion apres suppression
        $partnerId = null;
        foreach ($message->getConversation()->getParticipants() as $cp) {
            if ($cp->getUser()->getId() !== $me->getId()) {
                $partnerId = $cp->getUser()->getId();
            }
        }
        $back = $partnerId
            ? $this->redirectToRoute('app_message_thread', ['id' => $partnerId])
            : $this->redirectToRoute('app_messages');

        if (!$this->isCsrfTokenValid('delete-message-' . $message->getId(), $request->getPayload()->getString('_token'))) {
            $this->addFlash('error', 'Session expiree, reessayez.');

            return $back;
        }

        $message->setDeletedAt(new \DateTimeImmutable());
        $message->setDeletedBy($me->getId());
        $em->flush();

        return $back;
    }
}
