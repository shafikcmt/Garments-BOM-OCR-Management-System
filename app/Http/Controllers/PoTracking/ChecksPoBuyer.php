<?php

namespace App\Http\Controllers\PoTracking;

use App\Models\Buyer;
use Illuminate\Http\Request;

/** A user confined to some buyers sees only their POs and PDFs. */
trait ChecksPoBuyer
{
    private function onlyMyBuyers($query, Request $request)
    {
        return $query->when($request->user()->isBuyerConfined(), fn ($q) => $q->whereIn('buyer_id', $request->user()->scopedBuyerIds()));
    }

    private function checkBuyer(Request $request, int $buyerId): void
    {
        abort_unless($request->user()->hasBuyerAccess($buyerId), 403);
    }

    private function buyers(Request $request)
    {
        $user = $request->user();

        return Buyer::active()->when($user->isBuyerConfined(), fn ($q) => $q->whereIn('id', $user->scopedBuyerIds()))
            ->orderBy('buyer_name')->get(['id', 'buyer_name']);
    }
}
