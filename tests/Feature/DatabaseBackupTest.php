<?php

use App\Models\User;
use App\Support\Media\RetainingFileRemover;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

use function Pest\Laravel\artisan;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('backups');
    Storage::fake('s3');
    Storage::fake('public');
});

function backupMedia(string $disk = 's3', string $fileName = 'photo.jpg'): Media
{
    return Media::query()->create([
        'model_type' => 'App\\Models\\Invoice',
        'model_id' => (string) Str::uuid(),
        'uuid' => (string) Str::uuid(),
        'collection_name' => 'default',
        'name' => 'photo',
        'file_name' => $fileName,
        'mime_type' => 'image/jpeg',
        'disk' => $disk,
        'conversions_disk' => $disk,
        'size' => 5,
        'manipulations' => [],
        'custom_properties' => [],
        'generated_conversions' => [],
        'responsive_images' => [],
    ]);
}

function useMysqlBackupConfig(): void
{
    config([
        'backup.connection' => 'mysql',
        'database.connections.mysql.driver' => 'mysql',
        'database.connections.mysql.database' => 'rentals',
        'database.connections.mysql.host' => '127.0.0.1',
        'database.connections.mysql.port' => '3306',
        'database.connections.mysql.username' => 'root',
        'database.connections.mysql.password' => 'secret',
        'filesystems.disks.backups.bucket' => 'car-rental-backups',
    ]);
}

