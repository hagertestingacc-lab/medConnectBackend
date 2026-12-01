<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    public function createApplication()
    {
        $testKey = 'base64:'.base64_encode(random_bytes(32));
        putenv('APP_KEY='.$testKey);
        $_ENV['APP_KEY'] = $testKey;
        $_SERVER['APP_KEY'] = $testKey;

        return parent::createApplication();
    }
}
