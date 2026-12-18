<?php

namespace Modules\Loans\Tests;

use App\Models\Item;
use App\Models\Location;
use App\Models\ReservedNumber;
use App\Models\User;
use App\Support\Demo\DemoGenerator;
use App\Support\Demo\TestSheet;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Modules\Events\Models\Event;
use Modules\Events\Models\Shift;
use Modules\Events\Models\ShiftPlan;
use Modules\Loans\Actions\IssueLoan;
use Modules\Loans\Actions\StowItem;
use Modules\Loans\Enums\LoanKind;
use Modules\Loans\Enums\LoanStatus;
use Modules\Loans\Models\Contact;
use Modules\Loans\Models\Loan;
use Modules\Loans\Models\LoanBoxCheck;
use Modules\Loans\Models\LoanExtensionRequest;
use Modules\Loans\Models\LoanItem;
use Modules\Loans\Models\LoanMessage;
use Modules\Loans\Models\LoanNotification;
use Modules\Loans\Support\Availability;
use Modules\Loans\Support\LoanAwayItems;

/**
 * Demo data of the loan module and the full test sheet (documentation/DEMO.md).
 */
class DemoTest extends LoansTestCase
{
    /**
     * One generator run (several seconds) for every check of the module: loans, test sheet and borrower pages.
     */
    public function test_the_generator_creates_every_case_the_sheet_and_the_borrower_pages_without_sending(): void
    {
        Notification::fake();
        app(DemoGenerator::class)->run();

        $this->assertSame(79, Contact::count());
        $this->assertTrue(Loan::whereNotNull('archived_at')->exists(), 'archiviert');
        $this->assertTrue(Loan::whereNull('responsible_contact_id')->whereNotNull('responsible_name')->exists(), 'Kontakt gelöscht');
        $this->assertSame(12, Event::count());
        // shift plans of the event module (same run, it takes seconds)
        $this->assertSame(4, ShiftPlan::count());
        // the signup of the future event: link open, helpers in every state
        $signup = ShiftPlan::where('link_enabled', true)->sole();
        $this->assertSame(18, $signup->helpers()->count());
        $this->assertTrue($signup->helpers()->whereNotNull('preferences_saved_at')->exists(), 'fertig');
        $this->assertTrue($signup->helpers()->whereNotNull('availability_saved_at')->whereNull('preferences_saved_at')->exists(), 'nur Zeiten');
        $this->assertTrue($signup->helpers()->whereNull('availability_saved_at')->exists(), 'nur Name');
        $this->assertTrue($signup->helpers()->whereNotNull('added_by')->whereNull('email')->exists(), 'nachgetragen');
        // drawn, not published: open places remain to fill by hand
        $this->assertNotNull($signup->assigned_at);
        $this->assertNull($signup->published_at);
        $this->assertGreaterThan(0, $signup->assignments()->count());
        $this->assertTrue(Shift::where('is_floater', true)->exists(), 'Springer');
        $this->assertTrue(Shift::where('optional_capacity', '>', 0)->exists(), 'Verstärkung');
        $this->assertTrue(Shift::where('name', 'Grill')->whereRaw('(ends_minute - starts_minute) % 30 != 0')->exists(), 'endet mitten im Raster');
        // the public page (module "catalog", after the loans) adds drafts from accepted requests
        $this->assertSame(120, Loan::whereNotIn('id', DB::table('catalog_requests')->whereNotNull('loan_id')->select('loan_id'))->count());
        foreach (LoanStatus::cases() as $status) {
            $this->assertTrue(Loan::where('status', $status)->exists(), "Status {$status->value} fehlt.");
        }
        $this->assertGreaterThan(1, Loan::overdue()->count());
        $this->assertGreaterThan(1, Loan::where('kind', LoanKind::Internal)->where('status', LoanStatus::Issued)->count());
        $this->assertGreaterThan(1, LoanBoxCheck::count());
        $this->assertGreaterThan(1, StowItem::pending()->count());
        $this->assertTrue(LoanItem::stillMissing()->exists(), 'vermisst');
        $this->assertTrue(LoanAwayItems::bulkRows(LoanAwayItems::issuedRows())->exists(), 'Mengenartikel teils ausgegeben');
        $this->assertTrue(Contact::whereNull('phone')->exists());
        $this->assertTrue(Contact::whereNull('council_id')->exists() && Contact::whereNotNull('council_id')->exists());
        $this->assertTrue(Loan::where('status', LoanStatus::ClosedWithDefects)->whereNotNull('defects_closed_at')->exists());
        $this->assertTrue(Loan::where('status', LoanStatus::Issued)->whereNotNull('returned_at')->exists() || Loan::where('status', LoanStatus::Issued)->whereHas('loanItems', fn ($query) => $query->whereNotNull('returned_at'))->exists(), 'partial return');

        // a partial issue with a rest that may still leave, and a defect noted at the issue
        $this->assertTrue(Loan::where('status', LoanStatus::Issued)->whereHas('positions', fn ($query) => $query->whereNull('issued_at'))->exists(), 'Teilausgabe');
        $this->assertTrue(LoanItem::whereNotNull('issue_state')->whereNotNull('issued_at')->exists(), 'Mangel bei der Ausgabe');

        // a confirmed loan that was not picked up, and an overdue loan whose rest missed its time
        $this->assertTrue(Loan::notPickedUp()->exists(), 'nicht abgeholt');
        $this->assertTrue(Loan::where('status', LoanStatus::Issued)->get()->contains(fn (Loan $loan) => IssueLoan::restExpired($loan)), 'Rest nicht abgeholt');

        // a draft that collides with a confirmed loan
        $collides = Loan::where('status', LoanStatus::Draft)->get()->contains(fn (Loan $loan) => app(Availability::class)->problems($loan) !== []);
        $this->assertTrue($collides);

        // the full test sheet: 24 codes that exist in the data
        $labels = app(Settings::class)->get('demo.labels');

        $this->assertCount(TestSheet::LABELS, $labels, 'Auf dem Blatt: '.implode(', ', array_column($labels, 'purpose')));
        $codes = array_column($labels, 'code');
        $twice = array_keys(array_filter(array_count_values($codes), fn (int $count) => $count > 1));
        $this->assertCount(TestSheet::LABELS, array_unique($codes), 'Doppelt: '.implode(', ', array_map(
            fn (string $code) => $code.' ('.implode(' / ', array_column(array_filter($labels, fn (array $label) => $label['code'] === $code), 'purpose')).')', $twice)));
        foreach ($labels as $label) {
            if ($label['purpose'] === 'Unbekannte Nummer') {
                continue;
            }
            // the borrower page of a loan: its link opens the page
            if (isset($label['url'])) {
                $this->get($label['url'])->assertOk();

                continue;
            }
            $known = Item::where('number', $label['code'])->exists() || Location::where('full_code', $label['code'])->exists() || ReservedNumber::where('number', $label['code'])->exists();
            $this->assertTrue($known, "{$label['code']} ({$label['purpose']}) gibt es nicht.");
        }

        $this->assertStringStartsWith('%PDF', app(TestSheet::class)->pdf());

        // the borrower pages are filled, nothing was sent
        Notification::assertNothingSent();
        $this->assertGreaterThanOrEqual(3, Loan::has('messages')->count());
        $this->assertSame(1, LoanMessage::where('sender', 'contact')->whereNull('read_by_staff_at')->distinct()->count('loan_id'));
        $this->assertSame(1, LoanExtensionRequest::where('status', 'open')->count());
        $this->assertSame(1, LoanExtensionRequest::where('status', 'accepted')->count());
        $this->assertTrue(LoanNotification::where('channel', 'push')->exists() && LoanNotification::where('channel', 'mail')->exists());
        $this->assertSame(1, Loan::whereNotNull('access_blocked_at')->count());
        $this->assertTrue(LoanItem::whereNotNull('borrower_checked_at')->exists());
        $this->assertNotNull(User::where('email', 'demo2@example.com')->value('notification_preferences'));

        // what would be due right after seeding is marked, the scheduler sends nothing
        $this->assertTrue(LoanNotification::where('recipient', 'Demo, nicht verschickt')->exists());
        $this->artisan('loans:remind')->expectsOutput('0 Erinnerung(en) ausgelöst.');
        Notification::assertNothingSent();
    }
}
