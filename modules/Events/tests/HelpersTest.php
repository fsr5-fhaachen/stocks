<?php

namespace Modules\Events\Tests;

use App\Models\User;
use App\Support\Settings;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Notification;
use Modules\Events\Actions\RegisterHelper;
use Modules\Events\Models\Event;
use Modules\Events\Models\Shift;
use Modules\Events\Models\ShiftHelper;
use Modules\Events\Models\ShiftPlan;
use Modules\Events\Notifications\HelperLinkNotification;
use Modules\Events\Support\HelperLink;
use Modules\Events\Support\SignupLink;
use Tests\TestCase;

/**
 * Tab "Helfende" of an event: the signup link (on, off, deadline, new link, code, poster), the
 * list of helpers with who sees what, adding by hand, editing, deleting, a new personal link, the
 * link by mail, and deleting old helper data (events:prune).
 */
class HelpersTest extends TestCase
{
    private Event $event;

    private ShiftPlan $plan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->activateModule('events');
        $this->event = Event::forceCreate(['name' => 'Sommerfest', 'starts_at' => '2027-06-25 10:00', 'ends_at' => '2027-06-26 02:00']);
        $this->plan = ShiftPlan::forceCreate(['event_id' => $this->event->id, 'slot_minutes' => 30]);
        $this->plan->days()->create(['date' => '2027-06-25', 'starts_minute' => 600, 'ends_minute' => 1560]);
    }

    private function manager(): User
    {
        return $this->userWithPermissions('events.view', 'events.shifts.manage');
    }

    private function helper(string $name = 'Lea Schmitz', ?string $email = 'lea@example.org'): ShiftHelper
    {
        return app(RegisterHelper::class)->handle($this->plan, ['name' => $name, 'email' => $email, 'department' => 'FB 4 Gestaltung']);
    }

    private function url(string $path = ''): string
    {
        return "/events/{$this->event->id}/helpers{$path}";
    }

    public function test_only_who_may_change_the_plan_sees_names_and_addresses(): void
    {
        $this->helper();

        $this->actingAs($this->userWithPermissions('events.view'))->getJson($this->url('/data'))->assertOk()
            ->assertJsonPath('can_manage', false)->assertJsonPath('count', 1)->assertJsonCount(0, 'helpers')->assertJsonMissing(['name' => 'Lea Schmitz']);
        $this->actingAs($this->manager())->getJson($this->url('/data'))->assertOk()
            ->assertJsonPath('can_manage', true)
            ->assertJsonPath('helpers.0.name', 'Lea Schmitz')
            ->assertJsonPath('helpers.0.email', 'lea@example.org')
            ->assertJsonPath('helpers.0.state', 'times_missing')
            ->assertJsonPath('plan.link.state', SignupLink::BLOCKED);
        $this->actingAs($this->userWithPermissions('events.view'))->postJson($this->url(), ['name' => 'Ben Becker'])->assertForbidden();
    }

    public function test_the_organizing_team_manages_helpers_of_its_own_event(): void
    {
        $member = $this->userWithPermissions('events.view', 'events.create');
        $this->actingAs($member)->postJson($this->url(), ['name' => 'Ben Becker'])->assertForbidden();

        $this->event->organizers()->attach($member->id);
        $this->actingAs($member)->postJson($this->url(), ['name' => 'Ben Becker'])->assertOk();
        $this->assertSame($member->id, ShiftHelper::sole()->added_by);
    }

    public function test_the_signup_link_is_switched_on_given_a_deadline_and_issued_anew(): void
    {
        $user = $this->manager();
        $oldToken = SignupLink::token($this->plan);

        $this->actingAs($user)->putJson($this->url('/link'), ['link_enabled' => true, 'signup_closes_at' => '2027-06-20 18:00', 'intro' => ' Hallo! ', 'show_names' => false])
            ->assertOk()->assertJsonPath('plan.link.state', SignupLink::OPEN)->assertJsonPath('plan.link.intro', 'Hallo!');
        $this->plan->refresh();
        $this->assertTrue($this->plan->link_enabled);
        $this->assertFalse($this->plan->show_names);
        $this->assertSame('2027-06-20 18:00', $this->plan->signup_closes_at->format('Y-m-d H:i'));

        $this->actingAs($user)->postJson($this->url('/link/reissue'))->assertOk();
        $this->assertSame(2, $this->plan->refresh()->link_version);
        $this->assertFalse(SignupLink::matches($this->plan, $oldToken));
        $this->get("/schichten/{$this->plan->id}/{$oldToken}")->assertNotFound();

        $this->actingAs($user)->get($this->url('/link/qr.svg'))->assertOk()->assertHeader('Content-Type', 'image/svg+xml');
        $this->actingAs($user)->get($this->url('/link/aushang.pdf'))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_helpers_are_added_edited_and_deleted_by_hand(): void
    {
        $user = $this->manager();
        $this->helper();

        // e-mail and department are optional here, the name must stay unique
        $this->actingAs($user)->postJson($this->url(), ['name' => 'Ben Becker'])->assertOk()->assertJsonCount(2, 'helpers');
        $this->actingAs($user)->postJson($this->url(), ['name' => 'LEA schmitz'])->assertJsonValidationErrors(['name' => 'Diesen Namen gibt es in diesem Plan schon.']);
        $ben = ShiftHelper::where('name', 'Ben Becker')->sole();
        $this->assertNull($ben->email);
        $this->assertNull($ben->privacy_accepted_at);

        $this->actingAs($user)->putJson($this->url("/{$ben->id}"), ['name' => 'Lea Schmitz'])->assertJsonValidationErrors('name');
        $this->actingAs($user)->putJson($this->url("/{$ben->id}"), ['name' => 'Ben  Becker-Wolf', 'email' => 'Ben@Example.org', 'note' => 'Nur abends'])->assertOk();
        $ben->refresh();
        $this->assertSame('Ben Becker-Wolf', $ben->name);
        $this->assertSame('ben becker-wolf', $ben->name_key);
        $this->assertSame('ben@example.org', $ben->email);

        $this->actingAs($user)->deleteJson($this->url(), ['ids' => ShiftHelper::pluck('id')->all()])->assertOk()->assertJsonPath('message', '2 Personen gelöscht.');
        $this->assertSame(0, ShiftHelper::count());
    }

    public function test_a_helper_of_another_plan_cannot_be_touched(): void
    {
        $other = Event::forceCreate(['name' => 'Grillfest', 'starts_at' => '2027-07-01 10:00', 'ends_at' => '2027-07-01 22:00']);
        $otherPlan = ShiftPlan::forceCreate(['event_id' => $other->id, 'slot_minutes' => 30]);
        $foreign = app(RegisterHelper::class)->handle($otherPlan, ['name' => 'Ida Vogel']);

        $this->actingAs($this->manager())->deleteJson($this->url("/{$foreign->id}"))->assertOk()->assertJsonPath('message', '0 Personen gelöscht.');
        $this->actingAs($this->manager())->postJson($this->url("/{$foreign->id}/reissue"))->assertNotFound();
        $this->assertSame(1, ShiftHelper::count());
    }

    public function test_a_new_personal_link_and_sending_it_by_mail(): void
    {
        Notification::fake();
        $user = $this->manager();
        $helper = $this->helper();
        $oldKey = HelperLink::key($helper);

        $this->actingAs($user)->postJson($this->url("/{$helper->id}/reissue"))->assertOk();
        $this->assertFalse(HelperLink::matches($helper->refresh(), $oldKey));
        $this->get("/schichten/ich/{$helper->id}/{$oldKey}")->assertNotFound();

        // without a mail server nothing goes out
        $this->actingAs($user)->postJson($this->url("/{$helper->id}/send-link"))->assertJsonValidationErrors('email');
        app(Settings::class)->set(['mail.host' => 'smtp.example.org']);
        $this->actingAs($user)->postJson($this->url("/{$helper->id}/send-link"))->assertOk();
        Notification::assertSentOnDemand(HelperLinkNotification::class, fn ($notification, $channels, $notifiable) => $notifiable->routes['mail'] === 'lea@example.org');

        // only to the own address, and not too often
        $withoutMail = $this->helper('Ben Becker', null);
        $this->actingAs($user)->postJson($this->url("/{$withoutMail->id}/send-link"))->assertJsonValidationErrors('email');
        for ($try = 1; $try < 5; $try++) {
            $this->actingAs($user)->postJson($this->url("/{$helper->id}/send-link"))->assertOk();
        }
        $this->actingAs($user)->postJson($this->url("/{$helper->id}/send-link"))->assertJsonValidationErrors('email');
    }

    public function test_old_helper_data_are_deleted_also_with_the_module_off(): void
    {
        $this->helper();
        $past = Event::forceCreate(['name' => 'Weihnachtsfeier', 'starts_at' => now()->subDays(100), 'ends_at' => now()->subDays(95)]);
        $pastPlan = ShiftPlan::forceCreate(['event_id' => $past->id, 'slot_minutes' => 30]);
        $day = $pastPlan->days()->create(['date' => now()->subDays(100)->format('Y-m-d'), 'starts_minute' => 600, 'ends_minute' => 1200]);
        Shift::forceCreate(['shift_plan_id' => $pastPlan->id, 'shift_plan_day_id' => $day->id, 'name' => 'Glühwein', 'starts_minute' => 600, 'ends_minute' => 720, 'capacity' => 1]);
        app(RegisterHelper::class)->handle($pastPlan, ['name' => 'Alt Helfer', 'email' => 'alt@example.org']);
        $this->deactivateModule('events');

        Artisan::call('events:prune');

        $this->assertSame(['Lea Schmitz'], ShiftHelper::pluck('name')->all());
        $this->assertSame(1, Shift::count());
    }

    public function test_the_settings_of_the_module(): void
    {
        $admin = $this->userWithPermissions('events.view', 'events.manage');
        $this->actingAs($this->userWithPermissions('events.view'))->get('/events/settings')->assertForbidden();
        $this->actingAs($admin)->get('/events/settings')->assertOk();

        $this->actingAs($admin)->put('/events/settings', [
            'helper_retention_days' => 30,
            'max_helpers_per_plan' => 100,
            'default_intro' => 'Hallo',
            'departments' => "FB 5\n\n FB 9 \nFB 5",
        ])->assertSessionHasNoErrors();

        $settings = app(Settings::class);
        $this->assertSame(['FB 5', 'FB 9'], $settings->get('events.departments'));
        $this->assertSame(30, $settings->get('events.helper_retention_days'));
    }
}
