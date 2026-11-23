<?php

namespace Tests\Feature\Erp;

use Tests\TestCase;

/** The home address is the public website; /login and /dashboard take people into their own portal. */
class HomeRedirectTest extends TestCase
{
    public function test_home_is_the_public_website_with_a_portal_login_link(): void
    {
        $this->get('/')->assertOk()->assertSee('Portal login')->assertSee(route('login'), false);
        $this->get('/login')->assertOk()->assertSee('Login to your account');
    }

    /** @dataProvider homes */
    public function test_signed_in_people_go_to_their_own_portal(string $email, string $landing): void
    {
        $this->as($email)->get('/')->assertOk()->assertSee('My portal');
        $this->followingRedirects()->get('/dashboard')->assertOk();
        $this->assertStringStartsWith($landing, request()->path());
    }

    public static function homes(): array
    {
        return ['back office' => ['accounts@test.com', 'admin/'], 'client' => ['rohan.mukherjee@example.com', 'client/dashboard'],
            'contractor' => ['kolkata.woodcraft.works@example.com', 'vendor/dashboard'], 'staff' => ['vikram.das@example.com', 'staff/dashboard'],
            'dealer' => ['sharma.decor@example.com', 'partner/dashboard']];
    }
}
