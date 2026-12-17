<?php

namespace Modules\Events\Tests;

use App\Support\Settings;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Modules\Events\Models\Event;
use Modules\Events\Models\Shift;
use Modules\Events\Models\ShiftHelper;
use Modules\Events\Models\ShiftPlan;
use Modules\Events\Notifications\HelperLinkNotification;
use Modules\Events\Support\HelperLink;
use Modules\Events\Support\SignupLink;
use Tests\TestCase;

/**
 * Signup to a shift plan without an account: the link of the plan, name, e-mail and department,
 * the personal link with times and wishes, signing off, the mail with the link and the spam
 * protection.
 */
class HelperSignupTest extends TestCase
{
    private const DEPARTMENT = 'FB 5 Elektrotechnik und Informationstechnik';

    private ShiftPlan $plan;

    private Shift $shift;

    protected function setUp(): void
    {
        parent::setUp();
        $this->activateModule('events');
        $event = Event::forceCreate(['name' => 'Sommerfest', 'starts_at' => '2027-06-25 10:00', 'ends_at' => '2027-06-26 02:00']);
        $this->plan = ShiftPlan::forceCreate(['event_id' => $event->id, 'slot_minutes' => 30, 'link_enabled' => true]);
        $day = $this->plan->days()->create(['date' => '2027-06-25', 'starts_minute' => 600, 'ends_minute' => 1560]);
        $this->shift = Shift::forceCreate(['shift_plan_id' => $this->plan->id, 'shift_plan_day_id' => $day->id, 'name' => 'Bierausschank',
            'starts_minute' => 720, 'ends_minute' => 810, 'capacity' => 2]);
    }

    private function signupUrl(): string
    {
        return '/schichten/'.$this->plan->id.'/'.SignupLink::token($this->plan->refresh());
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function signUp(array $overrides = []): TestResponse
    {
        return $this->post($this->signupUrl(), [
            'name' => 'Lea Schmitz',
            'email' => 'Lea@Example.org',
            'department' => self::DEPARTMENT,
            'privacy' => true,
            'website' => '',
            'started' => Crypt::encryptString((string) (now()->getTimestamp() - 10)),
            ...$overrides,
        ]);
    }

    private function helperUrl(ShiftHelper $helper, string $step = ''): string
    {
        return '/schichten/ich/'.$helper->id.'/'.HelperLink::key($helper).$step;
    }

    public function test_the_signup_page_needs_the_right_token_and_an_open_link(): void
    {
        $this->get('/schichten/'.$this->plan->id.'/'.str_repeat('a', 43))->assertNotFound();
        $this->get($this->signupUrl())->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertInertia(fn (AssertableInertia $page) => $page->component('Events::Public/Signup', false)
                ->where('plan.event.name', 'Sommerfest')->where('known', null)->has('departments', 11));

        // blocked: only the right token learns it
        $this->plan->forceFill(['link_enabled' => false])->save();
        $this->get($this->signupUrl())->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('Events::Public/Closed', false)->where('reason', 'Die Anmeldung ist gerade nicht offen.'));
        $this->plan->forceFill(['link_enabled' => true, 'signup_closes_at' => now()->subMinute()])->save();
        $this->get($this->signupUrl())->assertInertia(fn (AssertableInertia $page) => $page->where('reason', 'Der Anmeldeschluss ist vorbei.'));
        $this->signUp()->assertNotFound();

        // a new link makes the old one invalid
        $old = $this->signupUrl();
        $this->plan->forceFill(['signup_closes_at' => null, 'link_version' => 2])->save();
        $this->get($old)->assertNotFound();
        $this->get($this->signupUrl())->assertOk();
    }

