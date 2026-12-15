<?php

namespace Polirium\Modules\VnAccounting;

use Polirium\Core\Support\Providers\PoliriumBaseServiceProvider;

final class VnAccountingServiceProvider extends PoliriumBaseServiceProvider
{
    public function register(): void
    {
        $this->setNamespace('modules/vnaccounting')->loadConfigurations(['invoice']);
    }

    public function boot(): void
    {
        $this->loadViews()->loadRoutes(['web'])->loadMigrations();
    }
}
