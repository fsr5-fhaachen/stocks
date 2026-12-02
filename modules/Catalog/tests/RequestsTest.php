<?php

namespace Modules\Catalog\Tests;

use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Catalog\Actions\SubmitRequest;
use Modules\Catalog\Enums\Portal;
use Modules\Catalog\Enums\RequestStatus;
use Modules\Catalog\Models\CatalogRequest;
use Modules\Catalog\Notifications\RequestDeclinedNotification;
use Modules\Loans\Enums\LoanStatus;
use Modules\Loans\Models\Contact;
use Modules\Loans\Models\Loan;
use Modules\Loans\Notifications\LoanCancelled;

/**
 * Requests for the members: list, accept (contact and draft loan), decline, permissions, prune.
 */
class RequestsTest extends CatalogTestCase
{
    public function test_the_list_hides_unconfirmed_requests_unless_asked(): void
    {
        $unconfirmed = $this->request();
        $open = $this->request(confirmed: true);
        $member = $this->userWithPermissions('catalog.requests');

        $this->actingAs($member)->get('/catalog/requests')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Catalog::Requests/Index', false)
            ->has('requests.data', 1)
            ->where('requests.data.0.number', $open->number));
        $this->actingAs($member)->get('/catalog/requests?unconfirmed=1')->assertInertia(fn (Assert $page) => $page->has('requests.data', 2));
        $this->actingAs($member)->get("/catalog/requests/{$unconfirmed->id}")->assertOk();
    }

    public function test_members_without_the_permission_see_no_requests(): void
    {
        $request = $this->request(confirmed: true);
        $user = $this->userWithPermissions('loans.view');

        $this->actingAs($user)->get('/catalog/requests')->assertForbidden();
        $this->actingAs($user)->get("/catalog/requests/{$request->id}")->assertForbidden();
        $this->actingAs($user)->post("/catalog/requests/{$request->id}/decline")->assertForbidden();
    }

    public function test_accepting_needs_the_permission_to_manage_loans(): void
    {
        $request = $this->request(confirmed: true);

        $this->actingAs($this->userWithPermissions('catalog.requests'))->post("/catalog/requests/{$request->id}/accept")->assertForbidden();
        $this->assertSame(RequestStatus::Open, $request->refresh()->status);
    }

    public function test_accepting_creates_the_contact_and_a_draft_with_free_pieces_first(): void
    {
        $pieces = collect(range(1, 3))->map(fn () => $this->released(['name' => 'Stehtisch']));
        $beamer = $this->released(['name' => 'Beamer']);
        $request = $this->request([['id' => $pieces[0]->id, 'quantity' => 2], ['id' => $beamer->id, 'quantity' => 1]], confirmed: true);
        // one table is taken in that time
        $this->confirmed([$pieces[0]], $request->pickup_at->copy(), $request->return_at->copy());
        $admin = $this->admin();

        $this->actingAs($admin)->get("/catalog/requests/{$request->id}")->assertInertia(fn (Assert $page) => $page
            ->where('request.items.0.free', 2)
            ->where('request.items.0.total', 3)
            ->where('contact', null));

        $this->actingAs($admin)->post("/catalog/requests/{$request->id}/accept")->assertRedirect();

        $request->refresh();
        $this->assertSame(RequestStatus::Accepted, $request->status);
        $loan = $request->loan;
        $this->assertSame(LoanStatus::Draft, $loan->status);
        $this->assertSame('Sommerfest', $loan->purpose);
        $this->assertSame('gast@example.com', $loan->responsible->email);
        $this->assertEqualsCanonicalizing([$pieces[1]->id, $pieces[2]->id, $beamer->id], $loan->loanItems()->pluck('item_id')->all());
    }

    public function test_accepting_finds_the_kind_when_the_first_piece_broke(): void
    {
        $pieces = collect(range(1, 3))->map(fn () => $this->released(['name' => 'Stehtisch']));
        $request = $this->request([['id' => $pieces[0]->id, 'quantity' => 3]], confirmed: true);
        $pieces[0]->forceFill(['condition_id' => $this->conditionId('defekt')])->save();

        $this->actingAs($this->admin())->post("/catalog/requests/{$request->id}/accept")->assertRedirect()->assertSessionHas('warning');

        $this->assertEqualsCanonicalizing([$pieces[1]->id, $pieces[2]->id], $request->refresh()->loan->loanItems()->pluck('item_id')->all());
    }

    public function test_the_loan_links_back_to_its_request(): void
    {
        $request = $this->request(confirmed: true);
        $admin = $this->admin();
        $this->actingAs($admin)->post("/catalog/requests/{$request->id}/accept");
        $loan = $request->refresh()->loan;

        $this->actingAs($admin)->get("/loans/{$loan->id}")->assertInertia(fn (Assert $page) => $page
            ->where('origins.0.text', $request->number)
            ->where('origins.0.href', "/catalog/requests/{$request->id}"));

        $this->deactivateModule('catalog');
        $this->actingAs($admin)->get("/loans/{$loan->id}")->assertInertia(fn (Assert $page) => $page->where('origins', []));
    }

    public function test_accepting_reuses_the_contact_with_the_same_email(): void
    {
        $contact = $this->contact(['email' => 'Gast@Example.com']);
        $request = $this->request(confirmed: true);

        $this->actingAs($this->admin())->get("/catalog/requests/{$request->id}")->assertInertia(fn (Assert $page) => $page->where('contact.id', $contact->id));
        $this->actingAs($this->admin())->post("/catalog/requests/{$request->id}/accept")->assertRedirect();

        $this->assertSame($contact->id, $request->refresh()->loan->responsible_contact_id);
        $this->assertSame(1, Contact::count());
    }

    public function test_cancelling_the_draft_of_a_request_tells_the_guest_once(): void
    {
        $request = $this->request([['id' => $this->released(['name' => 'Beamer'])->id, 'quantity' => 1]], confirmed: true);
        $admin = $this->admin();
        $this->actingAs($admin)->post("/catalog/requests/{$request->id}/accept")->assertRedirect();
        $loan = $request->refresh()->loan;

        $this->actingAs($admin)->post("/loans/{$loan->id}/cancel", ['reason' => 'Beamer ist kaputt'])->assertSessionHasNoErrors();

        $request->refresh();
        $this->assertSame(RequestStatus::Declined, $request->status);
        $this->assertSame('Beamer ist kaputt', $request->decline_reason);
        Notification::assertSentTo(new AnonymousNotifiable, RequestDeclinedNotification::class, fn (RequestDeclinedNotification $notification) => str_contains(implode(' ', $notification->message(new AnonymousNotifiable)->lines), 'Beamer ist kaputt'));
        Notification::assertSentTimes(RequestDeclinedNotification::class, 1);
    }

    public function test_a_confirmed_loan_of_a_request_tells_its_borrower_itself(): void
    {
        $request = $this->request([['id' => $this->released(['name' => 'Beamer'])->id, 'quantity' => 1]], confirmed: true);
        $admin = $this->admin();
        $this->actingAs($admin)->post("/catalog/requests/{$request->id}/accept")->assertRedirect();
        $loan = $request->refresh()->loan;
        // confirmed as usual (the full checks of ConfirmLoan are tested in the loans)
        $loan->forceFill(['status' => LoanStatus::Confirmed, 'confirmed_at' => now(), 'borrower_contact_id' => $loan->responsible_contact_id])->save();

        $this->actingAs($admin)->post("/loans/{$loan->id}/cancel", ['reason' => 'Feier fällt aus'])->assertSessionHasNoErrors();

        $this->assertSame(RequestStatus::Accepted, $request->refresh()->status);
        Notification::assertNotSentTo(new AnonymousNotifiable, RequestDeclinedNotification::class);
        Notification::assertSentTo($loan, LoanCancelled::class);
    }

    public function test_declining_mails_the_reason_once(): void
    {
        $request = $this->request(confirmed: true);
        $member = $this->userWithPermissions('catalog.requests');

        $this->actingAs($member)->post("/catalog/requests/{$request->id}/decline", ['reason' => 'Schon verliehen'])->assertRedirect();

        $request->refresh();
        $this->assertSame(RequestStatus::Declined, $request->status);
        $this->assertSame('Schon verliehen', $request->decline_reason);
        $this->assertSame($member->id, $request->decided_by);
        Notification::assertSentTo(new AnonymousNotifiable, RequestDeclinedNotification::class);

        $this->actingAs($member)->post("/catalog/requests/{$request->id}/decline")->assertSessionHasErrors();
        Notification::assertSentTimes(RequestDeclinedNotification::class, 1);
    }

    public function test_prune_deletes_old_unconfirmed_and_declined_requests_only(): void
    {
        $old = $this->request();
        $declined = $this->request(confirmed: true);
        $declined->forceFill(['status' => RequestStatus::Declined, 'decided_at' => now()->subDays(31)])->save();
        $open = $this->request(confirmed: true);
        CatalogRequest::query()->update(['created_at' => now()->subDays(40)]);
        $fresh = $this->request();

        $this->artisan('catalog:prune')->assertSuccessful();

        $this->assertModelMissing($old);
        $this->assertModelMissing($declined);
        $this->assertModelExists($open);
        $this->assertModelExists($fresh);
    }

    public function test_prune_deletes_accepted_requests_three_months_after_their_loan_ended(): void
    {
        $accepted = function (LoanStatus $status, array $times): CatalogRequest {
            $request = $this->request(confirmed: true);
            $loan = $this->draft();
            $loan->forceFill(['status' => $status, ...$times])->saveQuietly();
            $request->forceFill(['status' => RequestStatus::Accepted, 'decided_at' => now()->subYear(), 'loan_id' => $loan->id])->save();

            return $request;
        };
        $returnedLongAgo = $accepted(LoanStatus::Closed, ['returned_at' => now()->subMonths(3)->subDay()]);
        $returnedRecently = $accepted(LoanStatus::ClosedWithDefects, ['returned_at' => now()->subMonths(2)]);
        $cancelledLongAgo = $accepted(LoanStatus::Cancelled, ['cancelled_at' => now()->subMonths(4)]);
        $stillOut = $accepted(LoanStatus::Issued, []);
        $loanGone = $accepted(LoanStatus::Draft, []);
        Loan::whereKey($loanGone->loan_id)->delete();

        $this->artisan('catalog:prune')->assertSuccessful();

        $this->assertModelMissing($returnedLongAgo);
        $this->assertModelMissing($cancelledLongAgo);
        $this->assertModelMissing($loanGone);
        $this->assertModelExists($returnedRecently);
        $this->assertModelExists($stillOut);
    }

    /**
     * A request of the public portal, optionally confirmed (open).
     *
     * @param  list<array{id: int, quantity: int}>  $items
     */
    private function request(array $items = [], bool $confirmed = false): CatalogRequest
    {
        [$request] = app(SubmitRequest::class)->handle(Portal::Public, [
            ...$this->requestFields($items, $items ? [] : ['free_text' => 'Bitte eine Leiter']),
            'is_external' => true,
        ]);
        if ($confirmed) {
            $request->forceFill(['status' => RequestStatus::Open, 'confirmed_at' => now()])->save();
        }

        return $request->refresh();
    }
}