    public function test_a_helper_signs_up_and_gets_the_personal_link_by_mail(): void
    {
        Notification::fake();
        app(Settings::class)->set(['mail.host' => 'smtp.example.org']);

        $response = $this->signUp();

        $helper = ShiftHelper::sole();
        $response->assertRedirect(HelperLink::url($helper, 'zeiten'))->assertCookie(HelperLink::cookieName($this->plan->id));
        $this->assertSame('Lea Schmitz', $helper->name);
        $this->assertSame('lea@example.org', $helper->email);
        $this->assertSame(self::DEPARTMENT, $helper->department);
        $this->assertNotNull($helper->privacy_accepted_at);
        $this->assertNotNull($this->plan->refresh()->first_opened_at);
        Notification::assertSentOnDemand(HelperLinkNotification::class, function (HelperLinkNotification $notification, array $channels, object $notifiable) use ($helper) {
            $message = $notification->message($notifiable);

            return $notifiable->routes['mail'] === 'lea@example.org' && $message->url === HelperLink::url($helper) && $message->greeting === null;
        });

        // the browser remembers the helper and asks "Weiter als Lea?"
        $this->withCookie(HelperLink::cookieName($this->plan->id), $helper->id.'|'.HelperLink::key($helper))
            ->get($this->signupUrl())->assertInertia(fn (AssertableInertia $page) => $page->where('known.first_name', 'Lea'));
    }

    public function test_without_a_mail_server_the_signup_works_without_a_mail(): void
    {
        Notification::fake();

        $this->signUp()->assertRedirect()->assertSessionHas('helperMail', 'none');

        $this->assertSame(1, ShiftHelper::count());
        Notification::assertNothingSent();
    }

    public function test_the_signup_checks_its_fields(): void
    {
        $this->signUp(['name' => 'Lea'])->assertSessionHasErrors('name');
        $this->signUp(['name' => "Lea\u{0007} Schmitz"])->assertSessionHasErrors('name');
        $this->signUp(['email' => 'keine-adresse'])->assertSessionHasErrors('email');
        $this->signUp(['department' => 'Fachschaftsrat'])->assertSessionHasErrors('department');
        $this->signUp(['privacy' => false])->assertSessionHasErrors('privacy');
        $this->assertSame(0, ShiftHelper::count());

        // answer F18: the same name is not allowed twice, whatever the case and spaces
        $this->signUp()->assertSessionHasNoErrors();
        $this->signUp(['name' => 'lea   SCHMITZ', 'email' => 'other@example.org'])->assertSessionHasErrors(['name' => 'Dieser Name ist schon angemeldet. Bist du das? Frag die Orga nach deinem Link.']);
        $this->assertSame(1, ShiftHelper::count());
    }

    public function test_spam_protection_and_limits(): void
    {
        // bots fill the hidden field: nothing is stored
        $this->signUp(['website' => 'https://spam.example'])->assertSessionHasNoErrors();
        // too fast: people get a hint
        $this->signUp(['started' => Crypt::encryptString((string) now()->getTimestamp())])->assertSessionHasErrors(['name' => 'Bitte noch einmal absenden.']);
        $this->assertSame(0, ShiftHelper::count());

        // at most three helpers per mailbox ("+tag" and dots ignored)
        foreach (['Anna Eins', 'Anna Zwei', 'Anna Drei'] as $index => $name) {
            $this->signUp(['name' => $name, 'email' => "a.nna+{$index}@example.org"])->assertSessionHasNoErrors();
        }
        $this->signUp(['name' => 'Anna Vier', 'email' => 'anna@example.org'])->assertSessionHasErrors('email');

        // most helpers per plan
        app(Settings::class)->set(['events.max_helpers_per_plan' => 3]);
        $this->signUp(['name' => 'Ben Fünf'])->assertSessionHasErrors('name');
        $this->assertSame(3, ShiftHelper::count());
    }

    public function test_times_and_wishes_on_the_personal_page(): void
    {
        $this->signUp();
        $helper = ShiftHelper::sole();
        $dayId = $this->shift->shift_plan_day_id;

        $this->get($this->helperUrl($helper, '/zeiten'))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('Events::Public/Helper', false)->where('step', 'times')->where('lockReason', null));
        $this->get('/schichten/ich/'.$helper->id.'/'.str_repeat('b', 43))->assertNotFound();

