<?php

namespace Modules\Catalog\Tests;

use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Catalog\Actions\AcceptRequest;
use Modules\Catalog\Enums\RequestStatus;
use Modules\Catalog\Models\CatalogRequest;
use Modules\Catalog\Notifications\ConfirmRequestNotification;
use Modules\Catalog\Notifications\NewRequestNotification;
use Modules\Loans\Actions\ConfirmLoan;
use Modules\Loans\Models\Council;
use Modules\Loans\Models\Faculty;

/**
 * Requests of guests: the form, spam protection, the confirmation link and its later status.
 */
class GuestRequestTest extends CatalogTestCase
{
    public function test_a_request_is_stored_unconfirmed_and_the_guest_gets_the_link(): void
    {
        $item = $this->released(['name' => 'Beamer']);

        $this->post('/verleih/anfrage', $this->requestFields([['id' => $item->id, 'quantity' => 1]]))
            ->assertRedirect('/anfrage/gesendet');

        $request = CatalogRequest::sole();
        $this->assertSame(RequestStatus::Unconfirmed, $request->status);
        $this->assertSame('Beamer', $request->items->sole()->name);
        $this->assertNotNull($request->privacy_accepted_at);
        Notification::assertSentTo(new AnonymousNotifiable, ConfirmRequestNotification::class, fn ($notification, $channels, $notifiable) => $notifiable->routes['mail'] === 'gast@example.com');

        $this->get('/anfrage/gesendet')->assertInertia(fn (Assert $page) => $page->where('email', 'gast@example.com'));
        $this->post('/anfrage/gesendet/mail')->assertRedirect();
        Notification::assertSentTimes(ConfirmRequestNotification::class, 2);
    }

    public function test_privacy_and_at_least_a_position_or_free_text_are_needed(): void
    {
        $this->post('/verleih/anfrage', $this->requestFields(overrides: ['privacy' => false]))->assertSessionHasErrors('privacy');
        $this->post('/verleih/anfrage', $this->requestFields())->assertSessionHasErrors('items');
        $this->assertSame(0, CatalogRequest::count());

        $this->post('/verleih/anfrage', $this->requestFields(overrides: ['free_text' => 'Eine Popcornmaschine']))->assertRedirect('/anfrage/gesendet');
        $this->assertSame(1, CatalogRequest::count());
    }

    public function test_items_the_portal_does_not_show_are_refused(): void
    {
        $hidden = $this->released(['name' => 'Nur FSR'], public: false, councils: true);

        $this->post('/verleih/anfrage', $this->requestFields([['id' => $hidden->id, 'quantity' => 1]]))->assertSessionHasErrors('items.0');
        $this->assertSame(0, CatalogRequest::count());
    }

    public function test_bots_get_the_same_answer_but_nothing_is_stored(): void
    {
        $fields = $this->requestFields(overrides: ['free_text' => 'Spam']);

        $this->post('/verleih/anfrage', [...$fields, 'website' => 'https://spam.example'])->assertRedirect('/anfrage/gesendet');
        $this->post('/verleih/anfrage', [...$fields, 'started' => Crypt::encryptString((string) now()->getTimestamp())])->assertRedirect('/anfrage/gesendet');
        $this->post('/verleih/anfrage', [...$fields, 'started' => 'kaputt'])->assertRedirect('/anfrage/gesendet');

        $this->assertSame(0, CatalogRequest::count());
        Notification::assertNothingSent();
    }

    public function test_sent_requests_are_limited_per_email(): void
    {
        $fields = $this->requestFields(overrides: ['free_text' => 'Etwas']);
        foreach (range(1, 3) as $ignored) {
            $this->post('/verleih/anfrage', $fields)->assertRedirect('/anfrage/gesendet');
        }

        $this->post('/verleih/anfrage', $fields)->assertSessionHasErrors('email');
        $this->assertSame(3, CatalogRequest::count());
    }

    public function test_the_public_portal_takes_a_faculty_and_brings_its_council(): void
    {
        $council = Council::where('number', 5)->firstOrFail();
        $faculty = Faculty::create(['name' => 'Elektrotechnik', 'council_id' => $council->id, 'is_active' => true]);

        $this->post('/verleih/anfrage', $this->requestFields(overrides: ['free_text' => 'x', 'is_external' => false]))->assertSessionHasErrors('faculty_id');
        $this->post('/verleih/anfrage', $this->requestFields(overrides: ['free_text' => 'x', 'is_external' => false, 'faculty_id' => $faculty->id]))->assertRedirect('/anfrage/gesendet');

        $request = CatalogRequest::sole();
        $this->assertSame($council->id, $request->council_id);
        $this->assertFalse($request->is_external);
    }

