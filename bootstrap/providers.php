<?php

declare(strict_types=1);

use App\Providers\AppServiceProvider;
use App\Providers\FortifyServiceProvider;
use Local\LocalServiceProvider;

return [
    AppServiceProvider::class,
    FortifyServiceProvider::class,
    // The owner's own additions in local/ (git-excluded), loaded only when that folder has them.
    ...(class_exists(LocalServiceProvider::class) ? [LocalServiceProvider::class] : []),
];
