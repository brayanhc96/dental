<?php

namespace App\Providers;

use App\Auth\ClinicAwareUserProvider;
use App\Enums\UserRole;
use App\Models\Patient;
use App\Models\TreatmentPlanItem;
use App\Models\User;
use App\Policies\DocumentTemplatePolicy;
use App\Services\NotificationTriggers;
use App\Services\TreatmentConsumableService;
use App\Support\Captcha\CaptchaVerifier;
use App\Support\Captcha\FakeCaptchaVerifier;
use App\Support\Captcha\TurnstileCaptchaVerifier;
use App\Support\ClinicContext;
use Illuminate\Auth\AuthManager;
use Illuminate\Auth\SessionGuard;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Captcha detrás de una interfaz: fake solo en tests; Turnstile en el resto (sin secreto rechaza).
        $this->app->bind(CaptchaVerifier::class, fn () => $this->app->environment('testing')
            ? new FakeCaptchaVerifier
            : new TurnstileCaptchaVerifier);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Auth::provider('clinic_eloquent', function ($app, array $config): ClinicAwareUserProvider {
            return new ClinicAwareUserProvider($app['hash'], $config['model']);
        });

        // Pila del contexto previo a cada job: con cola `sync` el job corre dentro de la petición
        // y al terminar debe restaurar la clínica de la petición, no dejarla vacía (2026-12-04).
        /** @var list<int|null> $clinicContextStack */
        $clinicContextStack = [];

        $restoreClinicContext = function () use (&$clinicContextStack): void {
            if ($clinicContextStack === []) {
                ClinicContext::clear();

                return;
            }

            ClinicContext::set(array_pop($clinicContextStack));
        };

        Queue::looping(function () use (&$clinicContextStack): void {
            $clinicContextStack = [];
            ClinicContext::clear();
        });

        Event::listen(JobProcessing::class, function (JobProcessing $event) use (&$clinicContextStack): void {
            $clinicContextStack[] = ClinicContext::id();

            $command = $event->job->payload()['data']['command'] ?? null;

            if (! is_string($command)) {
                return;
            }

            $job = unserialize($command, ['allowed_classes' => true]);

            if (! is_object($job) || ! property_exists($job, 'clinicId') || ! is_numeric($job->clinicId)) {
                return;
            }

            ClinicContext::set((int) $job->clinicId);
        });

        Event::listen(JobProcessed::class, $restoreClinicContext);

        Event::listen(JobFailed::class, $restoreClinicContext);

        // Inventario (2026-12-04): al marcar un ítem del plan como hecho se descuentan sus insumos.
        TreatmentPlanItem::updated(fn (TreatmentPlanItem $item) => app(TreatmentConsumableService::class)->onPlanItemUpdated($item));

        // Notificaciones (2026-12-04): correo al agendar/cancelar cita y al crear un recall.
        NotificationTriggers::register();

        Gate::before(function ($user, string $ability) {
            return $user instanceof User && $user->hasRole(UserRole::Admin->value) ? true : null;
        });

        Gate::define('issue-prescription', function (User $user, Patient $patient): bool {
            return app(DocumentTemplatePolicy::class)->issuePrescription($user, $patient);
        });
        Gate::define('issue-consent', function (User $user, Patient $patient): bool {
            return app(DocumentTemplatePolicy::class)->issueConsent($user, $patient);
        });

        // Límites de la API pública (M12): por IP; el de documento se aplica en BookingController.
        RateLimiter::for('public-read', fn (Request $request) => Limit::perMinute(60)->by($request->ip()));
        RateLimiter::for('public-booking', fn (Request $request) => [
            Limit::perMinute(5)->by($request->ip()),
            Limit::perDay(20)->by($request->ip()),
        ]);
        RateLimiter::for('public-manage', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));

        Auth::resolved(function (AuthManager $auth): void {
            $guard = $auth->guard('web');
            if ($guard instanceof SessionGuard) {
                $guard->setRememberDuration(60 * 24 * 30);
            }
        });
    }
}
