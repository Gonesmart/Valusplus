<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    /**
     * SMSPool and Get A Text are LIVE keys with no sandbox (CLAUDE.md guardrail).
     * Any HTTP call in the test suite that isn't explicitly Http::fake()'d
     * throws instead of silently hitting the network.
     */
    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }
}
