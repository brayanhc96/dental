<?php

use App\Exceptions\DomainRuleException;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;
use Illuminate\Validation\Rule;
use Livewire\Volt\Component;

new class extends Component
{
    public string $name = '';

    public string $email = '';

    public string $phone_e164 = '';

    public string $agenda_color = '';

    /**
     * Mount the component.
     */
    public function mount(): void
    {
        $user = Auth::user();
        $this->name = $user->name;
        $this->email = $user->email;
        $this->phone_e164 = $user->phone_e164 ?? '';
        $this->agenda_color = $user->agenda_color ?? '';
    }

    /**
     * Update the profile information for the currently authenticated user.
     */
    public function updateProfileInformation(): void
    {
        $user = Auth::user();

        $validated = $this->validate([
            'name' => ['required', 'string', 'min:3', 'max:120'],
            'email' => ['required', 'string', 'lowercase', 'email:rfc', 'max:150', Rule::unique(User::class)->ignore($user->id)],
            'phone_e164' => ['nullable', 'string', 'max:20'],
            'agenda_color' => ['nullable', Rule::in(array_merge([''], User::AGENDA_COLORS))],
        ], [
            'name.required' => 'Escribe el nombre completo (mínimo 3 letras).',
            'name.min' => 'Escribe el nombre completo (mínimo 3 letras).',
            'email.unique' => 'Ese correo ya está registrado para otro usuario.',
        ]);

        if ($this->agenda_color !== '') {
            $taken = User::query()
                ->where('agenda_color', $this->agenda_color)
                ->where('is_active', true)
                ->whereKeyNot($user->id)
                ->first();

            if ($taken !== null) {
                throw new DomainRuleException("Ese color ya lo usa {$taken->name}. Elige otro.", 'agenda_color');
            }
        }

        $user->fill([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone_e164' => $this->phone_e164 !== '' ? $this->phone_e164 : null,
            'agenda_color' => $this->agenda_color !== '' ? $this->agenda_color : null,
        ]);

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        $user->save();

        $this->dispatch('profile-updated', name: $user->name);
    }

    /**
     * Send an email verification notification to the current user.
     */
    public function sendVerification(): void
    {
        $user = Auth::user();

        if ($user->hasVerifiedEmail()) {
            $this->redirectIntended(default: route('dashboard', absolute: false));

            return;
        }

        $user->sendEmailVerificationNotification();

        Session::flash('status', 'verification-link-sent');
    }
}; ?>

<section>
    <header>
        <h2 class="text-lg font-medium text-gray-900">
            {{ __('Profile Information') }}
        </h2>

        <p class="mt-1 text-sm text-gray-600">
            {{ __("Update your account's profile information and email address.") }}
        </p>
    </header>

    <form wire:submit="updateProfileInformation" class="mt-6 space-y-6">
        <div>
            <x-input-label for="name" :value="__('Name')" />
            <x-text-input wire:model="name" id="name" name="name" type="text" class="mt-1 block w-full" required autofocus autocomplete="name" />
            <x-input-error class="mt-2" :messages="$errors->get('name')" />
        </div>

        <div>
            <x-input-label for="email" :value="__('Email')" />
            <x-text-input wire:model="email" id="email" name="email" type="email" class="mt-1 block w-full" required autocomplete="username" />
            <x-input-error class="mt-2" :messages="$errors->get('email')" />

            <div class="mt-6">
                <x-input name="phone_e164" label="Celular" wire:model="phone_e164" autocomplete="tel" />
            </div>

            <fieldset class="mt-6">
                <legend class="field-label">Color de agenda</legend>
                <div class="flex flex-wrap gap-2">
                    @foreach (User::AGENDA_COLORS as $hex)
                        <label class="cursor-pointer">
                            <input type="radio" value="{{ $hex }}" wire:model="agenda_color" class="peer sr-only">
                            <span class="block size-8 rounded-full ring-offset-2 peer-checked:ring-2 peer-checked:ring-accent" style="background: {{ $hex }}"></span>
                        </label>
                    @endforeach
                </div>
                <x-field-error name="agenda_color" />
            </fieldset>

            @if (auth()->user() instanceof \Illuminate\Contracts\Auth\MustVerifyEmail && ! auth()->user()->hasVerifiedEmail())
                <div>
                    <p class="text-sm mt-2 text-gray-800">
                        {{ __('Your email address is unverified.') }}

                        <button wire:click.prevent="sendVerification" class="underline text-sm text-gray-600 hover:text-gray-900 rounded-md focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500">
                            {{ __('Click here to re-send the verification email.') }}
                        </button>
                    </p>

                    @if (session('status') === 'verification-link-sent')
                        <p class="mt-2 font-medium text-sm text-green-600">
                            {{ __('A new verification link has been sent to your email address.') }}
                        </p>
                    @endif
                </div>
            @endif
        </div>

        <div class="flex items-center gap-4">
            <x-primary-button>{{ __('Save') }}</x-primary-button>

            <x-action-message class="me-3" on="profile-updated">
                {{ __('Saved.') }}
            </x-action-message>
        </div>
    </form>
</section>
