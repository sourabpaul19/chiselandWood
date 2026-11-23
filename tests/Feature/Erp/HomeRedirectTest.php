<?php

namespace Tests\Feature\Erp;

use Tests\TestCase;

/** The site's home address opens the login page, or your own portal when you are signed in. */
class HomeRedirectTest extends TestCase
{
    public function test_signed_out_visitors_get_the_login_page(): void
    {
        $this->get('/')->assertRedirect('/login');
        $this->followingRedirects()->get('/')->assertOk()->assertSee('Login to your account');
    }

    /** @dataProvider homes */
    public function test_signed_in_people_go_to_their_own_portal(string $email, string $landing): void
    {
        $this->as($email)->followingRedirects()->get('/')->assertOk();
        $this->assertStringStartsWith($landing, request()->path());
    }

    public static function homes(): array
    {
        return ['back office' => ['accounts@test.com', 'admin/'], 'client' => ['rohan.mukherjee@example.com', 'client/dashboard'],
            'contractor' => ['kolkata.woodcraft.works@example.com', 'vendor/dashboard'], 'staff' => ['vikram.das@example.com', 'staff/dashboard'],
            'dealer' => ['sharma.decor@example.com', 'partner/dashboard']];
    }
}
