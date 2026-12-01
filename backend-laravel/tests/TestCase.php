<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['laundryaku.bridge_token' => 'test-bridge', 'laundryaku.fastapi_token' => 'test-fastapi']);
        \Illuminate\Support\Facades\Http::preventStrayRequests();
    }
}
