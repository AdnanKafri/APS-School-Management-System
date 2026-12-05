<?php

namespace Tests\Feature;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** @runTestsInSeparateProcesses @preserveGlobalState disabled */
class ConfigurationBootstrapTest extends TestCase
{
    public function test_pagination_and_fresh_config_bootstrap_preserve_configuration_and_routes()
    {
        $this->assertSame('sqlite', DB::getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $this->assertSame('10', constant('paginate_num'));
        Schema::create('pagination_fixture', function ($t) { $t->increments('id'); });
        for ($n=0; $n<23; ++$n) DB::table('pagination_fixture')->insert(['id'=>$n+1]);
        $page = DB::table('pagination_fixture')->orderBy('id')->paginate(paginate_num, ['*'], 'page', 2);
        $this->assertSame(10,(int)$page->perPage());
        $this->assertSame(23,$page->total());
        $this->assertEquals(range(11,20),$page->pluck('id')->all());

        $path = storage_path('framework/cache/config-bootstrap-fixture.php');
        $old = getenv('APP_CONFIG_CACHE');
        $oldEnv = $_ENV['APP_CONFIG_CACHE'] ?? null;
        $oldServer = $_SERVER['APP_CONFIG_CACHE'] ?? null;
        // Laravel 7 recognizes slash-rooted paths, but not Windows drive prefixes.
        $cachePath = str_replace('\\','/',$path);
        if (DIRECTORY_SEPARATOR === '\\') $cachePath = substr($cachePath,2);
        putenv('APP_CONFIG_CACHE='.$cachePath);
        $_ENV['APP_CONFIG_CACHE']=$cachePath;
        $_SERVER['APP_CONFIG_CACHE']=$cachePath;
        try {
            $before = config('student_results');
            $this->assertSame(0,Artisan::call('config:cache'));
            $this->assertFileExists($path);
            $cached = require $path;
            $this->assertSame($before,$cached['student_results']);
            $fresh = require base_path('bootstrap/app.php');
            $fresh->make(Kernel::class)->bootstrap();
            $this->assertTrue($fresh->configurationIsCached());
            $this->assertSame($before,$fresh['config']->get('student_results'));
            $routes = $fresh['router']->getRoutes();
            $this->assertNotNull($routes->getByName('read_notification'));
            $this->assertNotNull($routes->getByName('dashboard.students.room.view_schedule'));
            $this->assertNotEmpty(array_filter($routes->getRoutes(), function ($route) {
                return strpos($route->uri(),'api/') === 0;
            }));
            $this->assertSame('10',constant('paginate_num'));
        } finally {
            if (is_file($path)) unlink($path);
            if ($old === false) putenv('APP_CONFIG_CACHE'); else putenv('APP_CONFIG_CACHE='.$old);
            if ($oldEnv === null) unset($_ENV['APP_CONFIG_CACHE']); else $_ENV['APP_CONFIG_CACHE']=$oldEnv;
            if ($oldServer === null) unset($_SERVER['APP_CONFIG_CACHE']); else $_SERVER['APP_CONFIG_CACHE']=$oldServer;
        }
    }
}
