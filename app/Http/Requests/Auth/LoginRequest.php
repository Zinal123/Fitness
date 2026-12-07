<?php

namespace App\Http\Requests\Auth;

use App\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\Rule|array|string>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ];
    }

    /**
     * Attempt to authenticate the request's credentials.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function authenticate(): ?User
    {
        $this->ensureIsNotRateLimited();

        $credentials = $this->only('email', 'password');
        $guard = Auth::guard('web');

        // Check the password without signing anyone in yet.
        if (! $guard->validate($credentials)) {
            RateLimiter::hit($this->throttleKey());
            event(new Failed('web', $guard->getLastAttempted(), $credentials));

            throw ValidationException::withMessages([
                'email' => trans('auth.failed'),
            ]);
        }

        /** @var User $user */
        $user = $guard->getLastAttempted();

        if (! $user->is_active) {
            throw ValidationException::withMessages([
                'email' => 'Your account is inactive. Please contact the gym.',
            ]);
        }

        RateLimiter::clear($this->throttleKey());

        // Two-step login: the password was right, but the person must still enter a code. Park them in the session.
        if ($user->hasTwoFactorEnabled()) {
            $this->session()->put('two_factor', [
                'id' => $user->getKey(),
                'remember' => $this->boolean('remember'),
                'expires' => now()->addMinutes(config('gym.two_factor.challenge_minutes'))->timestamp,
            ]);

            return $user;
        }

        $guard->login($user, $this->boolean('remember'));

        return null;
    }

    /**
     * Ensure the login request is not rate limited.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), 5)) {
            return;
        }

        event(new Lockout($this));

        $seconds = RateLimiter::availableIn($this->throttleKey());

        throw ValidationException::withMessages([
            'email' => trans('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ]),
        ]);
    }

    /**
     * Get the rate limiting throttle key for the request.
     */
    public function throttleKey(): string
    {
        return Str::transliterate(Str::lower($this->string('email')).'|'.$this->ip());
    }
}
