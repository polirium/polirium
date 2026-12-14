<?php

namespace Polirium\Modules\Hrm;

use Polirium\Core\Support\Providers\PoliriumBaseServiceProvider;

final class HrmServiceProvider extends PoliriumBaseServiceProvider
{
    public function register(): void
    {
        $this->setNamespace('modules/hrm')->loadConfigurations(['menu', 'permissions']);
    }

    public function boot(): void
    {
        $this->loadViews()->loadRoutes(['web'])->loadMigrations();
    }
}
