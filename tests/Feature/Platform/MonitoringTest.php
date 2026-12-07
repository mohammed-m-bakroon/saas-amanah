<?php

/*
| Week 8 monitoring: Horizon for Super Admins only (NFR-09), Horizon in System health,
| daily database backups kept 7 days (NFR-06), the charity on Sentry error reports.
*/

use App\Console\Commands\BackupDatabase;
use App\Domain\Accounts\Enums\TenantRole;
use App\Domain\Platform\Enums\AdminActionType;
use App\Domain\Platform\Models\AdminAction;
use App\Domain\Platform\SystemHealth;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\TenantManager;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Horizon\Contracts\JobRepository;
use Laravel\Horizon\Contracts\MasterSupervisorRepository;
use Laravel\Horizon\Contracts\MetricsRepository;
use Sentry\Event;
use Sentry\SentrySdk;
use Sentry\State\Scope;

beforeEach(function () {
    $this->admin = User::factory()->create(['locale' => 'en']);
    $this->admin->forceFill(['is_super_admin' => true])->save();
    $this->tenant = Tenant::factory()->create(['subdomain' => 'sawt']);
});

describe('Horizon dashboard', function () {
    it('opens for Super Admins on the platform domain only', function () {
        $this->actingAs($this->admin)->get('http://amanah.test/horizon')->assertOk();
        $this->get('http://sawt.amanah.test/horizon')->assertNotFound();
    });

    it('is a 404 for charity members, even locally, and asks guests to log in', function () {
        app()->detectEnvironment(fn () => 'local');
        $owner = addMember($this->tenant, TenantRole::Owner);

        $this->actingAs($owner)->get('http://amanah.test/horizon')->assertNotFound();
        $this->actingAs($owner)->getJson('http://amanah.test/horizon/api/stats')->assertNotFound();
        expect(Gate::forUser($owner)->check('viewHorizon'))->toBeFalse()
            ->and(Gate::forUser($this->admin)->check('viewHorizon'))->toBeTrue();

        auth()->logout();
        $this->get('http://amanah.test/horizon')->assertRedirect('http://amanah.test/login');
    });
});

describe('System health: queue workers', function () {
    function horizonMasters(array $masters): void
    {
        config(['queue.default' => 'redis']);
        app()->instance(MasterSupervisorRepository::class, Mockery::mock(MasterSupervisorRepository::class, ['all' => $masters]));
    }

    function workerCheck(): ?array
    {
        return collect(SystemHealth::checks())->firstWhere('key', 'workers');
    }

    it('says whether Horizon is running, paused or stopped', function () {
        horizonMasters([(object) ['status' => 'running']]);
        expect(workerCheck())->status->toBe(SystemHealth::OK);

        horizonMasters([(object) ['status' => 'paused']]);
        expect(workerCheck())->status->toBe(SystemHealth::WARNING);

        horizonMasters([]);
        expect(workerCheck())->status->toBe(SystemHealth::PROBLEM)->value->toBe('Not running');
    });

    it('is left out while jobs run synchronously', function () {
        config(['queue.default' => 'sync']);

        expect(workerCheck())->toBeNull();
    });
});

