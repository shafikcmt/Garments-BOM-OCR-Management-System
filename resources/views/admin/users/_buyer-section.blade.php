{{--
    Buyers on the EDIT screen: the tick list, the read-only badges and the
    buyers a Merchandising department admin owns. Create needs only the tick
    list, so form.blade.php includes _buyer-access directly there.
--}}
{{-- Buyer assignment.

     EDITABLE for a team member whose department is
     buyer-scoped, when the person editing may change
     the set. This is the only screen in the system that
     changes buyer_scope_mode; the Buyer screen adds and
     removes assignments but never the mode.

     READ-ONLY otherwise, exactly as it has always been.
     A department admin OWNS their buyers through
     buyers.department_admin_id, which is the Buyer
     screen's field — so they keep the badges and the
     pointer to that screen, and never get the widget.
     Two columns behind one control would let the losing
     one look authoritative.

     The list here is what the actor may hand out, not
     what exists. Narrowing it stops the honest mistake;
     Rule::in on the server stops the crafted post. Both,
     never one. --}}
@if($assignableBuyers->isNotEmpty())
    <div class="uf-block">
        {{-- The widget itself lives in
             _buyer-access.blade.php, shared with the
             create screen, so the two cannot drift
             apart and a new department needs no third
             copy.

             $scopeDepartments IS passed here, which it
             was not before. The department on file used
             to decide whether this block was rendered at
             all, so an admin switching the dropdown to
             Supply Chain saw nothing appear — there was
             no markup to reveal. It is now always in the
             page for an eligible target and the script
             shows it, the same mechanism create uses.
             $startsOpen keeps the first paint correct
             for a user already in a scoped department,
             before any script runs. --}}
        @include('admin.users._buyer-access', [
            'mayChooseBuyerScope' => $mayUnconfineBuyers,
            'scopeDepartments' => $buyerScopedDepartments,
            'unscopedRoles' => $buyerUnscopedRoles,
            'startsOpen' => $buyerAccessStartsOpen,
        ])

        @if($user->isDepartmentAdmin() && $buyerAccessStartsOpen)
            <div class="form-text mt-2 js-buyer-open-note">
                @if(! empty($ownedBuyerNames))
                    Owns {{ implode(', ', $ownedBuyerNames) }} (set under Admin &rsaquo; Buyers).
                @else
                    Owns no buyer yet &mdash; ownership is separate and is set in Admin &rsaquo; Buyers.
                @endif
                Buyer access ticked above is extra access: this person sees and works on those buyers' files, but does not become the buyer's department admin or its approver.
                @if(empty($ownedBuyerNames) && empty($currentBuyerIds))
                    <span class="text-warning-emphasis d-block">This department admin owns no buyer and has no buyer access, so they see every buyer. Tick the buyers they should work on.</span>
                @endif
            </div>
        @endif

        {{-- Buyers assigned by another admin are not in
             the list above and are not touched by a save
             here. Saying so stops this reading as the
             person's whole access. --}}
        @php($beyondReach = $assignedBuyers->reject(fn ($b) => $assignableBuyers->contains('id', $b->id)))
        @if($beyondReach->isNotEmpty())
            <div class="form-text mt-2">
                Also assigned to
                {{ $beyondReach->pluck('buyer_name')->implode(', ') }},
                which {{ $beyondReach->count() > 1 ? 'are' : 'is' }} outside your own buyers.
                Saving here leaves {{ $beyondReach->count() > 1 ? 'them' : 'it' }} unchanged.
            </div>
        @endif

        {{-- The read-only view of the same fact, shown by
             the shared script exactly while the widget
             above is hidden.

             Without this, a user who holds buyers but
             sits in an unscoped department would show
             NEITHER: the editable control hidden by the
             department, and the badges below unreachable
             because this branch already matched. Their
             assignment is inert while they are outside a
             scoped department, but it exists and an admin
             deciding whether to move them needs to see
             it. --}}
        @if($assignedBuyers->isNotEmpty())
            <div class="js-buyer-badges" @if($buyerAccessStartsOpen) hidden @endif>
                <label class="form-label fw-semibold d-block">
                    {{ $assignedBuyers->count() > 1 ? 'Assigned Buyers' : 'Assigned Buyer' }}
                </label>
                <div class="d-flex flex-wrap gap-1">
                    @foreach($assignedBuyers as $assignedBuyer)
                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle">
                            <i class="bi bi-tag-fill me-1" aria-hidden="true"></i>{{ $assignedBuyer->buyer_name }}
                        </span>
                    @endforeach
                </div>
                <div class="form-text">
                    Buyer access is not read for this person's current department.
                    Move them to a buyer-scoped department to edit it.
                </div>
            </div>
        @endif
    </div>
@elseif($assignedBuyers->isNotEmpty())
    <div class="uf-block">
        <label class="form-label fw-semibold d-block">
            {{ $assignedBuyers->count() > 1 ? 'Assigned Buyers' : 'Assigned Buyer' }}
        </label>
        <div class="d-flex flex-wrap gap-1">
            @foreach($assignedBuyers as $assignedBuyer)
                <span class="badge bg-primary-subtle text-primary border border-primary-subtle">
                    <i class="bi bi-tag-fill me-1" aria-hidden="true"></i>{{ $assignedBuyer->buyer_name }}
                </span>
            @endforeach
        </div>
        <div class="form-text">
            @if($user->isDepartmentAdmin())
                Owns {{ $assignedBuyers->count() > 1 ? 'these buyers' : 'this buyer' }}.
                @if($ownableBuyers->isEmpty())
                    Change from <a href="{{ route('admin.buyers.index') }}">Admin &rsaquo; Buyers</a>.
                @endif
            @else
                Inherited from the department admin who created this account.
            @endif
        </div>
    </div>
{{-- Buyer scoping is read only for Merchandising, so only a
     merchant department admin can act on this prompt. A Store
     or Accounts admin asked to "assign one from Admin › Buyers"
     would be chasing something that nothing will ever read. --}}
@elseif($user->isDepartmentAdmin() && $user->isMerchantDepartment())
    {{-- A department admin owning no buyer. The badge
         here used to read "Not assigned yet", which was
         wrong twice over when Buyer Access had just been
         set for them: they ARE assigned, and what they
         lack is ownership — a different thing, kept in a
         different column on purpose. Saying "not
         assigned" sent the admin back to the tick box
         they had already ticked.

         So both facts are stated, each by its own name. --}}
    <div class="uf-block">
        @if($buyerAccessBuyers->isNotEmpty())
            <label class="form-label fw-semibold d-block">Buyer access</label>
            <div class="d-flex flex-wrap gap-1">
                @foreach($buyerAccessBuyers as $accessBuyer)
                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle">
                        <i class="bi bi-tag-fill me-1" aria-hidden="true"></i>{{ $accessBuyer->buyer_name }}
                    </span>
                @endforeach
            </div>
            <div class="form-text">
                Assigned to {{ $buyerAccessBuyers->count() > 1 ? 'these buyers' : 'this buyer' }}.
                Owns no buyer yet — ownership is separate and is set in
                <a href="{{ route('admin.buyers.index') }}">Admin &rsaquo; Buyers</a>.
            </div>
        @else
            <label class="form-label fw-semibold d-block">Assigned Buyer</label>
            <span class="badge bg-warning-subtle text-warning border border-warning-subtle">
                <i class="bi bi-exclamation-circle me-1" aria-hidden="true"></i>No buyer yet
            </span>
            <div class="form-text">
                This department admin owns no buyer and has no buyer access.
                Ownership is set in
                <a href="{{ route('admin.buyers.index') }}">Admin &rsaquo; Buyers</a>;
                buyer access is set above.
            </div>
        @endif
    </div>
@endif

{{-- Which buyers a Merchandising department admin OWNS. The
     same field the Buyers screen writes
     (buyers.department_admin_id), offered here to a super
     admin so a second or third buyer can be given in one
     place. Ticking a buyer another admin owns moves it
     to this person; the label says so first. --}}
@if($ownableBuyers->isNotEmpty())
    <div class="uf-block">
        <input type="hidden" name="owned_buyers_control" value="1">
        <label class="form-label fw-semibold d-block mb-1">Buyers this admin owns</label>
        <div class="form-text mb-2">
            Tick every buyer this person is responsible for. They see and manage the files, styles and team of these buyers.
            A buyer that already has another owner moves to this person when you tick it.
        </div>
        <div class="uf-ticks">
            @foreach($ownableBuyers as $ownBuyer)
                @php($ownedByOther = $ownBuyer->departmentAdmin && (int) $ownBuyer->department_admin_id !== (int) $user->id)
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="owned_buyer_ids[]" value="{{ $ownBuyer->id }}"
                               id="ownBuyer{{ $ownBuyer->id }}"
                               @checked(in_array((string) $ownBuyer->id, array_map('strval', (array) old('owned_buyer_ids', $ownedBuyerIds)), true))>
                        <label class="form-check-label" for="ownBuyer{{ $ownBuyer->id }}">
                            {{ $ownBuyer->buyer_name }}
                            @if($ownedByOther)
                                <span class="text-muted small">(now {{ $ownBuyer->departmentAdmin->name }})</span>
                            @endif
                        </label>
                    </div>
            @endforeach
        </div>
    </div>
@endif
