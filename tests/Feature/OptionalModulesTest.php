<?php

namespace Tests\Feature;

use App\Installer\Steps\ChooseDatabaseAction;
use App\Installer\Steps\InstallPolirium;
use App\Installer\Support\BufferedArtisanRunner;
use App\Installer\Support\ExistingDatabaseInspector;
use App\Installer\Support\InstallationProgress;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Polirium\Core\Base\Http\Models\Module;
use Polirium\Core\Base\Service\ModuleManager;
use Tests\TestCase;

class OptionalModulesTest extends TestCase
{
    public function test_fresh_install_upgrade_and_manual_activation(): void
    {
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        foreach (glob(platform_path('core/base/database/migrations/*_modules_table.php')) as $file) {
            (require $file)->up();
        }
        $progress = tempnam(sys_get_temp_dir(), 'optional-modules-');
        try {
            Module::withoutEvents(function () use ($progress) {
                $manager = app(ModuleManager::class);
                $installer = new InstallPolirium(
                    \Mockery::mock(BufferedArtisanRunner::class),
                    new InstallationProgress($progress),
                    \Mockery::mock(ExistingDatabaseInspector::class),
                );
                session()->put([
                    ChooseDatabaseAction::SESSION_MODE => ChooseDatabaseAction::MODE_FRESH,
                    'installer.database_stage' => 'discover_modules',
                ]);
                $installer->runNextStage();
                $defaults = $manager->pendingDefaults();
                $this->assertContains('accounting', $defaults);
                $this->assertSame($defaults, session('installer.pending_modules'));
                foreach (['hrm','vnaccounting'] as $optional) {
                    $this->assertNotContains($optional, $defaults);
                    session()->push('installer.pending_modules', $optional);
                }
                Artisan::shouldReceive('call')->with('optimize:clear')->andReturn(0);
                $installer->runNextStage();
                $this->assertSame(['hrm','vnaccounting'], Module::pending()->orderBy('name')->pluck('name')->all());
                $this->assertFalse(Schema::hasTable('hr_runs'));
                $this->assertFalse(Schema::hasTable('vn_books'));
                foreach (['hrm','vnaccounting'] as $optional) {
                    Artisan::shouldReceive('call')->once()->with('migrate', [
                        '--path'=>Module::where('name',$optional)->value('path').'/database/migrations',
                        '--realpath'=>true, '--force'=>true,
                    ])->andReturn(0);
                    $this->assertTrue($manager->enable($optional));
                }
                $this->assertTrue($manager->disable('hrm'));
                session()->put([
                    ChooseDatabaseAction::SESSION_MODE => ChooseDatabaseAction::MODE_UPGRADE,
                    ChooseDatabaseAction::SESSION_HAD_MODULES => true,
                    'installer.database_stage' => 'discover_modules',
                ]);
                $installer->runNextStage();
                $this->assertSame([],session('installer.pending_modules'));
                $this->assertSame('disabled',Module::where('name','hrm')->value('status'));
                $this->assertSame('active',Module::where('name','vnaccounting')->value('status'));
            });
        } finally {
            @unlink($progress);
        }
    }
}
