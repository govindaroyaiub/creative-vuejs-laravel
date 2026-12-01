<?php

namespace App\Services;

use App\Models\FileTransfer;
use App\Models\RoundEvent;
use App\Models\newCategory;
use App\Models\newFeedback;
use Illuminate\Support\Facades\DB;

/**
 * Every change to a round's state goes through here: In review -> Approved
 * -> Delivered, and back. Each change also writes a RoundEvent, so the round
 * keeps its history even after the state flips again.
 *
 * Rules:
 *  - Only an approved round can be delivered.
 *  - A new delivery in a project replaces the project's current one; the old
 *    transfer keeps working (clients may have shared its link).
 *  - An approval can be taken back until the round is delivered.
 */
class RoundLifecycle
{
    /** The client approves in the viewer: a guest (verified by code) or a user. */
    public function approve(newFeedback $round, ?int $userId, ?int $guestId, ?string $note): void
    {
        if ($round->is_approved) {
            throw new \DomainException('This round is already approved.');
        }

        DB::transaction(function () use ($round, $userId, $guestId, $note) {
            $round->update([
                'is_approved' => true, 'approved_at' => now(), 'approved_by' => $userId,
                'approved_by_guest' => $guestId, 'approval_note' => $note,
            ]);
            $this->log($round, RoundEvent::APPROVED, $userId, $note, null, $guestId);
        });
    }

    /** After delivery the client can only flag problems; the team decides what happens. */
    public function reportIssue(newFeedback $round, ?int $userId, ?int $guestId, string $note): void
    {
        if (! $round->is_delivered) {
            throw new \DomainException('Issues can be reported on delivered rounds. Leave a comment instead.');
        }

        $this->log($round, RoundEvent::ISSUE_REPORTED, $userId, $note, null, $guestId);
    }

    /** Staff record an approval the client gave elsewhere (email, phone). */
    public function markApproved(newFeedback $round, int $userId, string $note): void
    {
        if ($round->is_approved) {
            throw new \DomainException('This round is already approved.');
        }

        DB::transaction(function () use ($round, $userId, $note) {
            $round->update(['is_approved' => true, 'approved_at' => now(), 'approved_by' => $userId, 'approved_by_guest' => null, 'approval_note' => $note]);
            $this->log($round, RoundEvent::MARKED_APPROVED, $userId, $note);
        });
    }

    /** Take an approval back. Not after delivery: withdraw the delivery first. */
    public function withdrawApproval(newFeedback $round, ?int $userId, ?string $note, ?int $guestId = null): void
    {
        if (! $round->is_approved) {
            throw new \DomainException('This round is not approved.');
        }
        if ($round->is_delivered) {
            throw new \DomainException('This round is already delivered. Withdraw the delivery first.');
        }

        DB::transaction(function () use ($round, $userId, $note, $guestId) {
            $round->update(['is_approved' => false, 'approved_at' => null, 'approved_by' => null, 'approved_by_guest' => null, 'approval_note' => null]);
            $this->log($round, RoundEvent::WITHDRAWN, $userId, $note, null, $guestId);
        });
    }

    /** Called once the transfer is built: the round is delivered and the project points at it. */
    public function delivered(newFeedback $round, FileTransfer $transfer, int $userId): void
    {
        DB::transaction(function () use ($round, $transfer, $userId) {
            $round->update(['is_delivered' => true, 'delivered_at' => now()]);
            newCategory::whereKey($round->category_id)->update(['file_transfer_id' => $transfer->id]);
            $this->log($round, RoundEvent::DELIVERED, $userId, null, ['file_transfer_id' => $transfer->id, 'slug' => $transfer->slug]);
        });
    }

    /**
     * Pull a delivery: its transfer is deleted (files and link), the round goes
     * back to approved, and the project falls back to its previous delivery.
     */
    public function withdrawDelivery(newFeedback $round, int $userId, string $note): void
    {
        if (! $round->is_delivered) {
            throw new \DomainException('This round is not delivered.');
        }

        DB::transaction(function () use ($round, $userId, $note) {
            foreach ($this->transfersOf($round) as $transfer) {
                $transfer->delete(); // FileTransfer::booted removes its files
            }

            $round->update(['is_delivered' => false, 'delivered_at' => null]);
            $this->repointProject($round->category_id);
            $this->log($round, RoundEvent::DELIVERY_WITHDRAWN, $userId, $note);
        });
    }

    /**
     * The transfers built for this round. Deliveries made before transfers
     * recorded their round only exist as the project's single transfer.
     */
    public function transfersOf(newFeedback $round)
    {
        $own = FileTransfer::where('feedback_id', $round->id)->get();
        if ($own->isNotEmpty()) {
            return $own;
        }

        $category = newCategory::find($round->category_id);
        $legacy = $category?->file_transfer_id ? FileTransfer::find($category->file_transfer_id) : null;

        return collect($legacy && $legacy->feedback_id === null ? [$legacy] : []);
    }

    /** The transfer to offer viewers of this round, or null when it is not delivered. */
    public function transferFor(newFeedback $round): ?FileTransfer
    {
        return $round->is_delivered ? $this->transfersOf($round)->sortByDesc('id')->first() : null;
    }

    /** Point the project at its newest remaining delivery, if any. */
    private function repointProject(int $categoryId): void
    {
        $latest = FileTransfer::whereIn('feedback_id', newFeedback::where('category_id', $categoryId)->where('is_delivered', true)->pluck('id'))
            ->orderByDesc('id')
            ->value('id');

        newCategory::whereKey($categoryId)->update(['file_transfer_id' => $latest]);
    }

    private function log(newFeedback $round, string $type, ?int $userId, ?string $note, ?array $data = null, ?int $guestId = null): void
    {
        RoundEvent::create(['feedback_id' => $round->id, 'type' => $type, 'user_id' => $userId, 'guest_id' => $guestId, 'note' => $note, 'data' => $data]);
    }
}