    public function test_the_council_portal_needs_a_council_and_knows_no_externals(): void
    {
        $this->unlockCouncils();
        $council = Council::where('number', 5)->firstOrFail();
        $fields = $this->requestFields(overrides: ['free_text' => 'x']);

        $this->post('/verleih/fsr/anfrage', $fields)->assertSessionHasErrors('council_id');
        $this->post('/verleih/fsr/anfrage', [...$fields, 'council_id' => $council->id])->assertRedirect('/anfrage/gesendet');

        $request = CatalogRequest::sole();
        $this->assertFalse($request->is_external);
        $this->assertSame($council->id, $request->council_id);
    }

    public function test_the_link_confirms_once_and_tells_the_members(): void
    {
        $member = $this->userWithPermissions('catalog.requests');
        $member->forceFill(['notification_preferences' => ['catalog.request_new' => ['mail' => true]]])->save();
        [$request, $token] = $this->sentRequest();

        $this->get("/anfrage/{$request->id}/".str_repeat('a', 43))->assertNotFound();
        $this->assertSame(RequestStatus::Unconfirmed, $request->refresh()->status);

        $this->get("/anfrage/{$request->id}/{$token}")->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Catalog::RequestShow', false)
            ->where('justConfirmed', true)
            ->where('request.status', 'open')
            ->missing('request.email'));
        $this->assertSame(RequestStatus::Open, $request->refresh()->status);
        Notification::assertSentTo($member, NewRequestNotification::class);

        $this->get("/anfrage/{$request->id}/{$token}")->assertOk();
        Notification::assertSentToTimes($member, NewRequestNotification::class, 1);
    }

    public function test_the_link_leads_to_the_borrower_page_once_the_loan_is_confirmed(): void
    {
        $item = $this->released(['name' => 'Beamer']);
        [$request, $token] = $this->sentRequest([['id' => $item->id, 'quantity' => 1]]);
        $this->get("/anfrage/{$request->id}/{$token}");

        [$loan] = app(AcceptRequest::class)->handle($this->admin(), $request->refresh());
        // the members complete the contact before they confirm
        $loan->responsible->update(['street' => 'Eupener Str. 70', 'zip' => '52066', 'city' => 'Aachen']);
        $this->get("/anfrage/{$request->id}/{$token}")->assertInertia(fn (Assert $page) => $page->where('request.status', 'accepted'));

        app(ConfirmLoan::class)->handle($loan->refresh());
        $this->get("/anfrage/{$request->id}/{$token}")->assertRedirect();
    }

    public function test_times_from_the_browser_in_utc_are_stored_in_local_time(): void
    {
        $pickup = now()->addDays(3)->setTime(10, 0);
        $this->post('/verleih/anfrage', $this->requestFields(overrides: [
            'free_text' => 'x',
            'pickup_at' => $pickup->copy()->utc()->format('Y-m-d\TH:i:s.v\Z'),
            'return_at' => $pickup->copy()->addDay()->utc()->format('Y-m-d\TH:i:s.v\Z'),
        ]))->assertRedirect('/anfrage/gesendet');

        $this->assertSame($pickup->format('Y-m-d H:i'), CatalogRequest::sole()->pickup_at->format('Y-m-d H:i'));
    }

    public function test_a_failed_request_costs_no_try_and_tags_share_the_mailbox(): void
    {
        foreach (range(1, 4) as $ignored) {
            $this->post('/verleih/anfrage', $this->requestFields())->assertSessionHasErrors('items');
        }
        foreach (['gast+1@example.com', 'gast+2@example.com', 'g.ast@example.com'] as $email) {
            $this->post('/verleih/anfrage', $this->requestFields(overrides: ['free_text' => 'x', 'email' => $email]))->assertRedirect('/anfrage/gesendet');
        }
        $this->post('/verleih/anfrage', $this->requestFields(overrides: ['free_text' => 'x', 'email' => 'gast+3@example.com']))->assertSessionHasErrors('email');
    }

    public function test_names_of_guests_become_no_links_in_mails(): void
    {
        $this->post('/verleih/anfrage', $this->requestFields(overrides: ['free_text' => 'x', 'name' => '[Konto sichern](https://evil.example/x)']));

        Notification::assertSentTo(new AnonymousNotifiable, ConfirmRequestNotification::class, function (ConfirmRequestNotification $notification, $channels, $notifiable) {
            $html = (string) $notification->toMail($notifiable)->render();

            return ! str_contains($html, 'href="https://evil.example/x"') && str_contains($html, 'Konto sichern');
        });
    }

    /**
     * Send a request and take its token out of the mail.
     *
     * @return array{0: CatalogRequest, 1: string}
     */
    private function sentRequest(array $items = []): array
    {
        $this->post('/verleih/anfrage', $this->requestFields($items, $items ? [] : ['free_text' => 'Bitte eine Leiter']))->assertRedirect('/anfrage/gesendet');
        $token = null;
        Notification::assertSentTo(new AnonymousNotifiable, ConfirmRequestNotification::class, function (ConfirmRequestNotification $notification) use (&$token) {
            $token = basename($notification->url);

            return true;
        });

        return [CatalogRequest::latest('id')->firstOrFail(), $token];
    }
}
