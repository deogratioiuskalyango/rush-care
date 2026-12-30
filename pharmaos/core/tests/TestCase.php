<?php

namespace Tests;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** CI and fresh checkouts have no .env; fall back to .env.example (phpunit.xml values still win). */
    public function createApplication(): Application
    {
        $app = require __DIR__.'/../bootstrap/app.php';
        if (! file_exists($app->environmentPath().'/.env')) {
            $app->loadEnvironmentFrom('.env.example');
        }
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }
}
