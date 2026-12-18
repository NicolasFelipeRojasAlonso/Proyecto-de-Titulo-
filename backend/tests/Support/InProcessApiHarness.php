<?php

namespace Tests\Support;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Facade;

/** Permite postJson/getJson contra la aplicación ya bootstrapeada (scripts prepare). */
final class InProcessApiHarness extends BaseTestCase
{
    private static ?Application $application = null;

    public static function using(Application $app): self
    {
        self::$application = $app;
        $harness = new self('in_process_api');
        $harness->app = $app;
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication($app);

        return $harness;
    }

    public function createApplication(): Application
    {
        if (self::$application === null) {
            return parent::createApplication();
        }

        return self::$application;
    }
}