<?php

declare(strict_types=1);

namespace App\Enum;

enum AdminActionType: string
{
    case SuspendUser = 'suspend_user';
    case UnsuspendUser = 'unsuspend_user';
    case DeleteUser = 'delete_user';
    case RestoreUser = 'restore_user';
    case SuspendTrip = 'suspend_trip';
    case UnsuspendTrip = 'unsuspend_trip';
    case DeleteTrip = 'delete_trip';
    case RestoreTrip = 'restore_trip';
    case SuspendMessage = 'suspend_message';
    case UnsuspendMessage = 'unsuspend_message';
    case DeleteMessage = 'delete_message';
    case SuspendReview = 'suspend_review';
    case UnsuspendReview = 'unsuspend_review';
    case DeleteReview = 'delete_review';
    case SuspendConversation = 'suspend_conversation';
    case UnsuspendConversation = 'unsuspend_conversation';
    case DeleteConversation = 'delete_conversation';

    /** Libelle en francais (administration, filtres...) */
    public function label(): string
    {
        return match ($this) {
            self::SuspendUser => 'Membre suspendu',
            self::UnsuspendUser => 'Membre reactive',
            self::DeleteUser => 'Membre supprime',
            self::RestoreUser => 'Membre restaure',
            self::SuspendTrip => 'Trajet suspendu',
            self::UnsuspendTrip => 'Trajet reactive',
            self::DeleteTrip => 'Trajet supprime',
            self::RestoreTrip => 'Trajet restaure',
            self::SuspendMessage => 'Message suspendu',
            self::UnsuspendMessage => 'Message reactive',
            self::DeleteMessage => 'Message supprime',
            self::SuspendReview => 'Avis suspendu',
            self::UnsuspendReview => 'Avis reactive',
            self::DeleteReview => 'Avis supprime',
            self::SuspendConversation => 'Conversation suspendue',
            self::UnsuspendConversation => 'Conversation reactivee',
            self::DeleteConversation => 'Conversation supprimee',
        };
    }

    /** @return array<string, self> libelle => cas, pour les listes de choix (EasyAdmin ChoiceField) */
    public static function choices(): array
    {
        $choices = [];
        foreach (self::cases() as $case) {
            $choices[$case->label()] = $case;
        }

        return $choices;
    }
}
