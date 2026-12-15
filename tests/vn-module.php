<?php

use Illuminate\Config\Repository;
use Illuminate\Events\Dispatcher;
use Illuminate\Foundation\Application;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Facade;

$loader = require dirname(__DIR__).'/vendor/autoload.php';

if (!function_exists('admin_prefix')) {
    function admin_prefix() { return 'admin'; }
}
if (!function_exists('platform_path')) {
    function platform_path() { return dirname(__DIR__).'/platform/'; }
}

function ensureModule(bool $ok, string $message): void
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
}

$modules = dirname(__DIR__).'/platform/modules';
$root = $modules.'/vnaccounting';
$manifest = json_decode(file_get_contents($root.'/composer.json'),true,512,JSON_THROW_ON_ERROR);
$metadata = json_decode(file_get_contents($root.'/module.json'),true,512,JSON_THROW_ON_ERROR);
$provider = $manifest['extra']['laravel']['providers'][0];
ensureModule($metadata['providers']===[$provider],'Provider mismatch');
$loader->addPsr4(array_key_first($manifest['autoload']['psr-4']),$root.'/src');
foreach ([['accounting'],['vnaccounting'],['accounting','vnaccounting']] as $enabled) {
    $app = new Application(dirname(__DIR__));
    $app->instance('files',new Illuminate\Filesystem\Filesystem());
    $app->instance('config',new Repository(['app'=>['env'=>'testing']]));
    Facade::clearResolvedInstances();
    Facade::setFacadeApplication($app);
    $router = new Router(new Dispatcher($app),$app);
    $app->instance('router',$router);
    foreach ($enabled as $module) {
        if ($module==='vnaccounting') {
            $service = new $provider($app);
            $service->register();
            $service->boot();
        } else {
            require $modules.'/accounting/routes/web.php';
        }
    }
    $routes = $router->getRoutes();
    $routes->refreshNameLookups();
    $vn = in_array('vnaccounting',$enabled,true);
    ensureModule((bool)$routes->getByName('vnaccounting.ledger')===$vn,'VN route leakage');
    ensureModule((bool)$routes->getByName('accountings.payment.index')===in_array('accounting',$enabled,true),'Legacy route leakage');
    ensureModule(!$routes->getByName('accountings.ledger'),'Legacy module still registers VN ledger');
    ensureModule($app['config']->has('modules.vnaccounting.menu')===$vn,'Menu leakage');
    foreach (require $modules.'/accounting/config/menu.php' as $legacy) {
        ensureModule(!str_contains($legacy['route'] ?? '','ledger'),'Legacy ledger menu');
    }
    if (!$vn) {
        continue;
    }
    ensureModule(config('modules.vnaccounting.invoice')!==null,'Missing provider settings');
    $permissions = array_column(config('modules.vnaccounting.permissions'),'flag');
    foreach (config('modules.vnaccounting.menu') as $item) {
        if ($item['id']==='module_vnaccounting') {
            ensureModule(!isset($item['parent']),'VN menu nested in legacy menu');
        }
        if ($item['route']) {
            ensureModule((bool)$routes->getByName($item['route']),$item['route']);
        }
    }
    foreach ($routes as $route) {
        if (!str_starts_with($route->getName() ?? '','vnaccounting.')) {
            continue;
        }
        [$class,$method]=explode('@',$route->getActionName());
        ensureModule(method_exists($class,$method),$route->getActionName());
        foreach ($route->middleware() as $middleware) {
            if (str_starts_with($middleware,'can:vnaccounting.')) {
                ensureModule(in_array(substr($middleware,4),$permissions,true),$middleware);
            }
        }
    }
}
$files = glob($root.'/database/migrations/*.php');
ensureModule(count($files)>=8,'Missing migrations');
foreach ($files as $migration) {
    ensureModule(!file_exists($modules.'/accounting/database/migrations/'.basename($migration)),'Duplicate migration');
}
echo "Module isolation OK\n";