describe('database backup', function () {
    beforeEach(function () {
        Storage::fake('backups');
        config(['database.connections.backup_test' => [
            'driver' => 'mysql', 'host' => 'mysql', 'port' => 3306,
            'database' => 'amanah', 'username' => 'sail', 'password' => 's3cret',
        ]]);
    });

    it('dumps the database with gzip, never puts the password on the command line, and keeps 7 days', function () {
        $disk = Storage::disk('backups');
        $disk->put('database/amanah-old.sql.gz', 'old');
        touch($disk->path('database/amanah-old.sql.gz'), now()->subDays(8)->getTimestamp());
        $disk->put('database/amanah-recent.sql.gz', 'recent');

        Process::fake(function (PendingProcess $process) {
            $resultFile = (string) str((string) collect($process->command)->first(fn ($arg) => str_starts_with($arg, '--result-file=')))->after('=');
            file_put_contents($resultFile, "CREATE TABLE donations (id int);\n");

            return Process::result();
        });

        $this->artisan('backup:database', ['--connection' => 'backup_test'])->assertSuccessful();

        Process::assertRan(function (PendingProcess $process) {
            $command = implode(' ', $process->command);

            return str_starts_with($command, 'mysqldump --host=mysql --port=3306 --user=sail --single-transaction')
                && str_ends_with($command, ' amanah')
                && ! str_contains($command, 's3cret')
                && $process->environment['MYSQL_PWD'] === 's3cret';
        });

        $backups = $disk->files('database');
        $new = collect($backups)->first(fn ($file) => str_starts_with($file, 'database/amanah-'.now()->utc()->format('Y-m-d')));
        expect($backups)->toHaveCount(2)
            ->not->toContain('database/amanah-old.sql.gz')
            ->toContain('database/amanah-recent.sql.gz')
            ->and(gzdecode($disk->get($new)))->toBe("CREATE TABLE donations (id int);\n");
    });

    it('fails, and stores nothing, when mysqldump fails', function () {
        Process::fake(fn () => Process::result(errorOutput: 'Access denied', exitCode: 2));

        $this->artisan('backup:database', ['--connection' => 'backup_test'])->assertFailed()->expectsOutputToContain('Access denied');

        expect(Storage::disk('backups')->allFiles())->toBe([]);
    });

    it('refuses a database that is not MySQL', function () {
        Process::fake();

        $this->artisan('backup:database')->assertFailed();

        Process::assertNothingRan();
    });

    it('is a daily task that System health watches', function () {
        expect(SystemHealth::tasks())->toHaveKey('backup:database')
            ->and(BackupDatabase::KEEP_DAYS)->toBe(7);
    });

    it('is judged on System health by the newest backup file, so a backup run by hand counts', function () {
        $check = fn (): array => collect(SystemHealth::checks())->firstWhere('key', 'task:backup:database');
        $disk = Storage::disk('backups');

        expect($check())->status->toBe(SystemHealth::WARNING)->value->toBe('No backup yet');

        $disk->put('database/amanah-old.sql.gz', 'old dump');
        touch($disk->path('database/amanah-old.sql.gz'), now()->subDays(2)->timestamp);
        expect($check())->status->toBe(SystemHealth::WARNING)->value->toStartWith('Late · last backup');

        $disk->put('database/amanah-new.sql.gz', str_repeat('x', 2048));
        expect($check())->status->toBe(SystemHealth::OK)->value->toContain('2.0 KB')->help->toBeNull();

        // A scheduled run that fails after the newest file is still a problem.
        $this->travel(1)->minute();
        $task = app(Schedule::class)->command('backup:database');
        $task->exitCode = 1;
        SystemHealth::recordTask($task);
        expect($check())->status->toBe(SystemHealth::PROBLEM);
    });
});

it('tags Sentry error reports with the charity while one is bound', function () {
    $tags = function (): array {
        $event = Event::createEvent();
        SentrySdk::getCurrentHub()->configureScope(function (Scope $scope) use (&$event) {
            $event = $scope->applyToEvent($event);
        });

        return $event?->getTags() ?? [];
    };

    app(TenantManager::class)->runAs($this->tenant, function () use ($tags) {
        expect($tags())->toMatchArray(['tenant_id' => (string) $this->tenant->id, 'tenant' => 'sawt']);
    });

    expect($tags())->not->toHaveKey('tenant');
});

