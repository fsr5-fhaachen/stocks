<?php

namespace Modules\Events\Tests;

use App\Models\User;
use Modules\Events\Models\Event;
use Tests\TestCase;

/**
 * Events: list, page, create, change, delete, and who may do what.
 */
class EventsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->activateModule('events');
    }

    private function event(array $attributes = []): Event
    {
        return Event::forceCreate([
            'name' => 'Sommerfest',
            'starts_at' => now()->addDays(3)->setTime(14, 0),
            'ends_at' => now()->addDays(3)->setTime(23, 0),
            ...$attributes,
        ]);
    }

    public function test_switched_off_there_are_no_event_pages(): void
    {
        $this->deactivateModule('events');

        $this->actingAs($this->admin())->get('/events')->assertNotFound();
    }

    public function test_the_list_shows_coming_and_past_events(): void
    {
        $this->event(['name' => 'Grillfest']);
        $this->event(['name' => 'Erstiwoche', 'starts_at' => now()->subDays(10), 'ends_at' => now()->subDays(9)]);
        $user = $this->userWithPermissions('events.view');

        $this->actingAs($user)->get('/events')->assertOk()
            ->assertInertia(fn ($page) => $page->component('Events::Events/Index', false)->has('events', 1)->where('events.0.name', 'Grillfest'));
        $this->actingAs($user)->get('/events?past=1')
            ->assertInertia(fn ($page) => $page->has('events', 1)->where('events.0.name', 'Erstiwoche'));
        $this->actingAs($this->userWithPermissions('loans.view'))->get('/events')->assertForbidden();
    }

    public function test_creating_makes_the_creator_responsible_and_keeps_the_team(): void
    {
        $user = $this->userWithPermissions('events.view', 'events.create');
        $helper = User::factory()->create();

        $this->actingAs($user)->post('/events', [
            'name' => 'Sommerfest', 'starts_at' => '2027-06-01 14:00', 'ends_at' => '2027-06-02 02:00', 'place' => 'Wiese', 'organizer_ids' => [$helper->id],
        ])->assertRedirect();

        $event = Event::firstOrFail();
        $this->assertSame($user->id, $event->responsible_user_id);
        $this->assertSame($user->id, $event->created_by);
        $this->assertTrue($event->isOrganizer($helper));

        $this->actingAs($user)->postJson('/events', ['name' => 'Spieleabend', 'starts_at' => '2027-06-05 18:00', 'ends_at' => '2027-06-05 23:00'])
            ->assertCreated()->assertJsonPath('label', 'Spieleabend (05.06.2027)');
        $this->actingAs($user)->post('/events', ['name' => 'X', 'starts_at' => '2027-06-05 18:00', 'ends_at' => '2027-06-05 17:00'])->assertSessionHasErrors('ends_at');
        $this->actingAs($user)->post('/events', ['name' => 'X', 'starts_at' => '2027-06-05 18:00', 'ends_at' => '2027-06-05 20:00', 'responsible_user_id' => User::factory()->create(['is_disabled' => true])->id])
            ->assertSessionHasErrors('responsible_user_id');
    }

    public function test_only_managers_and_the_own_team_change_an_event(): void
    {
        $creator = $this->userWithPermissions('events.view', 'events.create');
        $organizer = $this->userWithPermissions('events.view', 'events.create');
        $stranger = $this->userWithPermissions('events.view', 'events.create');
        $manager = $this->userWithPermissions('events.view', 'events.manage');
        $event = $this->event();
        $event->forceFill(['created_by' => $creator->id])->save();
        $event->organizers()->attach($organizer);
        $data = ['name' => 'Sommerfest 2', 'starts_at' => '2027-06-01 14:00', 'ends_at' => '2027-06-01 23:00'];

        foreach ([$creator, $organizer, $manager] as $user) {
            $this->actingAs($user)->put("/events/{$event->id}", $data)->assertSessionHasNoErrors();
        }
        $this->actingAs($stranger)->put("/events/{$event->id}", $data)->assertForbidden();
        $this->actingAs($stranger)->get("/events/{$event->id}")->assertOk()->assertInertia(fn ($page) => $page->where('event.can_update', false));
        $this->actingAs($this->userWithPermissions('events.view'))->delete("/events/{$event->id}")->assertForbidden();

        $this->actingAs($organizer)->delete("/events/{$event->id}")->assertRedirect('/events');
        $this->assertModelMissing($event);
    }

    public function test_an_unknown_tab_is_not_found(): void
    {
        $event = $this->event();
        $user = $this->userWithPermissions('events.view');

        $this->actingAs($user)->get("/events/{$event->id}")->assertOk()->assertInertia(fn ($page) => $page->component('Events::Events/Show', false)->where('tab', 'overview'));
        $this->actingAs($user)->get("/events/{$event->id}/nothing")->assertNotFound();
    }

    public function test_the_menu_has_its_own_section(): void
    {
        $this->actingAs($this->userWithPermissions('events.view'))->get('/dashboard')
            ->assertInertia(fn ($page) => $page->where('navigation', fn ($sections) => collect($sections)->contains('key', 'events')));
    }
}
