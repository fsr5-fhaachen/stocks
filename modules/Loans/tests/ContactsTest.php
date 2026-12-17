<?php

namespace Modules\Loans\Tests;

use Modules\Events\Models\Event;
use Modules\Loans\Models\Contact;
use Modules\Loans\Models\Council;

/**
 * Contacts, councils and the loans of events.
 */
class ContactsTest extends LoansTestCase
{
    public function test_contacts_are_created_changed_and_found(): void
    {
        $user = $this->userWithPermissions('loans.view', 'loans.manage');

        $this->actingAs($user)->post('/loans/contacts', ['name' => 'Max Muster', 'email' => 'max@example.com', 'council_id' => Council::first()->id])
            ->assertRedirect();
        $contact = Contact::where('name', 'Max Muster')->firstOrFail();
        $this->assertSame(['Telefon', 'Straße', 'PLZ', 'Ort'], $contact->missingFields());

        $this->actingAs($user)->putJson("/loans/contacts/{$contact->id}", ['name' => 'Max Muster', 'email' => 'max@example.com', 'phone' => '1', 'street' => 'A 1', 'zip' => '1', 'city' => 'B'])
            ->assertOk()->assertJsonPath('missing', []);
        $this->actingAs($user)->getJson('/loans/contacts/search?search=max')->assertOk()->assertJsonPath('0.id', $contact->id);
        // created inside a form: the contact comes back as json
        $this->actingAs($user)->postJson('/loans/contacts', ['name' => 'Neu'])->assertCreated()->assertJsonPath('name', 'Neu');
    }

    public function test_contact_data_are_hidden_without_manage(): void
    {
        $loan = $this->draft([$this->item()]);

        $this->actingAs($this->userWithPermissions('loans.view'))->get("/loans/{$loan->id}")->assertOk()
            ->assertInertia(fn ($page) => $page->component('Loans::Loans/Show', false)->missing('loan.responsible.email')->where('loan.responsible.name', 'Erika Muster'));
        $this->actingAs($this->userWithPermissions('loans.view', 'loans.manage'))->get("/loans/{$loan->id}")
            ->assertInertia(fn ($page) => $page->where('loan.responsible.email', 'erika@example.com'));
        $this->actingAs($this->userWithPermissions('loans.view'))->get('/loans/contacts')->assertForbidden();
    }

    public function test_a_contact_with_loans_is_not_deleted(): void
    {
        $loan = $this->draft([$this->item()]);
        $user = $this->userWithPermissions('loans.view', 'loans.manage');

        $this->actingAs($user)->delete("/loans/contacts/{$loan->responsible_contact_id}")->assertSessionHasErrors('contact');
        $other = $this->contact(['name' => 'Ohne Buchung']);
        $this->actingAs($user)->delete("/loans/contacts/{$other->id}")->assertRedirect('/loans/contacts');
        $this->assertModelMissing($other);
    }

    public function test_councils_are_kept_by_admins(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post('/loans/councils', ['number' => 11, 'name' => 'FSR 11'])->assertSessionHasNoErrors();
        $council = Council::where('number', 11)->firstOrFail();
        $this->actingAs($admin)->put("/loans/councils/{$council->id}", ['number' => 11, 'name' => 'FSR 11', 'is_active' => false]);
        $this->assertNotContains($council->id, array_column(Council::options(), 'value'));

        $this->actingAs($this->userWithPermissions('loans.view', 'loans.manage'))->post('/loans/councils', ['number' => 12, 'name' => 'X'])->assertForbidden();
    }

    public function test_events_bracket_loans_and_suggest_their_time(): void
    {
        $user = $this->userWithPermissions('loans.view', 'loans.manage', 'events.view', 'events.create');
        $start = now()->addDays(3)->setTime(14, 0);
        $this->actingAs($user)->post('/events', ['name' => 'Sommerfest', 'starts_at' => $start->format('Y-m-d H:i'), 'ends_at' => $start->copy()->addHours(12)->format('Y-m-d H:i'), 'place' => 'Wiese'])->assertRedirect();
        $event = Event::firstOrFail();
        $contact = $this->contact();
        $this->actingAs($user)->putJson("/loans/events/{$event->id}/borrower", ['contact_id' => $contact->id])->assertOk();

        // times, suggested borrower and the responsible member of the event go into a new loan
        $this->actingAs($user)->get("/loans/create?event={$event->id}")
            ->assertInertia(fn ($page) => $page->where('loan.event_id', $event->id)->where('loan.pickup_at', $start->format('Y-m-d\\TH:i'))
                ->where('loan.responsible.id', $contact->id)->where('loan.responsible_user_id', $user->id));

        $loan = $this->draft([$this->item(['name' => 'Bierbank'])], data: ['event_id' => $event->id]);
        $this->actingAs($user)->getJson("/loans/events/{$event->id}/material")->assertOk()
            ->assertJsonPath('loans.0.id', $loan->id)->assertJsonPath('materials.0.name', 'Bierbank')->assertJsonPath('borrower.id', $contact->id);
        $this->actingAs($user)->get("/events/{$event->id}")
            ->assertInertia(fn ($page) => $page->where('facts.0.label', 'Material')->where('facts.0.text', '1 Buchung')->where('event.delete_blocked', 'Die Veranstaltung hat Buchungen und bleibt gespeichert.'));
        $this->actingAs($user)->get('/events')->assertInertia(fn ($page) => $page->where('events.0.badges.0.text', '1 Buchung'));
        $this->actingAs($user)->delete("/events/{$event->id}")->assertSessionHasErrors('event');
        $this->assertModelExists($event);

        // free members see the material, but do not change the suggestion
        $free = $this->userWithPermissions('loans.view', 'events.view');
        $this->actingAs($free)->getJson("/loans/events/{$event->id}/material")->assertOk()->assertJsonPath('councils', []);
        $this->actingAs($free)->putJson("/loans/events/{$event->id}/borrower", ['contact_id' => null])->assertForbidden();
        $this->actingAs($free)->post('/events', ['name' => 'X'])->assertForbidden();
    }

    public function test_the_old_addresses_of_events_lead_to_the_event_module(): void
    {
        $user = $this->userWithPermissions('loans.view', 'events.view');
        $event = Event::forceCreate(['name' => 'Grillfest', 'starts_at' => now(), 'ends_at' => now()->addHours(5)]);

        $this->actingAs($user)->get('/loans/events')->assertRedirect('/events')->assertStatus(301);
        $this->actingAs($user)->get("/loans/events/{$event->id}")->assertRedirect("/events/{$event->id}")->assertStatus(301);
        $this->actingAs($user)->get("/events/{$event->id}/material")->assertOk()
            ->assertInertia(fn ($page) => $page->component('Events::Events/Show', false)->where('tab', 'material')->where('tabs.0.component', 'Loans::EventTab'));
    }
}