describe('System health: background jobs', function () {
    beforeEach(function () {
        config(['queue.default' => 'redis']);
        app()->instance(MasterSupervisorRepository::class, Mockery::mock(MasterSupervisorRepository::class, ['all' => [(object) ['status' => 'running']]]));
        app()->instance(MetricsRepository::class, Mockery::mock(MetricsRepository::class, ['jobsProcessedPerMinute' => 12.0]));

        $this->failedJob = (object) [
            'id' => 'b3d1c9e0-0000-4000-8000-000000000001', 'connection' => 'redis', 'queue' => 'default',
            'name' => 'App\\Domain\\Donations\\Jobs\\SendReceiptEmail', 'status' => 'failed',
            'payload' => json_encode(['uuid' => 'b3d1c9e0-0000-4000-8000-000000000001', 'displayName' => 'SendReceiptEmail', 'pushedAt' => microtime(true)]),
            'exception' => "RuntimeException: SMTP is down\n#0 trace...", 'failed_at' => now()->subMinutes(5)->timestamp,
            'retried_by' => null,
        ];
        $this->jobs = Mockery::mock(JobRepository::class, [
            'countRecent' => 40, 'countFailed' => 1, 'countPending' => 2,
            'getFailed' => collect([$this->failedJob]),
            'getRecent' => collect([(object) ['id' => 'x', 'name' => 'App\\Domain\\Reporting\\Jobs\\UpdateDailySummary', 'queue' => 'default', 'status' => 'completed', 'completed_at' => now()->timestamp]]),
        ]);
        app()->instance(JobRepository::class, $this->jobs);
    });

    it('shows the numbers, the latest failed jobs and the latest jobs on the health page', function () {
        $this->actingAs($this->admin)->get('http://amanah.test/admin/health')->assertOk()
            ->assertSeeInOrder(['Background jobs', 'Jobs per minute', '12', 'Failed (7 days)', '1'])
            ->assertSee('SendReceiptEmail')->assertSee('RuntimeException: SMTP is down')->assertDontSee('#0 trace')
            ->assertSee('Retry')->assertSee('UpdateDailySummary')->assertSee('Done');
    });

    it('puts a failed job back on the queue, clears it from failed_jobs and logs who did it', function () {
        Queue::fake();
        $id = $this->failedJob->id;
        DB::table('failed_jobs')->insert(['uuid' => $id, 'connection' => 'redis', 'queue' => 'default', 'payload' => '{}', 'exception' => 'x', 'failed_at' => now()]);
        $this->jobs->shouldReceive('findFailed')->with($id)->andReturn($this->failedJob);
        $this->jobs->shouldReceive('storeRetryReference')->once();

        $this->actingAs($this->admin)->post("http://amanah.test/admin/health/jobs/{$id}/retry")
            ->assertRedirect(route('admin.health'))->assertSessionHas('status', 'SendReceiptEmail was put back on the queue.');

        expect(Queue::pushedRaw())->toHaveCount(1)
            ->and(json_decode(Queue::pushedRaw()->first()['payload'], true))->retry_of->toBe($id)->attempts->toBe(0)
            ->and(DB::table('failed_jobs')->where('uuid', $id)->exists())->toBeFalse()
            ->and(AdminAction::query()->sole())->action->toBe(AdminActionType::JobRetried)->properties->job->toBe('SendReceiptEmail');
    });

    it('says so when the failed job is gone, and is a 404 for everyone but Super Admins', function () {
        Queue::fake();
        $this->jobs->shouldReceive('findFailed')->andReturn(null);

        $this->actingAs($this->admin)->post('http://amanah.test/admin/health/jobs/gone-1/retry')
            ->assertRedirect(route('admin.health'))->assertSessionHas('error');

        $owner = addMember($this->tenant, TenantRole::Owner);
        $this->actingAs($owner)->post('http://amanah.test/admin/health/jobs/gone-1/retry')->assertNotFound();

        expect(Queue::pushedRaw())->toBeEmpty()->and(AdminAction::query()->count())->toBe(0);
    });
});

describe('System health: latest Sentry errors', function () {
    function sentryApi(): void
    {
        config([
            'sentry.dsn' => 'https://key@o1.ingest.de.sentry.io/2',
            'services.sentry_api' => ['token' => 'test-token', 'org' => 'amanah-s0', 'project' => 'amanah', 'url' => null],
        ]);
    }

    it('asks for the API settings while none are set', function () {
        Http::fake();

        $this->actingAs($this->admin)->get('http://amanah.test/admin/health')->assertOk()
            ->assertSee('Latest errors')->assertSee('Not connected');

        Http::assertNothingSent();
    });

    it('lists unresolved errors from the EU API of the DSN, and only links to sentry.io', function () {
        sentryApi();
        Http::fake(['de.sentry.io/api/0/projects/amanah-s0/amanah/issues/*' => Http::response([
            ['id' => '1', 'shortId' => 'AMANAH-1', 'title' => 'ErrorException: Undefined index', 'culprit' => 'App\\Foo::bar', 'level' => 'error',
                'count' => '7', 'userCount' => 2, 'lastSeen' => now()->subHour()->toIso8601String(), 'permalink' => 'https://amanah-s0.sentry.io/issues/1/'],
            ['id' => '2', 'shortId' => 'AMANAH-2', 'title' => 'Second error', 'level' => 'warning', 'count' => '1', 'permalink' => 'https://evil.example/issues/2/'],
        ])]);

        $this->actingAs($this->admin)->get('http://amanah.test/admin/health')->assertOk()
            ->assertSee('ErrorException: Undefined index')->assertSee('AMANAH-1')->assertSee('7 times')
            ->assertSee('https://amanah-s0.sentry.io/issues/1/', false)->assertDontSee('evil.example');

        Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer test-token')
            && str_contains($request->url(), 'query=is%3Aunresolved'));
    });

    it('says Sentry could not be reached when the API fails, and the page still opens', function () {
        sentryApi();
        Http::fake(['*' => Http::response(['detail' => 'Invalid token'], 401)]);

        $this->actingAs($this->admin)->get('http://amanah.test/admin/health')->assertOk()
            ->assertSee('Sentry could not be reached');
    });
});
