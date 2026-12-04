<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * The suite renders real Blade views, and every layout calls @vite(...).
     * Without this, each of those tests needs a compiled public/build/manifest.json
     * and fails with a 500 wherever the assets have not been built — which is
     * every fresh checkout and every CI run. Nothing here asserts anything about
     * the bundle, so the tag is stubbed out rather than built. Playwright, which
     * does need the real assets, builds them itself.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }
}
