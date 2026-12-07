<?php

namespace App\Enums;

/**
 * The four broad phases of a menstrual cycle, used only to suggest how hard to train.
 * This is general fitness guidance, not medical advice: people respond very differently.
 */
enum CyclePhase: string
{
    case Menstrual = 'menstrual';
    case Follicular = 'follicular';
    case Ovulatory = 'ovulatory';
    case Luteal = 'luteal';

    public function label(): string
    {
        return match ($this) {
            self::Menstrual => 'Menstrual phase',
            self::Follicular => 'Follicular phase',
            self::Ovulatory => 'Ovulation window',
            self::Luteal => 'Luteal phase',
        };
    }

    /** Plain-language tip. Deliberately hedged ("may", "some people"). */
    public function tip(): string
    {
        return match ($this) {
            self::Menstrual => 'Energy may be lower for some people. Lighter work such as walking, mobility, yoga or easy strength sessions can feel good. If you feel strong, train as normal.',
            self::Follicular => 'Many people feel more energetic as the cycle progresses. A good time to build strength or try harder sessions.',
            self::Ovulatory => 'Energy is often high around now. A good time for harder sessions or heavier lifts. Warm up well.',
            self::Luteal => 'Some people notice lower energy, cramps or mood changes. Steady moderate training, slightly less volume and recovery work often feel best.',
        };
    }

    /** One-line training focus shown next to the phase. */
    public function focus(): string
    {
        return match ($this) {
            self::Menstrual => 'Light to moderate · listen to your body',
            self::Follicular => 'Build up · moderate to hard',
            self::Ovulatory => 'Peak · hard sessions are fine',
            self::Luteal => 'Steady · moderate, with recovery',
        };
    }

    /** How well an exercise intensity ("low" | "moderate" | "high") suits this phase, 0 (less) to 3 (best). */
    public function fit(string $intensity): int
    {
        $fits = match ($this) {
            self::Menstrual => ['low' => 3, 'moderate' => 2, 'high' => 0],
            self::Follicular => ['low' => 1, 'moderate' => 2, 'high' => 3],
            self::Ovulatory => ['low' => 1, 'moderate' => 2, 'high' => 3],
            self::Luteal => ['low' => 2, 'moderate' => 3, 'high' => 1],
        };

        return $fits[$intensity] ?? 1;
    }

    /** Should a hard exercise carry a "go lighter if you need to" hint in this phase? */
    public function softensHardWork(): bool
    {
        return $this->fit('high') <= 1;
    }

    /** Tailwind classes for badges and the outlook strip. */
    public function color(): string
    {
        return match ($this) {
            self::Menstrual => 'bg-rose-100 text-rose-800',
            self::Follicular => 'bg-emerald-100 text-emerald-800',
            self::Ovulatory => 'bg-amber-100 text-amber-800',
            self::Luteal => 'bg-violet-100 text-violet-800',
        };
    }

    public function dot(): string
    {
        return match ($this) {
            self::Menstrual => 'bg-rose-400',
            self::Follicular => 'bg-emerald-400',
            self::Ovulatory => 'bg-amber-400',
            self::Luteal => 'bg-violet-400',
        };
    }
}
