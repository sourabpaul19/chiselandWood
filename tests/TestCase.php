<?php

namespace Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;

/**
 * Tests run against chiselwood_test - a copy of the demo data made by `php artisan testdb:refresh` -
 * and every test is rolled back, so the copy stays as it was.
 */
abstract class TestCase extends BaseTestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $db = DB::connection()->getDatabaseName();
        if (strcasecmp($db, env('TEST_DB_DATABASE', 'chiselwood_test')) !== 0) {
            $this->fail("Refusing to run against database '$db' - tests only run on the test copy (php artisan testdb:refresh).");
        }
        if (!DB::table('users')->where('email', 'admin@test.com')->exists()) {
            $this->markTestSkipped('The test database has no demo data - run: php artisan testdb:refresh');
        }
        \App\Services\FinancialStatements::flush();
        \App\Models\Account::flushCache();
    }

    /** Sign in as a demo user. */
    protected function as(string $email): static
    {
        return $this->actingAs(User::where('email', $email)->firstOrFail());
    }

    /** Signed-in GET that must not blow up; returns the status code. */
    protected function statusAs(string $email, string $url): int
    {
        $this->app['auth']->forgetGuards();

        return $this->as($email)->get($url)->getStatusCode();
    }
}
