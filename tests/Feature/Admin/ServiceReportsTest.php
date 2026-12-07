<?php

namespace Tests\Feature\Admin;

use App\Enums\RoleName;
use App\Models\AuditLog;
use App\Models\Broadcast;
use App\Models\ClientMessage;
use App\Models\FeedbackReply;
use App\Models\FeedbackTicket;
use App\Models\Payment;
use App\Models\Penalty;
use App\Models\PromoCode;
use App\Models\PromoRedemption;
use App\Models\User;
use App\Notifications\WeeklyReportNotification;
use App\Services\GymSettings;
use App\Services\ServiceReports;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;

/** The reports for promo codes, sign-up approvals, penalties, feedback and announcements, and the weekly email (A19). */
class ServiceReportsTest extends RbacTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-11-20 10:00', config('app.timezone')));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function at(string $when): Carbon
    {
        return Carbon::parse($when, config('app.timezone'));
    }

    private function csv(string $section, array $query = [])
    {
        return $this->actingAs($this->admin())->get(route("admin.reports.{$section}-csv", $query));
    }

    private function csvText($response): string
    {
        return $response->streamedContent();
    }

    // ---- who may open them -------------------------------------------------------------------------------------

    public function test_an_admin_opens_every_report_and_its_csv(): void
    {
        $admin = $this->admin();

        foreach (array_keys(ServiceReports::SECTIONS) as $section) {
            $this->actingAs($admin)->get(route("admin.reports.{$section}"))->assertOk()->assertSee('Reports: '.ServiceReports::SECTIONS[$section]);
            $this->actingAs($admin)->get(route("admin.reports.{$section}-csv"))->assertOk();
        }

        $this->actingAs($admin)->get(route('admin.reports.index'))->assertOk()->assertSee('Promo codes')->assertSee('Sign-up approvals');
    }

    public function test_only_people_who_may_see_reports_open_them(): void
    {
        $viewer = $this->userWithRole(RoleName::Trainer);

        foreach ([$this->customer(), $viewer] as $user) {
            foreach (array_keys(ServiceReports::SECTIONS) as $section) {
                $this->actingAs($user)->get(route("admin.reports.{$section}"))->assertForbidden();
                $this->actingAs($user)->get(route("admin.reports.{$section}-csv"))->assertForbidden();
            }

            $this->actingAs($user)->post(route('admin.reports.weekly-email'), ['enabled' => 1])->assertForbidden();
        }

        // seeing is not the same as switching the email on
        $viewer->givePermissionTo('reports.view');
        $this->actingAs($viewer)->get(route('admin.reports.promo'))->assertOk()->assertDontSee('Weekly email');
        $this->actingAs($viewer)->post(route('admin.reports.weekly-email'), ['enabled' => 1])->assertForbidden();
        $this->assertFalse(app(GymSettings::class)->get('reports.weekly_email'));

        auth()->logout();
        $this->get(route('admin.reports.promo'))->assertRedirect(route('login'));
    }

    // ---- promo codes -------------------------------------------------------------------------------------------

    public function test_the_promo_report_counts_uses_discounts_and_money_received(): void
    {
        $save = PromoCode::create(['code' => 'SAVE10', 'type' => 'percent', 'value' => 10, 'max_uses_per_customer' => 5, 'is_active' => true]);
        $flat = PromoCode::create(['code' => 'FLAT200', 'type' => 'fixed', 'value' => 200, 'max_uses_per_customer' => 5, 'is_active' => true]);
        $a = $this->customer();
        $b = $this->customer();

        $pay = fn (User $u, float $amount) => Payment::create(['customer_id' => $u->id, 'amount' => $amount, 'method' => 'cash', 'status' => Payment::STATUS_PAID, 'description' => 'x', 'paid_at' => $this->at('2026-11-10 10:00')]);
        $use = fn (PromoCode $c, User $u, float $discount, ?Payment $p, string $when) => PromoRedemption::unguarded(fn () => PromoRedemption::create([
            'promo_code_id' => $c->id, 'customer_id' => $u->id, 'payment_id' => $p?->id, 'discount_amount' => $discount, 'created_at' => $this->at($when), 'updated_at' => $this->at($when),
        ]));

        $use($save, $a, 100, $pay($a, 900), '2026-11-10 10:00');
        $use($save, $b, 100, $pay($b, 900), '2026-11-11 10:00');
        $use($flat, $a, 200, $pay($a, 1800), '2026-11-12 10:00');
        $use($save, $a, 999, null, '2026-09-01 10:00'); // outside the range

        $page = $this->actingAs($this->admin())->get(route('admin.reports.promo', ['from' => '2026-11-01', 'to' => '2026-11-20']));

        $page->assertOk()->assertSeeInOrder(['SAVE10', '2', '2', '200'])->assertSee('FLAT200');
        $data = app(ServiceReports::class)->build('promo', $this->at('2026-11-01'), $this->at('2026-11-20'));

        $this->assertSame('3', $data['cards'][0][1]);
        $this->assertStringContainsString('400', $data['cards'][1][1]);
        $this->assertStringContainsString('3,600', $data['cards'][2][1]);
        $this->assertSame('2', $data['cards'][3][1]);
        $this->assertSame('SAVE10', $data['rows'][0][0]);
    }

    public function test_the_promo_report_is_empty_when_nothing_was_used(): void
    {
        $this->actingAs($this->admin())->get(route('admin.reports.promo'))->assertOk()->assertSee('Nothing in this period.');
    }

    // ---- sign-up approvals -------------------------------------------------------------------------------------

    private function decided(string $status, string $submitted, string $decided, ?User $by = null, string $name = 'Member'): User
    {
        return $this->customer([
            'name' => $name, 'kyc_status' => $status, 'kyc_submitted_at' => $this->at($submitted), 'kyc_reviewed_at' => $this->at($decided), 'kyc_reviewed_by' => ($by ?? $this->admin())->id,
        ]);
    }

    public function test_the_approvals_report_measures_how_long_members_waited(): void
    {
        $this->decided('approved', '2026-11-10 09:00', '2026-11-10 11:00', null, 'Quick Quinn');      // 2 h
        $this->decided('approved', '2026-11-11 09:00', '2026-11-11 15:00', null, 'Slow Sam');         // 6 h
        $this->decided('rejected', '2026-11-12 09:00', '2026-11-14 09:00', null, 'Rejected Rita');    // 2 d
        $this->decided('approved', '2026-09-01 09:00', '2026-09-02 09:00', null, 'Old Olga');         // outside
        $this->customer(['kyc_status' => 'pending', 'kyc_submitted_at' => $this->at('2026-11-18 10:00')]);
        $this->customer(['kyc_status' => 'pending', 'kyc_submitted_at' => $this->at('2026-11-19 10:00')]);

        $data = app(ServiceReports::class)->build('approvals', $this->at('2026-11-01'), $this->at('2026-11-20'));

        $this->assertSame('3', $data['cards'][0][1]);
        $this->assertSame('2 approved, 1 rejected', $data['cards'][0][2]);
        $this->assertSame('18 h 40 min', $data['cards'][1][1]);       // (120 + 360 + 2880) / 3 = 1120 min
        $this->assertSame('2 d', $data['cards'][2][1]);
        $this->assertSame('2', $data['cards'][3][1]);
        $this->assertSame('oldest for 2 d', $data['cards'][3][2]);
        $this->assertCount(3, $data['rows']);

        $this->actingAs($this->admin())->get(route('admin.reports.approvals', ['from' => '2026-11-01', 'to' => '2026-11-20']))
            ->assertOk()->assertSee('Quick Quinn')->assertSee('Rejected Rita')->assertDontSee('Old Olga');
    }

    public function test_an_old_approved_member_with_no_dates_is_not_counted(): void
    {
        $this->customer(['kyc_status' => 'approved']);

        $data = app(ServiceReports::class)->build('approvals', $this->at('2026-11-01'), $this->at('2026-11-20'));

        $this->assertSame('0', $data['cards'][0][1]);
        $this->assertSame('-', $data['cards'][1][1]);
        $this->assertSame([], $data['rows']);
    }

    // ---- penalties ---------------------------------------------------------------------------------------------

    private function penalty(array $o = []): Penalty
    {
        return Penalty::unguarded(fn () => Penalty::create($o + [
            'customer_id' => $this->customer()->id, 'issued_by' => $this->admin()->id, 'reason' => 'Very private reason text', 'status' => 'issued',
            'created_at' => $this->at('2026-11-10 10:00'), 'updated_at' => $this->at('2026-11-10 10:00'),
        ]));
    }

    public function test_the_penalty_report_counts_by_rule_and_leaves_waived_fines_out(): void
    {
        $this->penalty(['rule_title' => 'Re-rack weights', 'amount' => 100]);
        $this->penalty(['rule_title' => 'Re-rack weights', 'amount' => 50, 'status' => 'acknowledged', 'acknowledged_at' => $this->at('2026-11-10 12:00')]);
        $this->penalty(['rule_title' => 'Re-rack weights', 'amount' => 500, 'status' => 'waived']);
        $this->penalty(['rule_title' => null, 'amount' => null]);
        $this->penalty(['rule_title' => 'Old', 'created_at' => $this->at('2026-09-01 10:00')]);   // outside

        $data = app(ServiceReports::class)->build('penalties', $this->at('2026-11-01'), $this->at('2026-11-20'));

        $this->assertSame('4', $data['cards'][0][1]);
        $this->assertSame('1 waived', $data['cards'][0][2]);
        $this->assertStringContainsString('150', $data['cards'][1][1]);
        $this->assertSame('2 h', $data['cards'][2][1]);
        $this->assertSame('3', $data['cards'][3][1]);   // 2 issued in range + the old one, all still waiting
        $this->assertSame(['Re-rack weights', '3', '1', '1'], array_slice($data['rows'][0], 0, 4));
        $this->assertSame('No rule chosen', $data['rows'][1][0]);
    }

    public function test_penalty_reasons_never_reach_the_page_or_the_csv(): void
    {
        $this->penalty(['rule_title' => 'Re-rack weights', 'amount' => 100]);

        $this->actingAs($this->admin())->get(route('admin.reports.penalties', ['from' => '2026-11-01', 'to' => '2026-11-20']))->assertOk()->assertDontSee('Very private reason');
        $this->assertStringNotContainsString('Very private reason', $this->csvText($this->csv('penalties', ['from' => '2026-11-01', 'to' => '2026-11-20'])));
    }

    // ---- feedback ----------------------------------------------------------------------------------------------

    private function ticket(string $kind, string $sent, array $o = []): FeedbackTicket
    {
        return FeedbackTicket::unguarded(fn () => FeedbackTicket::create($o + [
            'customer_id' => $this->customer()->id, 'kind' => $kind, 'subject' => 'Secret subject line', 'body' => 'Secret body words',
            'status' => 'open', 'last_reply_from' => 'member', 'last_reply_at' => $this->at($sent), 'created_at' => $this->at($sent), 'updated_at' => $this->at($sent),
        ]));
    }

    private function staffReplied(FeedbackTicket $t, string $when): void
    {
        FeedbackReply::unguarded(fn () => FeedbackReply::create(['ticket_id' => $t->id, 'user_id' => $this->admin()->id, 'from_staff' => true, 'body' => 'Secret answer', 'created_at' => $this->at($when), 'updated_at' => $this->at($when)]));
    }

    public function test_the_feedback_report_measures_reply_and_resolution_times(): void
    {
        $one = $this->ticket('complaint', '2026-11-10 09:00', ['status' => 'resolved', 'resolved_at' => $this->at('2026-11-10 21:00')]);   // reply after 1 h, solved after 12 h
        $this->staffReplied($one, '2026-11-10 10:00');
        $two = $this->ticket('complaint', '2026-11-11 09:00', ['status' => 'in_progress', 'last_reply_from' => 'staff']);                // reply after 3 h
        $this->staffReplied($two, '2026-11-11 12:00');
        $this->ticket('feedback', '2026-11-18 09:00');                                                                                   // no reply, waiting
        $this->ticket('feedback', '2026-09-01 09:00');                                                                                   // outside

        $data = app(ServiceReports::class)->build('feedback', $this->at('2026-11-01'), $this->at('2026-11-20'));

        $this->assertSame('3', $data['cards'][0][1]);
        $this->assertSame('2 complaints', $data['cards'][0][2]);
        $this->assertSame('2 h', $data['cards'][1][1]);        // (60 + 180) / 2
        $this->assertSame('12 h', $data['cards'][2][1]);
        $this->assertSame('2', $data['cards'][3][1]);          // the new feedback and the old one still wait
        $this->assertSame(['Feedback', '1', '0', '0', '-', '-'], $data['rows'][0]);
        $this->assertSame(['Complaint', '2', '2', '1', '2 h', '12 h'], $data['rows'][1]);
    }

    public function test_what_members_and_staff_wrote_never_reaches_the_feedback_report(): void
    {
        $t = $this->ticket('complaint', '2026-11-10 09:00');
        $this->staffReplied($t, '2026-11-10 10:00');

        $page = $this->actingAs($this->admin())->get(route('admin.reports.feedback', ['from' => '2026-11-01', 'to' => '2026-11-20']));

        $page->assertOk()->assertDontSee('Secret subject')->assertDontSee('Secret body')->assertDontSee('Secret answer');
        $this->assertStringNotContainsString('Secret', $this->csvText($this->csv('feedback', ['from' => '2026-11-01', 'to' => '2026-11-20'])));
    }

    // ---- announcements -----------------------------------------------------------------------------------------

    public function test_the_announcement_report_counts_delivery_and_reading(): void
    {
        $admin = $this->admin();
        $broadcast = Broadcast::create(['created_by' => $admin->id, 'title' => 'Diwali hours', 'body' => 'We close at 6.', 'audience' => 'all', 'send_email' => true, 'status' => 'sent', 'scheduled_at' => $this->at('2026-11-10 09:00'), 'sent_at' => $this->at('2026-11-10 09:00'), 'recipients_count' => 4]);

        foreach ([['emailed' => true, 'read' => true], ['emailed' => true, 'read' => false], ['emailed' => false, 'read' => true], ['emailed' => true, 'read' => false]] as $row) {
            ClientMessage::create([
                'customer_id' => $this->customer()->id, 'sender_id' => $admin->id, 'broadcast_id' => $broadcast->id, 'title' => 'Diwali hours', 'body' => 'We close at 6.',
                'emailed_at' => $row['emailed'] ? $this->at('2026-11-10 09:01') : null, 'read_at' => $row['read'] ? $this->at('2026-11-10 12:00') : null,
            ]);
        }
        ClientMessage::create(['customer_id' => $this->customer()->id, 'sender_id' => $admin->id, 'body' => 'Great work']);   // a trainer's own message, today
        Broadcast::create(['created_by' => $admin->id, 'title' => 'Not sent', 'body' => 'x', 'audience' => 'all', 'status' => 'cancelled', 'scheduled_at' => $this->at('2026-11-10 09:00')]);

        $data = app(ServiceReports::class)->build('announcements', $this->at('2026-11-01'), $this->at('2026-11-20'));

        $this->assertSame('1', $data['cards'][0][1]);
        $this->assertSame('4', $data['cards'][1][1]);
        $this->assertSame('3', $data['cards'][2][1]);
        $this->assertSame('50%', $data['cards'][3][1]);
        $this->assertSame('1', $data['cards'][4][1]);
        $this->assertSame(['10 Nov 2026 09:00', 'Diwali hours', 'Every member', '4', '3', '50%'], $data['rows'][0]);
        $this->assertCount(1, $data['rows']);
    }

    // ---- ranges and downloads ----------------------------------------------------------------------------------

    public function test_the_date_range_is_validated_and_defaults_to_thirty_days(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('admin.reports.promo', ['from' => '2026-11-10', 'to' => '2026-11-01']))->assertSessionHasErrors('to');
        $this->actingAs($admin)->get(route('admin.reports.promo', ['from' => '2026-11-10']))->assertSessionHasErrors('to');
        $this->actingAs($admin)->get(route('admin.reports.promo', ['preset' => 'forever']))->assertSessionHasErrors('preset');
        $this->actingAs($admin)->get(route('admin.reports.promo'))->assertOk()->assertSee('22 Oct 2026 to 20 Nov 2026');
    }

    public function test_a_csv_has_a_header_all_the_rows_and_is_logged(): void
    {
        foreach (range(1, 60) as $i) {
            $this->decided('approved', '2026-11-10 09:00', '2026-11-10 10:00', null, "Member {$i}");
        }

        $text = $this->csvText($this->csv('approvals', ['from' => '2026-11-01', 'to' => '2026-11-20']));
        $lines = array_values(array_filter(explode("\n", trim($text))));

        $this->assertCount(61, $lines);
        $this->assertStringContainsString('Member,"Signed up (or sent again)",Decided,Waited,Decision,"Decided by"', $lines[0]);
        $this->assertNotNull(AuditLog::where('action', 'report.export')->latest('id')->first());

        $page = $this->actingAs($this->admin())->get(route('admin.reports.approvals', ['from' => '2026-11-01', 'to' => '2026-11-20']));
        $page->assertSee('Showing the first 50 of 60');
    }

    public function test_a_csv_cell_that_looks_like_a_formula_is_defused(): void
    {
        $admin = $this->admin();
        Broadcast::create(['created_by' => $admin->id, 'title' => '=HYPERLINK("http://evil")', 'body' => 'x', 'audience' => 'all', 'status' => 'sent', 'scheduled_at' => $this->at('2026-11-10 09:00'), 'sent_at' => $this->at('2026-11-10 09:00'), 'recipients_count' => 0]);

        $text = $this->csvText($this->csv('announcements', ['from' => '2026-11-01', 'to' => '2026-11-20']));

        $this->assertStringContainsString("'=HYPERLINK", $text);
        $this->assertStringNotContainsString(',=HYPERLINK', $text);
    }

    public function test_the_duration_wording(): void
    {
        $s = app(ServiceReports::class);

        $this->assertSame('0 min', $s->duration(0));
        $this->assertSame('45 min', $s->duration(45));
        $this->assertSame('1 h', $s->duration(60));
        $this->assertSame('5 h 20 min', $s->duration(320));
        $this->assertSame('47 h 59 min', $s->duration(2879));
        $this->assertSame('2 d', $s->duration(2880));
        $this->assertSame('3 d 4 h', $s->duration(3 * 1440 + 4 * 60 + 30));
    }

    // ---- the weekly email --------------------------------------------------------------------------------------

    public function test_an_admin_switches_the_weekly_email_on_and_off(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('admin.reports.index'))->assertSee('Weekly email')->assertSee('off');
        $this->actingAs($admin)->post(route('admin.reports.weekly-email'), ['enabled' => 1])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertTrue(app(GymSettings::class)->get('reports.weekly_email'));
        $this->actingAs($admin)->post(route('admin.reports.weekly-email'), ['enabled' => 0]);
        $this->assertFalse(app(GymSettings::class)->get('reports.weekly_email'));
        $this->actingAs($admin)->post(route('admin.reports.weekly-email'), [])->assertSessionHasErrors('enabled');
        $this->assertSame(2, AuditLog::where('action', 'report.weekly_email')->count());
    }

    public function test_the_weekly_email_goes_only_to_people_who_may_see_reports(): void
    {
        Notification::fake();
        app(GymSettings::class)->setMany(['reports.weekly_email' => true]);
        $admin = $this->admin();
        $owner = $this->superAdmin();
        $trainer = $this->userWithRole(RoleName::Trainer);
        $customer = $this->customer();
        $blocked = $this->admin();
        $blocked->update(['is_active' => false]);
        $unverified = $this->admin();
        $unverified->forceFill(['email_verified_at' => null])->save();

        $this->artisan('gym:send-weekly-report')->expectsOutputToContain('Sent: 2')->assertSuccessful();

        Notification::assertSentTo([$admin, $owner], WeeklyReportNotification::class);
        Notification::assertNotSentTo([$trainer, $customer, $blocked, $unverified], WeeklyReportNotification::class);
    }

    public function test_the_weekly_email_says_how_the_week_went(): void
    {
        $member = $this->customer();
        Payment::create(['customer_id' => $member->id, 'amount' => 1500, 'method' => 'cash', 'status' => Payment::STATUS_PAID, 'description' => 'x', 'paid_at' => $this->at('2026-11-18 10:00')]);
        $this->customer(['kyc_status' => 'pending', 'kyc_submitted_at' => $this->at('2026-11-19 10:00')]);
        $admin = $this->admin();
        app(GymSettings::class)->setMany(['reports.weekly_email' => true]);
        Notification::fake();

        $this->artisan('gym:send-weekly-report')->assertSuccessful();

        Notification::assertSentTo($admin, WeeklyReportNotification::class, function (WeeklyReportNotification $n) use ($admin) {
            $mail = $n->toMail($admin);
            $text = implode(' ', array_merge($mail->introLines, $mail->outroLines));

            return $n->period === '13 Nov to 19 Nov 2026'
                && str_contains($text, 'Money received: ') && str_contains($text, '1,500')
                && str_contains($text, 'Sign-ups waiting for approval: 1')
                && $mail->actionUrl === route('admin.reports.index');
        });
    }

    public function test_nothing_is_sent_while_the_weekly_email_is_off_unless_forced(): void
    {
        Notification::fake();
        $this->admin();

        $this->artisan('gym:send-weekly-report')->expectsOutputToContain('switched off')->assertSuccessful();
        Notification::assertNothingSent();

        $this->artisan('gym:send-weekly-report --force')->assertSuccessful();
        Notification::assertSentToTimes(User::role('admin')->first(), WeeklyReportNotification::class, 1);
    }

    public function test_a_dry_run_sends_nothing_and_a_mail_problem_does_not_stop_the_others(): void
    {
        app(GymSettings::class)->setMany(['reports.weekly_email' => true]);
        $this->admin();
        $this->admin();

        Notification::fake();
        $this->artisan('gym:send-weekly-report --dry-run')->expectsOutputToContain('Would send: 2')->assertSuccessful();
        Notification::assertNothingSent();

        $this->mock(\Illuminate\Contracts\Notifications\Dispatcher::class)->shouldReceive('send')->andThrow(new \RuntimeException('mail down'));
        $this->artisan('gym:send-weekly-report')->assertSuccessful();
    }

    public function test_the_weekly_report_is_scheduled_for_monday_morning(): void
    {
        $this->artisan('schedule:list')->expectsOutputToContain('gym:send-weekly-report')->assertSuccessful();
        $this->assertTrue($this->admin()->can('reports.schedule'));
    }
}
