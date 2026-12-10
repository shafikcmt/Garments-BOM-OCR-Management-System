<?php

namespace App\Services;

use App\Models\MaterialItem;
use App\Models\MaterialItemApprover;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Approval of new Material Items. Admin chooses the approvers (a user, for all
 * types or one type). If nobody is chosen, new items need no approval, so the
 * screen works before anyone is set up. An approver's own items, and Admin's,
 * are approved straight away.
 */
class MaterialItemApproval
{
    public function enabled(): bool
    {
        return MaterialItemApprover::where('is_active', true)->exists();
    }

    public function isApprover(?User $user, ?int $typeId): bool
    {
        if (! $user) {
            return false;
        }
        if ($user->hasRole('admin')) {
            return true;
        }

        return MaterialItemApprover::where('user_id', $user->id)->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('item_type_id')->orWhere('item_type_id', $typeId))->exists();
    }

    /** Does this person approve anything at all (for the list's "waiting" pill)? */
    public function approvesAny(?User $user): bool
    {
        return $user && ($user->hasRole('admin') || MaterialItemApprover::where('user_id', $user->id)->where('is_active', true)->exists());
    }

    /** Type ids this person approves (null = every type). @return list<int>|null */
    public function typeScope(User $user): ?array
    {
        if ($user->hasRole('admin')) {
            return null;
        }
        $rows = MaterialItemApprover::where('user_id', $user->id)->where('is_active', true)->get(['item_type_id']);
        if ($rows->contains(fn ($r) => $r->item_type_id === null)) {
            return null;
        }

        return $rows->pluck('item_type_id')->map(fn ($i) => (int) $i)->all();
    }

    /** @return \Illuminate\Support\Collection<int, User> */
    public function approversFor(?int $typeId)
    {
        return MaterialItemApprover::with('user:id,name')->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('item_type_id')->orWhere('item_type_id', $typeId))->get()->pluck('user')->filter()->unique('id')->values();
    }

    /** The approval state a NEW item (or an edited returned one) starts in. */
    public function startingState(User $by, int $typeId): string
    {
        return ! $this->enabled() || $this->isApprover($by, $typeId) ? 'approved' : 'pending';
    }

    public function stamp(string $state, User $by): array
    {
        return $state === 'approved'
            ? ['approval_status' => 'approved', 'approved_by' => $by->id, 'approved_at' => now(), 'approval_note' => null]
            : ['approval_status' => $state, 'approved_by' => null, 'approved_at' => null, 'approval_note' => null];
    }

    public function approve(MaterialItem $item, User $by, ?string $note = null): void
    {
        $this->guard($item, $by);
        $item->update(['approval_status' => 'approved', 'approved_by' => $by->id, 'approved_at' => now(), 'approval_note' => $note ?: null, 'updated_by' => $by->id]);
        app(MaterialItemHistory::class)->record($item, $by, 'approved', $note ? ['Note' => ['', $note]] : []);
        $this->tellMaker($item, $by, 'Item approved', $item->sku . ' was approved by ' . $by->name . '. You can use it now.');
    }

    /** Tell the approvers that an item waits for them (bell). The maker is not told about their own item. */
    public function notifyApprovers(MaterialItem $item, User $by, string $why = 'New item waiting for approval'): void
    {
        foreach ($this->approversFor($item->item_type_id)->reject(fn ($u) => $u->id === $by->id) as $to) {
            $this->tell($to, $by, $why, $item->sku . ' · ' . $item->name . ' (by ' . $by->name . ')', $item);
        }
    }

    private function tellMaker(MaterialItem $item, User $by, string $title, string $message): void
    {
        $maker = $item->creator;
        if ($maker && $maker->id !== $by->id) {
            $this->tell($maker, $by, $title, $message, $item);
        }
    }

    private function tell(User $to, User $by, string $title, string $message, MaterialItem $item): void
    {
        \App\Models\AppNotification::create([
            'user_id' => $to->id, 'actor_id' => $by->id, 'type' => 'material_item', 'title' => $title, 'message' => $message,
            'url' => route('production_items.index', ['approval' => 'attention']),
        ]);
    }

    public function sendBack(MaterialItem $item, User $by, string $reason): void
    {
        $this->guard($item, $by);
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => 'Write the reason, so the merchant knows what to fix.']);
        }
        $item->update(['approval_status' => 'returned', 'approved_by' => null, 'approved_at' => null, 'approval_note' => trim($reason), 'updated_by' => $by->id]);
        app(MaterialItemHistory::class)->record($item, $by, 'returned', ['Reason' => ['', trim($reason)]]);
        $this->tellMaker($item, $by, 'Item returned', $item->sku . ' was returned: ' . trim($reason));
    }

    private function guard(MaterialItem $item, User $by): void
    {
        abort_unless($this->isApprover($by, $item->item_type_id), 403, 'You are not an approver for this item type.');
        if ($item->approval_status !== 'pending') {
            throw ValidationException::withMessages(['approval' => 'This item is not waiting for approval.']);
        }
        // Maker-checker: a person cannot approve what they made (Admin may, as the owner of the setup).
        if ($item->created_by === $by->id && ! $by->hasRole('admin')) {
            throw ValidationException::withMessages(['approval' => 'You cannot approve an item you added yourself.']);
        }
    }
}