        // touching times are merged; nothing outside the window
        $this->put($this->helperUrl($helper, '/zeiten'), ['times' => [], 'max_shifts' => null])->assertSessionHasErrors('times');
        $this->put($this->helperUrl($helper, '/zeiten'), ['times' => [['day' => $dayId, 'start' => 300, 'end' => 700]]])->assertSessionHasErrors('times.0');
        $this->put($this->helperUrl($helper, '/zeiten'), [
            'times' => [['day' => $dayId, 'start' => 750, 'end' => 840], ['day' => $dayId, 'start' => 690, 'end' => 750], ['day' => $dayId, 'start' => 1440, 'end' => 1560]],
            'max_shifts' => 2,
            'note' => 'Bitte nicht an die Kasse.',
        ])->assertRedirect(HelperLink::url($helper, 'wuensche'));

        $helper->refresh()->load('availabilities');
        $this->assertSame([[690, 840], [1440, 1560]], $helper->availabilities->map(fn ($free) => [$free->starts_minute, $free->ends_minute])->all());
        $this->assertSame(2, $helper->max_shifts);
        $this->assertTrue($helper->covers($this->shift));

        // wishes: "Normal" is not stored, shifts of other plans are ignored
        $this->put($this->helperUrl($helper, '/wuensche'), ['levels' => [$this->shift->id => 1, 99999 => -1]])->assertRedirect(HelperLink::url($helper));
        $this->assertSame([1], $helper->preferences()->pluck('level')->map->value->all());
        $this->put($this->helperUrl($helper, '/wuensche'), ['levels' => [$this->shift->id => 0]]);
        $this->assertSame(0, $helper->preferences()->count());
        $this->assertNotNull($helper->refresh()->preferences_saved_at);
    }

    public function test_after_the_deadline_only_the_organizers_change_times(): void
    {
        $this->signUp();
        $helper = ShiftHelper::sole();
        $this->plan->forceFill(['signup_closes_at' => now()->subMinute()])->save();
        $times = ['times' => [['day' => $this->shift->shift_plan_day_id, 'start' => 600, 'end' => 900]]];

        $this->get($this->helperUrl($helper))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('lockReason', 'Die Anmeldung ist geschlossen. Für Änderungen sprich bitte die Orga an.'));
        $this->put($this->helperUrl($helper, '/zeiten'), $times)->assertSessionHasErrors('times');

        $this->actingAs($this->userWithPermissions('events.view', 'events.shifts.manage'))
            ->put($this->helperUrl($helper, '/zeiten'), $times)->assertSessionHasNoErrors();
        $this->assertSame(1, $helper->availabilities()->count());
    }

    public function test_signing_off_deletes_everything_of_the_helper(): void
    {
        $this->signUp();
        $helper = ShiftHelper::sole();
        $this->put($this->helperUrl($helper, '/zeiten'), ['times' => [['day' => $this->shift->shift_plan_day_id, 'start' => 600, 'end' => 900]]]);
        $this->put($this->helperUrl($helper, '/wuensche'), ['levels' => [$this->shift->id => -1]]);
        $url = $this->helperUrl($helper);

        $this->delete($url)->assertRedirect('/schichten/abgemeldet');

        $this->assertSame(0, ShiftHelper::count());
        $this->assertDatabaseCount('shift_availabilities', 0);
        $this->assertDatabaseCount('shift_preferences', 0);
        $this->get($url)->assertNotFound();
        $this->assertSame(1, Shift::count());
    }

    public function test_the_pages_are_gone_while_the_module_is_off(): void
    {
        $this->signUp();
        $helper = ShiftHelper::sole();
        $this->deactivateModule('events');

        $this->get($this->signupUrl())->assertNotFound();
        $this->get($this->helperUrl($helper))->assertNotFound();
    }
}
