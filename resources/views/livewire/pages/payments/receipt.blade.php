<?php

use App\Models\Payment;
use App\Services\AuditLogger;
use App\Support\ClinicClock;
use App\Support\MoneyFormatter;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] class extends Component
{
    #[Locked]
    public Payment $payment;

    public function mount(Payment $payment, AuditLogger $audit): void
    {
        abort_unless(auth()->user()?->can('view', $payment), 403);

        $this->payment = $payment->load(['patient', 'receivedByUser', 'allocations.quote']);
        $audit->log('payments.receipt_viewed', $payment);
    }
}; ?>

<div class="max-w-lg mx-auto">
    <x-page-header :title="'Recibo '.$payment->number" :subtitle="$payment->patient->full_name" :back="route('patients.show', $payment->patient)">
        <x-slot:actions>
            <button type="button" onclick="window.print()" class="btn-primary">Imprimir</button>
        </x-slot:actions>
    </x-page-header>

    <article class="card p-6 text-sm print:shadow-none">
        <header class="mb-4 border-b border-line pb-4">
            <p class="text-lg font-semibold">{{ config('app.name') }}</p>
            <p class="text-mute">Recibo interno {{ $payment->number }}</p>
            <p>{{ ClinicClock::toLocal($payment->paid_at)->format('d/m/Y H:i') }} (Lima)</p>
        </header>

        <dl class="space-y-2">
            <div class="flex justify-between"><dt class="text-mute">Paciente</dt><dd>{{ $payment->patient->full_name }}</dd></div>
            <div class="flex justify-between"><dt class="text-mute">Medio</dt><dd>{{ $payment->method->label() }}</dd></div>
            @if ($payment->reference)
                <div class="flex justify-between"><dt class="text-mute">Operación</dt><dd>{{ $payment->reference }}</dd></div>
            @endif
            <div class="flex justify-between text-base font-semibold"><dt>Importe</dt><dd>{{ MoneyFormatter::format($payment->amount) }}</dd></div>
            <div class="flex justify-between"><dt class="text-mute">Cobró</dt><dd>{{ $payment->receivedByUser->name }}</dd></div>
        </dl>

        @if ($payment->allocations->isNotEmpty())
            <section class="mt-4 border-t border-line pt-4">
                <h2 class="mb-2 font-semibold">Imputación</h2>
                <ul class="space-y-1">
                    @foreach ($payment->allocations as $allocation)
                        <li class="flex justify-between">
                            <span>{{ $allocation->quote?->number ?? '—' }}</span>
                            <span>{{ MoneyFormatter::format($allocation->amount) }}</span>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        <footer class="mt-6 border-t border-line pt-4 text-xs text-mute">
            Recibo interno: no es comprobante de pago SUNAT.
        </footer>
    </article>
</div>
