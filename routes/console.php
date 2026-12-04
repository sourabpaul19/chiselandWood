<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('tasks:mark-overdue')->hourly();
Schedule::command('contracts:alerts')->dailyAt('08:30');

// Re-post every finance document into the general ledger (safe to run again - each document owns one entry).
Artisan::command('ledger:rebuild', function () {
    $counts = app(\App\Services\AccountingService::class)->rebuild(fn ($what, $n) => $this->line(str_pad($what, 22) . " $n entries"));
    $tb = \Illuminate\Support\Facades\DB::table('journal_lines')->selectRaw('SUM(debit) d, SUM(credit) c')->first();
    $this->info('Ledger rebuilt. Total debits ' . inr($tb->d, 2) . ' / credits ' . inr($tb->c, 2));
})->purpose('Re-post all invoices, receipts, bills, payments and expenses into the general ledger');

// Phase 8: the automated tests run against a copy of the demo data (each test rolls back). Refresh the copy with this.
Artisan::command('testdb:refresh {--from=}', function () {
    $c = config('database.connections.mysql');
    $from = $this->option('from') ?: $c['database'];
    $to = env('TEST_DB_DATABASE', 'chiselwood_test');
    abort_if(strcasecmp($from, $to) === 0, 1, 'The test database must not be the live one.');
    $bin = rtrim(env('MYSQL_BIN', ''), '/\\');
    $exe = fn ($x) => $bin ? $bin . DIRECTORY_SEPARATOR . $x : $x;
    $auth = '-h' . escapeshellarg($c['host']) . ' -P' . (int) $c['port'] . ' -u' . escapeshellarg($c['username']) . ($c['password'] !== '' && $c['password'] !== null ? ' -p' . escapeshellarg($c['password']) : '');
    $dump = storage_path('app/private/testdb.sql');
    $run = function (string $cmd) { exec($cmd . ' 2>&1', $out, $code); if ($code) { throw new RuntimeException(implode("\n", $out)); } };
    $this->line("Copying $from into $to ...");
    $run($exe('mysqldump') . " $auth --single-transaction --routines " . escapeshellarg($from) . ' > ' . escapeshellarg($dump));
    $run($exe('mysql') . " $auth -e " . escapeshellarg("DROP DATABASE IF EXISTS `$to`; CREATE DATABASE `$to` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"));
    $run($exe('mysql') . " $auth " . escapeshellarg($to) . ' < ' . escapeshellarg($dump));
    @unlink($dump);
    $this->info("Test database $to is ready. Run: php artisan test");
})->purpose('Copy the demo database into the test database used by php artisan test');

// Clean SQL export for uploading to the live server (phpMyAdmin exports broke on large cache rows and wrote HTML into the file).
// Skips throwaway data (cache, sessions, queued jobs) but keeps those tables; no CREATE DATABASE / USE, so it imports into any database name.
Artisan::command('db:export-for-server {--path= : where to write the .sql (default storage/backups/...)}', function () {
    $c = config('database.connections.mysql');
    $bin = rtrim(env('MYSQL_BIN', ''), '/\\');
    $exe = fn ($x) => $bin ? $bin . DIRECTORY_SEPARATOR . $x : $x;
    $auth = '-h' . escapeshellarg($c['host']) . ' -P' . (int) $c['port'] . ' -u' . escapeshellarg($c['username']) . ($c['password'] !== '' && $c['password'] !== null ? ' -p' . escapeshellarg($c['password']) : '');
    $db = $c['database'];
    $out = $this->option('path') ?: storage_path('backups/' . strtolower($db) . '-for-server-' . now()->format('Ymd-His') . '.sql');
    $run = function (string $cmd) { exec($cmd . ' 2>&1', $o, $code); if ($code) { throw new RuntimeException(implode("\n", $o)); } return $o; };

    $present = collect(DB::select('SHOW TABLES'))->map(fn ($r) => array_values((array) $r)[0]);
    $skipData = $present->intersect(['cache', 'cache_locks', 'sessions', 'jobs', 'job_batches'])->values();
    $common = "$auth --single-transaction --skip-lock-tables --default-character-set=utf8mb4 --max_allowed_packet=256M --hex-blob --routines --triggers --skip-add-locks";

    // big rows: lift the server's limit for this session (resets when MySQL restarts)
    try { DB::statement('SET GLOBAL max_allowed_packet = 268435456'); } catch (\Throwable) { $this->warn('Could not raise max_allowed_packet - continuing.'); }

    $this->line("Exporting $db (" . $present->count() . " tables; data skipped for: " . ($skipData->implode(', ') ?: 'none') . ') ...');
    $ignore = $skipData->map(fn ($t) => '--ignore-table=' . escapeshellarg("$db.$t"))->implode(' ');
    $run($exe('mysqldump') . " $common $ignore " . escapeshellarg($db) . ' > ' . escapeshellarg($out));
    if ($skipData->isNotEmpty()) {   // the skipped tables, structure only
        $run($exe('mysqldump') . " $common --no-data --skip-routines --skip-triggers " . escapeshellarg($db) . ' ' . $skipData->map(fn ($t) => escapeshellarg($t))->implode(' ') . ' >> ' . escapeshellarg($out));
    }

    // sanity checks: complete, no HTML, no database switching
    $sql = file_get_contents($out);
    $problems = [];
    if (!str_contains($sql, '-- Dump completed')) $problems[] = 'the dump did not finish';
    if (preg_match('/<div|<html|<\/a>/i', $sql)) $problems[] = 'it contains HTML';
    if (preg_match('/^\s*(CREATE DATABASE|USE )/mi', $sql)) $problems[] = 'it switches database';
    $tables = preg_match_all('/^CREATE TABLE/m', $sql);
    if ($problems) { $this->error('Export looks wrong: ' . implode('; ', $problems) . ". File: $out"); return 1; }
    $this->info("Clean export written: $out");
    $this->line(sprintf('%d tables, %.1f MB. Import it on the server into an EMPTY database (phpMyAdmin → Import).', $tables, filesize($out) / 1048576));
})->purpose('Write a clean .sql export of this database for uploading to the live server');

// Website admin (/website-admin): create or reset an account. The password is asked for (hidden) unless --password is given.
Artisan::command('webadmin:create {email} {--name=} {--role=admin} {--password=}', function () {
    $email = strtolower(trim($this->argument('email')));
    if (! filter_var($email, FILTER_VALIDATE_EMAIL)) { $this->error('That is not a valid email address.'); return 1; }
    $role = $this->option('role');
    if (! array_key_exists($role, \App\Models\WebAdmin::ROLES)) { $this->error('Role must be admin or editor.'); return 1; }
    $password = $this->option('password') ?: $this->secret('Password (at least 10 characters, letters and numbers)');
    if (! is_string($password) || strlen($password) < 10 || ! preg_match('/[A-Za-z]/', $password) || ! preg_match('/\d/', $password)) {
        $this->error('Password must be at least 10 characters and contain letters and numbers.'); return 1;
    }
    $admin = \App\Models\WebAdmin::firstOrNew(['email' => $email]);
    $admin->fill(['name' => $this->option('name') ?: ($admin->name ?: \Illuminate\Support\Str::before($email, '@')), 'role' => $role, 'is_active' => true]);
    $admin->password = $password;
    $admin->save();
    $this->info(($admin->wasRecentlyCreated ? 'Created' : 'Updated') . " website admin {$email} ({$role}). Sign in at " . url('/website-admin'));
})->purpose('Create (or reset the password of) a website-admin account for /website-admin');
