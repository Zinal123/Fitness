<?php

namespace Tests\Unit;

use App\Enums\CyclePhase;
use PHPUnit\Framework\TestCase;

class CyclePhaseTest extends TestCase
{
    public function test_every_phase_has_text_and_colours(): void
    {
        foreach (CyclePhase::cases() as $phase) {
            $this->assertNotSame('', $phase->label());
            $this->assertNotSame('', $phase->tip());
            $this->assertNotSame('', $phase->focus());
            $this->assertStringContainsString('bg-', $phase->color());
            $this->assertStringContainsString('bg-', $phase->dot());
        }
    }

    public function test_fit_scores_are_between_zero_and_three_for_every_intensity(): void
    {
        foreach (CyclePhase::cases() as $phase) {
            foreach (['low', 'moderate', 'high'] as $intensity) {
                $this->assertGreaterThanOrEqual(0, $phase->fit($intensity));
                $this->assertLessThanOrEqual(3, $phase->fit($intensity));
            }
        }

        $this->assertSame(1, CyclePhase::Menstrual->fit('unknown'), 'unknown intensity falls back to neutral');
    }

    public function test_light_work_suits_the_menstrual_phase_and_hard_work_suits_ovulation(): void
    {
        $this->assertGreaterThan(CyclePhase::Menstrual->fit('high'), CyclePhase::Menstrual->fit('low'));
        $this->assertGreaterThan(CyclePhase::Ovulatory->fit('low'), CyclePhase::Ovulatory->fit('high'));
        $this->assertGreaterThan(CyclePhase::Luteal->fit('high'), CyclePhase::Luteal->fit('moderate'));
    }

    public function test_only_low_energy_phases_soften_hard_work(): void
    {
        $this->assertTrue(CyclePhase::Menstrual->softensHardWork());
        $this->assertTrue(CyclePhase::Luteal->softensHardWork());
        $this->assertFalse(CyclePhase::Follicular->softensHardWork());
        $this->assertFalse(CyclePhase::Ovulatory->softensHardWork());
    }

    public function test_tips_are_hedged_not_medical_claims(): void
    {
        foreach (CyclePhase::cases() as $phase) {
            $this->assertMatchesRegularExpression('/\b(may|some people|many people|often|can)\b/i', $phase->tip(), $phase->value);
        }
    }

    public function test_phases_round_trip_from_strings(): void
    {
        $this->assertSame(CyclePhase::Luteal, CyclePhase::from('luteal'));
        $this->assertNull(CyclePhase::tryFrom('nonsense'));
        $this->assertCount(4, CyclePhase::cases());
    }
}
