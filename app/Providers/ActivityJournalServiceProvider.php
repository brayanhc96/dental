<?php

namespace App\Providers;

use App\Listeners\ActivityJournalSubscriber;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

/** Diario de actividad (réplica DentalPin `activity_journal`): engancha oyentes sin tocar otros módulos. */
class ActivityJournalServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        ActivityJournalSubscriber::registerModelEvents();
        Event::subscribe(ActivityJournalSubscriber::class);
    }
}
