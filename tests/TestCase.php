<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Mọi request HTTP ra ngoài phải được Http::fake() — không bao giờ gọi API thật (tốn tiền).
        Http::preventStrayRequests();
    }
}
