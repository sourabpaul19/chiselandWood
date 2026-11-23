<?php

namespace Tests\Feature;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    /** The home address is the public website; the portal starts at /login. */
    public function test_the_application_returns_a_successful_response(): void
    {
        $this->get('/')->assertOk();
        $this->get('/login')->assertStatus(200);
    }
}
