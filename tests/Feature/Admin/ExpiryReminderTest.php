<?php

namespace Tests\Feature\Admin;

use App\Models\Membership;
use App\Models\MembershipPlan;
use App\Models\MembershipReminder;
use App\Models\User;
use App\Notifications\MembershipExpiringNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;

/**
 * The daily "your membership ends soon" email.
 */
class ExpiryReminderTest extends RbacTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Wednesday 7 Oct 2026.
        Carbon::setTestNow(Carbon::parse('2026-10-07 09:00', config('app.timezone')));
        config(['gym.reminders.days_before' => [7, 3, 1]]);
        Notification::fake();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /** A membership that ends $daysFromToday days from today, $length days long. */
    private function endingIn(int $daysFromToday, ?User $customer = null, int $length = 30): Membership
    {
        $customer ??= $this->customer();
        $end = Carbon::today()->addDays($daysFromToday);
        $plan = MembershipPlan::factory()->create(['duration_days' => $length]);

        return Membership::create([
            'customer_id' => $customer->id, 'plan_id' => $plan->id,
            'starts_on' => $end->copy()->subDays($length - 1), 'ends_on' => $end,
            'amount_paid' => 1500, 'payment_method' => 'cash',
        ]);
    }

    private function run7(): void
    {
        $this->artisan('gym:send-expiry-reminders')->assertExitCode(0);
    }

    public function test_a_member_is_reminded_a_week_before_the_end(): void
    {
        $membership = $this->endingIn(7);

        $this->run7();

        Notification::assertSentTo($membership->customer, MembershipExpiringNotification::class, fn ($n) => $n->daysLeft === 7);
        $this->assertSame(1, MembershipReminder::count());
    }

    public function test_the_message_says_when_it_ends_and_links_to_the_membership_page(): void
    {
        $membership = $this->endingIn(3);
        $mail = (new MembershipExpiringNotification($membership->load('plan'), 3))->toMail($membership->customer);

        $this->assertStringContainsString('ends in 3 days', $mail->subject);
        $this->assertSame(route('my-membership'), $mail->actionUrl);
        $this->assertStringContainsString('Saturday, 10 Oct 2026', implode(' ', $mail->introLines));
    }

    public function test_the_same_reminder_is_never_sent_twice(): void
    {
        $this->endingIn(7);

        $this->run7();
        $this->run7();

        Notification::assertCount(1);
        $this->assertSame(1, MembershipReminder::count());
    }

    public function test_the_series_continues_as_the_end_gets_closer(): void
    {
        $membership = $this->endingIn(7);

        foreach ([0, 4, 6] as $daysLater) { // 7 days left, 3 left, 1 left
            Carbon::setTestNow(Carbon::parse('2026-10-07 09:00', config('app.timezone'))->addDays($daysLater));
            $this->run7();
        }

        Notification::assertCount(3);
        $this->assertSame([7, 3, 1], MembershipReminder::orderBy('id')->pluck('days_before')->all());
    }

    public function test_days_between_the_reminders_send_nothing(): void
    {
        $this->endingIn(7);
        $this->run7();

        Carbon::setTestNow(Carbon::parse('2026-10-09 09:00', config('app.timezone'))); // 5 days left: 7 already sent, 3 not yet due
        $this->run7();

        Notification::assertCount(1);
    }

    public function test_a_missed_day_is_caught_up_once(): void
    {
        $this->endingIn(5); // first run happens when 5 days are left (scheduler was down)

        $this->run7();
        $this->run7();

        Notification::assertCount(1);
        $this->assertSame(7, MembershipReminder::firstOrFail()->days_before);
    }

    public function test_memberships_ending_later_than_the_longest_reminder_are_left_alone(): void
    {
        $this->endingIn(8);
        $this->endingIn(30);

        $this->run7();

        Notification::assertNothingSent();
    }

    public function test_members_who_already_renewed_are_not_reminded(): void
    {
        $customer = $this->customer();
        $this->endingIn(3, $customer, 30);
        $plan = MembershipPlan::factory()->create(['duration_days' => 30]);
        Membership::create([
            'customer_id' => $customer->id, 'plan_id' => $plan->id, 'starts_on' => Carbon::today()->addDays(4),
            'ends_on' => Carbon::today()->addDays(33), 'amount_paid' => 1500, 'payment_method' => 'cash',
        ]);

        $this->run7();

        Notification::assertNothingSent();
    }

    public function test_cancelled_frozen_deactivated_and_unverified_members_are_skipped(): void
    {
        $this->endingIn(3, $this->customer())->update(['cancelled_at' => now()]);
        $this->endingIn(3, $this->customer(['is_active' => false]));
        $this->endingIn(3, $this->customer(['email_verified_at' => null]));
        $frozen = $this->endingIn(3, $this->customer());
        $frozen->freezes()->create(['starts_on' => Carbon::today(), 'ends_on' => Carbon::today()->addDays(2), 'days' => 3]);

        $this->run7();

        Notification::assertNothingSent();
    }

    public function test_short_passes_are_not_reminded_on_their_first_day(): void
    {
        $this->endingIn(6, null, 7); // a 7-day pass bought today: reminding "7 days before the end" would be silly

        $this->run7();

        Notification::assertNothingSent();
    }

    public function test_extending_the_end_date_allows_a_fresh_reminder(): void
    {
        $membership = $this->endingIn(7);
        $this->run7();

        $membership->update(['ends_on' => $membership->ends_on->copy()->addDays(3)]); // e.g. a freeze: now 10 days left

        Carbon::setTestNow(Carbon::parse('2026-10-10 09:00', config('app.timezone'))); // 7 days left again
        $this->run7();

        Notification::assertCount(2);
    }

    public function test_dry_run_sends_and_records_nothing(): void
    {
        $this->endingIn(7, $this->customer(['email' => 'priya@example.com']));

        $this->artisan('gym:send-expiry-reminders --dry-run')->expectsOutputToContain('priya@example.com')->assertExitCode(0);

        Notification::assertNothingSent();
        $this->assertSame(0, MembershipReminder::count());
    }

    public function test_the_job_is_scheduled_daily(): void
    {
        $events = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())
            ->filter(fn ($e) => str_contains((string) $e->command, 'gym:send-expiry-reminders'));

        $this->assertCount(1, $events);
        $this->assertSame('0 9 * * *', $events->first()->expression);
    }
}
