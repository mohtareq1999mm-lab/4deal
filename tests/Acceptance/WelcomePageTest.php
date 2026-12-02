<?php

namespace Tests\Acceptance;

use Tests\TestCase;

class WelcomePageTest extends TestCase
{
    public function test_a_visitor_can_open_the_home_page(): void
    {
        $this->get('/')->assertOk()->assertSee(config('app.name'));
    }
}
