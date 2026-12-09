<?php

use App\Providers\ActivityJournalServiceProvider;
use App\Providers\AppServiceProvider;
use App\Providers\LeadsServiceProvider;
use App\Providers\VoltServiceProvider;

return [
    AppServiceProvider::class,
    VoltServiceProvider::class,
    ActivityJournalServiceProvider::class,
    LeadsServiceProvider::class,
];