test('database backup is scheduled daily at 02:00 UTC', function () {
    $event = collect(app(Schedule::class)->events())
        ->first(fn ($event) => str_contains((string) $event->command, 'backup:database'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('0 2 * * *');
});

test('backup command stores a gzipped dump and prunes old backups and retained media', function () {
    useMysqlBackupConfig();
    $this->travelTo('2026-12-03 02:00:00');
    Process::fake([
        '*' => Process::result(output: 'CREATE TABLE backups (id int);'),
    ]);

    $oldName = 'car-rental-2026-10-01-020000.sql.gz';
    Storage::disk('backups')->put($oldName, gzencode('old'));
    touch(Storage::disk('backups')->path($oldName), now()->subDays(40)->getTimestamp());

    $media = backupMedia();
    $retained = 'media-retention/'.$media->getKey().'/photo.jpg';
    Storage::disk('s3')->put($retained, 'old-file');
    touch(Storage::disk('s3')->path($retained), now()->subDays(40)->getTimestamp());

    artisan('backup:database')->assertSuccessful();

    $created = 'car-rental-2026-12-03-020000.sql.gz';
    Storage::disk('backups')->assertExists($created);
    Storage::disk('backups')->assertMissing($oldName);
    Storage::disk('s3')->assertMissing($retained);
    expect(trim(gzdecode(Storage::disk('backups')->get($created))))->toBe('CREATE TABLE backups (id int);');
    Process::assertRan(function ($process): bool {
        $command = is_array($process->command) ? implode(' ', $process->command) : (string) $process->command;

        return str_contains($command, 'mysqldump')
            && str_contains($command, '--single-transaction')
            && str_contains($command, '--no-tablespaces');
    });
});

test('backup command refuses a non-mysql connection', function () {
    Process::fake();

    artisan('backup:database')->assertFailed();

    Process::assertNothingRan();
});

test('replaced media is copied to retention before the live file is deleted', function () {
    $media = backupMedia('public');
    Storage::disk('public')->put($media->getKey().'/photo.jpg', 'jpeg-bytes');

    app(RetainingFileRemover::class)->removeAllFiles($media);

    Storage::disk('s3')->assertExists('media-retention/'.$media->getKey().'/photo.jpg');
    expect(Storage::disk('s3')->get('media-retention/'.$media->getKey().'/photo.jpg'))->toBe('jpeg-bytes');
    Storage::disk('public')->assertMissing($media->getKey().'/photo.jpg');
});

test('move media command copies local files to s3 and keeps the local copy', function () {
    $media = backupMedia('public');
    Storage::disk('public')->put($media->getKey().'/photo.jpg', 'jpeg-bytes');

    artisan('media:move-to-s3')->assertSuccessful();

    $media->refresh();
    expect($media->disk)->toBe('s3')
        ->and($media->conversions_disk)->toBe('s3');
    Storage::disk('s3')->assertExists($media->getKey().'/photo.jpg');
    Storage::disk('public')->assertExists($media->getKey().'/photo.jpg');
});

test('guests and users cannot manage backups', function () {
    getJson('/api/v1/backups')->assertUnauthorized();

    Sanctum::actingAs(User::factory()->create());

    getJson('/api/v1/backups')->assertForbidden();
    postJson('/api/v1/backups')->assertForbidden();
    postJson('/api/v1/backups/car-rental-2026-12-03-020000.sql.gz/restore', [
        'confirm' => 'RESTORE',
    ])->assertForbidden();
});

test('admins can list only dump files and download one', function () {
    Sanctum::actingAs(User::factory()->admin()->create());
    $filename = 'car-rental-2026-12-03-020000.sql.gz';
    Storage::disk('backups')->put($filename, gzencode('SELECT 1;'));
    Storage::disk('backups')->put('notes.txt', 'ignore');

    getJson('/api/v1/backups')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.filename', $filename);

    $response = get('/api/v1/backups/'.$filename);

    $response->assertOk();
    expect($response->headers->get('content-disposition'))->toContain($filename)
        ->and(gzdecode($response->streamedContent()))->toBe('SELECT 1;');
});

test('owners can create a database-only backup without pruning retained media', function () {
    useMysqlBackupConfig();
    $this->travelTo('2026-12-03 02:00:00');
    Process::fake([
        '*' => Process::result(output: 'SELECT 1;'),
    ]);
    Sanctum::actingAs(User::factory()->owner()->create());
    $media = backupMedia();
    $retained = 'media-retention/'.$media->getKey().'/photo.jpg';
    Storage::disk('s3')->put($retained, 'keep-me');
    touch(Storage::disk('s3')->path($retained), now()->subDays(40)->getTimestamp());

    postJson('/api/v1/backups')
        ->assertCreated()
        ->assertJsonPath('data.filename', 'car-rental-2026-12-03-020000.sql.gz');

    Storage::disk('s3')->assertExists($retained);
});

test('a backup requires the backup bucket', function () {
    useMysqlBackupConfig();
    config(['filesystems.disks.backups.bucket' => null]);
    Process::fake([
        '*' => Process::result(output: 'SELECT 1;'),
    ]);
    Sanctum::actingAs(User::factory()->owner()->create());

    postJson('/api/v1/backups')
        ->assertStatus(500)
        ->assertJsonPath('errors.0.detail', 'Set AWS_BACKUP_BUCKET before creating a database backup.');

    Process::assertNothingRan();
});

test('restore requires confirmation and then imports the dump and missing media', function () {
    useMysqlBackupConfig();
    Process::fake([
        '*' => Process::result(),
    ]);
    Sanctum::actingAs(User::factory()->owner()->create());
    $filename = 'car-rental-2026-12-03-020000.sql.gz';
    Storage::disk('backups')->put($filename, gzencode('SELECT 1;'));
    $media = backupMedia();
    Storage::disk('s3')->put('media-retention/'.$media->getKey().'/photo.jpg', 'restored-bytes');

    postJson('/api/v1/backups/'.$filename.'/restore', [])
        ->assertUnprocessable();

    postJson('/api/v1/backups/'.$filename.'/restore', [
        'confirm' => 'RESTORE',
    ])
        ->assertOk()
        ->assertJsonPath('data.restored_files', 1);

    Storage::disk('s3')->assertExists($media->getKey().'/photo.jpg');
    expect(Storage::disk('s3')->get($media->getKey().'/photo.jpg'))->toBe('restored-bytes');
    Process::assertRan(function ($process): bool {
        $command = is_array($process->command) ? implode(' ', $process->command) : (string) $process->command;

        return str_contains($command, 'mysql ');
    });
});

test('unknown backup names are not found', function () {
    Sanctum::actingAs(User::factory()->admin()->create());

    getJson('/api/v1/backups/not-a-backup.sql')->assertNotFound();
    getJson('/api/v1/backups/car-rental-2026-12-03-020000.sql.gz')->assertNotFound();
});

/**
 * @param  array<string, string>  $environment
 * @return array<string, array<string, mixed>>
 */
function filesystemDisksWithEnvironment(array $environment): array
{
    $keys = ['AWS_BACKUP_REGION', 'AWS_DEFAULT_REGION'];
    $original = array_combine($keys, array_map(fn (string $key) => getenv($key), $keys));

    foreach ($keys as $key) {
        putenv(isset($environment[$key]) ? "{$key}={$environment[$key]}" : $key);
        unset($_ENV[$key], $_SERVER[$key]);
    }

    try {
        return (require config_path('filesystems.php'))['disks'];
    } finally {
        foreach ($original as $key => $value) {
            putenv($value === false ? $key : "{$key}={$value}");
        }
    }
}

test('the backup disk uses its own region while the media disk keeps the default', function () {
    $disks = filesystemDisksWithEnvironment([
        'AWS_DEFAULT_REGION' => 'us-east-1',
        'AWS_BACKUP_REGION' => 'ap-southeast-1',
    ]);

    expect($disks['backups']['region'])->toBe('ap-southeast-1')
        ->and($disks['s3']['region'])->toBe('us-east-1');
});

test('the backup disk falls back to the default region', function () {
    $disks = filesystemDisksWithEnvironment(['AWS_DEFAULT_REGION' => 'us-east-1']);

    expect($disks['backups']['region'])->toBe('us-east-1');
});
