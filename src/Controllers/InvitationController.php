<?php
namespace App\Controllers;

use App\Core\Auth;
use App\Models\Boat;
use App\Models\Invitation;
use App\Models\Trip;

/**
 * Accept / decline / cancel actions on boat and trip invitations (POST only, CSRF-protected
 * by the global middleware). Permission checks live in App\Models\Invitation; this controller
 * only picks the message and where to go next.
 */
class InvitationController {
    private function invitationIdFromPost(): int {
        return is_numeric($_POST['invitation_id'] ?? null) ? (int)$_POST['invitation_id'] : 0;
    }

    private function redirect(string $location): never {
        header('Location: ' . $location);
        exit;
    }

    public function accept(): void {
        $userId = Auth::requireUser();
        $invitation = Invitation::findById($this->invitationIdFromPost());

        if ($invitation === null || !Invitation::accept($invitation->id, $userId)) {
            // Also covers an invitation cancelled or already answered in another tab
            $_SESSION['flash_error'] = __('invitation_not_found');
            $this->redirect(($invitation !== null && !$invitation->isForBoat()) ? '?route=dashboard' : '?route=boats');
        }

        if ($invitation->isForBoat()) {
            $boat = Boat::findById($invitation->boat_id);
            $_SESSION['flash_success'] = sprintf(__('invitation_boat_accepted'), $boat?->name ?? '');
            $this->redirect('?route=boat&id=' . (int)$invitation->boat_id);
        }
        $trip = Trip::findById($invitation->trip_id);
        $_SESSION['flash_success'] = sprintf(__('invitation_trip_accepted'), $trip?->title ?? '');
        $this->redirect('?route=trip&id=' . (int)$invitation->trip_id);
    }

    public function decline(): void {
        $userId = Auth::requireUser();
        $invitation = Invitation::findById($this->invitationIdFromPost());
        $back = ($invitation !== null && !$invitation->isForBoat()) ? '?route=dashboard' : '?route=boats';

        if ($invitation === null || !Invitation::decline($invitation->id, $userId)) {
            $_SESSION['flash_error'] = __('invitation_not_found');
            $this->redirect($back);
        }
        $_SESSION['flash_success'] = __('invitation_declined');
        $this->redirect($back);
    }

    public function cancel(): void {
        $userId = Auth::requireUser();
        $invitation = Invitation::findById($this->invitationIdFromPost());
        if ($invitation === null) {
            $_SESSION['flash_error'] = __('invitation_not_found');
            $this->redirect('?route=boats');
        }

        $back = $invitation->isForBoat()
            ? '?route=boat&id=' . (int)$invitation->boat_id . '#coowners'
            : '?route=edit_trip&id=' . (int)$invitation->trip_id;

        if (!Invitation::cancel($invitation->id, $userId)) {
            // Not a member of that boat / trip: same answer as an unknown invitation
            $_SESSION['flash_error'] = __('invitation_not_found');
            $this->redirect('?route=boats');
        }
        $_SESSION['flash_success'] = __('invitation_cancelled');
        $this->redirect($back);
    }
}
