<?php

namespace Tests\Unit;

use App\Models\Attendance;
use App\Services\AttendanceStats;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AttendanceLogicTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-10-07 10:00', config('app.timezone')));
        config(['gym.attendance.max_visit_hours' => 12]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function visit(string $in, ?string $out = null): Attendance
    {
        return new Attendance(['checked_in_at' => Carbon::parse($in), 'checked_out_at' => $out ? Carbon::parse($out) : null]);
    }

    // ---- inside / forgot to check out ------------------------------------

    public function test_a_recent_open_visit_is_inside(): void
    {
        $v = $this->visit('2026-10-07 09:30');

        $this->assertTrue($v->is_inside);
        $this->assertFalse($v->forgot_checkout);
    }

    public function test_an_old_open_visit_means_they_forgot_to_check_out(): void
    {
        $v = $this->visit('2026-10-06 18:00'); // 16 hours ago

        $this->assertFalse($v->is_inside);
        $this->assertTrue($v->forgot_checkout);
    }

    public function test_the_inside_window_follows_the_configured_hours(): void
    {
        config(['gym.attendance.max_visit_hours' => 3]);

        $this->assertTrue($this->visit('2026-10-07 07:30')->is_inside);   // 2.5h ago
        $this->assertFalse($this->visit('2026-10-07 06:30')->is_inside);  // 3.5h ago
    }

    public function test_a_closed_visit_is_neither_inside_nor_forgotten(): void
    {
        $v = $this->visit('2026-10-06 18:00', '2026-10-06 19:10');

        $this->assertFalse($v->is_inside);
        $this->assertFalse($v->forgot_checkout);
    }

    // ---- duration --------------------------------------------------------

    public function test_duration_labels(): void
    {
        $this->assertSame(45, $this->visit('2026-10-07 07:00', '2026-10-07 07:45')->duration_minutes);
        $this->assertSame('45m', $this->visit('2026-10-07 07:00', '2026-10-07 07:45')->duration_label);
        $this->assertSame('1h 25m', $this->visit('2026-10-07 07:00', '2026-10-07 08:25')->duration_label);
        $this->assertSame('2h 05m', $this->visit('2026-10-07 07:00', '2026-10-07 09:05')->duration_label);
        $this->assertSame('1h 00m', $this->visit('2026-10-07 07:00', '2026-10-07 08:00')->duration_label);
        $this->assertNull($this->visit('2026-10-07 07:00')->duration_label, 'still inside');
    }

    // ---- streak ----------------------------------------------------------

    private function streak(array $dates): int
    {
        return AttendanceStats::streakDays(collect($dates));
    }

    public function test_streak_counts_consecutive_days_ending_today(): void
    {
        $this->assertSame(3, $this->streak(['2026-10-07', '2026-10-06', '2026-10-05']));
        $this->assertSame(1, $this->streak(['2026-10-07']));
    }

    public function test_streak_is_still_alive_if_the_last_visit_was_yesterday(): void
    {
        $this->assertSame(2, $this->streak(['2026-10-06', '2026-10-05']));
    }

    public function test_streak_is_broken_after_a_missed_day(): void
    {
        $this->assertSame(0, $this->streak(['2026-10-05', '2026-10-04']), 'last visit was two days ago');
        $this->assertSame(2, $this->streak(['2026-10-07', '2026-10-06', '2026-10-04']), 'gap on the 5th ends the run');
    }

    public function test_streak_ignores_duplicates_and_order(): void
    {
        $this->assertSame(2, $this->streak(['2026-10-06', '2026-10-07', '2026-10-07', '2026-10-06']));
        $this->assertSame(0, $this->streak([]));
    }

    public function test_streak_crosses_month_boundaries(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-02 08:00', config('app.timezone')));

        $this->assertSame(4, $this->streak(['2026-11-02', '2026-11-01', '2026-10-31', '2026-10-30']));
    }
}
