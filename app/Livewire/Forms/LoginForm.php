<?php

namespace App\Livewire\Forms;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Validate;
use Livewire\Form;

class LoginForm extends Form
{
    #[Validate('required|string|email')]
    public string $email = '';

    #[Validate('required|string')]
    public string $password = '';

    #[Validate('boolean')]
    public bool $remember = false;

    /**
     * @throws ValidationException
     */
    public function authenticate(): void
    {
        $this->ensureIsNotRateLimited();

        $existing = User::query()
            ->withoutGlobalScope('clinic')
            ->where('email', $this->email)
            ->first();

        if ($existing instanceof User && ! $existing->is_active) {
            $this->registerFailedAttempt();

            throw ValidationException::withMessages([
                'form.email' => trans('auth.failed'),
            ]);
        }

        if (! Auth::attempt($this->only(['email', 'password']), $this->remember)) {
            $this->registerFailedAttempt();

            throw ValidationException::withMessages([
                'form.email' => trans('auth.failed'),
            ]);
        }

        RateLimiter::clear($this->throttleKey());
        RateLimiter::clear($this->accountThrottleKey());
    }

    protected function ensureIsNotRateLimited(): void
    {
        if (RateLimiter::tooManyAttempts($this->throttleKey(), 5)
            || RateLimiter::tooManyAttempts($this->accountThrottleKey(), 5)) {
            throw ValidationException::withMessages([
                'form.email' => 'Demasiados intentos. Vuelve a intentarlo en 10 minutos.',
            ]);
        }
    }

    protected function registerFailedAttempt(): void
    {
        RateLimiter::hit($this->throttleKey(), 600);
        RateLimiter::hit($this->accountThrottleKey(), 600);
    }

    protected function throttleKey(): string
    {
        return Str::transliterate(Str::lower($this->email).'|'.request()->ip());
    }

    protected function accountThrottleKey(): string
    {
        return 'login|account|'.Str::transliterate(Str::lower($this->email));
    }
}
