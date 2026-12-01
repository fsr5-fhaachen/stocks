<?php

namespace Modules\Catalog\Actions;

use App\Support\Notifications\NotificationEvents;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Modules\Catalog\Enums\RequestStatus;
use Modules\Catalog\Models\CatalogRequest;
use Modules\Catalog\Notifications\RequestDeclinedNotification;
use Modules\Catalog\Support\RequestBadge;
use Modules\Loans\Models\Loan;
use Modules\Loans\Support\LoanPage;

/**
 * The draft loan of an accepted request was cancelled before it was confirmed: the request counts
 * as declined (the reason of the cancellation as its reason) and the guest gets the mail of a
 * declined request. Without it the guest heard nothing, the draft has no borrower page yet. A
 * confirmed loan tells its borrower itself (LoanCancelled), the request stays accepted then.
 */
class WithdrawAcceptance
{
    public function handle(Loan $loan): void
    {
        if (LoanPage::exists($loan)) {
            return;
        }
        $request = CatalogRequest::where('loan_id', $loan->id)->where('status', RequestStatus::Accepted)->first();
        // one statement with the status as condition: the mail goes out once
        if ($request === null || CatalogRequest::whereKey($request->id)->where('status', RequestStatus::Accepted)->update([
            'status' => RequestStatus::Declined,
            'decided_at' => now(),
            'decided_by' => auth()->id() ?? $request->decided_by,
            'decline_reason' => filled($loan->cancelled_reason) ? trim($loan->cancelled_reason) : null,
        ]) === 0) {
            return;
        }
        $request->refresh();
        DB::afterCommit(fn () => RequestBadge::forget());

        if (! NotificationEvents::isMuted()) {
            DB::afterCommit(fn () => Notification::route('mail', $request->email)->notify(new RequestDeclinedNotification($request)));
        }
    }
}
