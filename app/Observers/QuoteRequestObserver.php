<?php

namespace App\Observers;

use App\Models\QuoteRequest;
use App\Notifications\AdminNotifier;
use App\Notifications\QuoteRequested;
use Illuminate\Support\Facades\Auth;

class QuoteRequestObserver
{
    public function created(QuoteRequest $quote): void
    {
        // Imported historical requests are not new work.
        if (filled($quote->legacy_id)) {
            return;
        }

        $quoteId = $quote->getKey();
        $actorId = Auth::id();

        // Items are added after the request in the same transaction; read them once it commits.
        AdminNotifier::afterCommit(function () use ($quoteId, $actorId): void {
            if ($quote = QuoteRequest::find($quoteId)) {
                AdminNotifier::toPermissionHolders(QuoteRequested::fromQuote($quote), $actorId);
            }
        });
    }
}
