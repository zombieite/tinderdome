<?php

declare(strict_types=1);

namespace YaaRegression;

use App\Appearance;
use App\User;
use App\Util;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Laravel\Ui\UiServiceProvider;

abstract class SiteTestCase extends TestCase
{
    public function createApplication(): Application
    {
        $app = Application::configure(basePath: getenv('YAA_TEST_ROOT'))
            ->withProviders([UiServiceProvider::class, \App\Providers\AppServiceProvider::class], false)
            ->withRouting(web: dirname(__DIR__).'/routes/web.php')
            ->withMiddleware()
            ->withExceptions()
            ->create();
        $app->useAppPath(dirname(__DIR__).'/app');
        $app->useStoragePath(getenv('YAA_TEST_ROOT').'/storage');
        // Do not read or inherit the live application's .env, config, or database connection.
        $app->afterBootstrapping(LoadConfiguration::class, function (Application $app): void {
            $app['config']->set([
                'app.env' => 'testing',
                'app.debug' => true,
                'app.url' => 'http://localhost',
                'app.key' => 'base64:'.base64_encode(random_bytes(32)),
                'database.default' => 'mysql',
                'database.connections' => ['mysql' => [
                    'driver' => 'mysql',
                    'host' => '127.0.0.1',
                    'port' => (int) getenv('YAA_TEST_PORT'),
                    'database' => 'tinderdome',
                    'username' => 'yaa_regression',
                    'password' => getenv('YAA_TEST_PASSWORD'),
                    'charset' => 'utf8mb4',
                    'collation' => 'utf8mb4_unicode_ci',
                    'timezone' => '+00:00',
                    'strict' => true,
                ]],
                'auth.providers.users.model' => User::class,
                'session.driver' => 'array',
                'cache.default' => 'array',
                'mail.default' => 'array',
                'queue.default' => 'sync',
                'hashing.bcrypt.rounds' => 4,
                'logging.default' => 'errorlog',
                'logging.channels.errorlog.level' => 'critical',
                'view.paths' => [dirname(__DIR__).'/resources/views'],
                'view.compiled' => storage_path('framework/views'),
            ]);
        });
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::table('regression_guard')->value('token') !== getenv('YAA_TEST_PASSWORD')) {
            throw new \RuntimeException('Refusing to write fixtures outside the disposable database.');
        }
        DB::beginTransaction();
    }

    protected function tearDown(): void
    {
        if ($this->app && DB::transactionLevel() > 0) {
            DB::rollBack(0);
        }
        foreach (glob(getenv('YAA_TEST_ROOT').'/profile-photos/image-*.jpg') ?: [] as $photo) {
            unlink($photo);
        }
        parent::tearDown();
    }

    // Legacy controllers read PHP globals. Populate them as a real web request would.
    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        $previous = [$_GET, $_POST, $_FILES];
        parse_str(parse_url($uri, PHP_URL_QUERY) ?? '', $_GET);
        $_POST = strtoupper($method) === 'POST' ? $parameters : [];
        $_FILES = [];
        foreach ($files as $key => $file) {
            $_FILES[$key] = ['tmp_name' => $file->getPathname(), 'size' => $file->getSize(), 'error' => $file->getError()];
        }
        try {
            return parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
        } finally {
            [$_GET, $_POST, $_FILES] = $previous;
        }
    }

    protected function user(array $attributes = []): User
    {
        $id = DB::table('users')->insertGetId($attributes + [
            'name' => 'Fixture '.bin2hex(random_bytes(4)),
            'email' => bin2hex(random_bytes(8)).'@example.invalid',
            'password' => bcrypt('fixture-password'),
            'number_photos' => 1,
            'ip' => '127.0.0.1',
            'random_ok' => 1,
            'score' => 1,
            'gender' => '',
            'gender_of_match' => '',
            'gender_of_match_2' => '',
            'description' => '',
            'how_to_find_me' => '',
            'title_index' => 0,
        ]);

        return User::findOrFail($attributes['id'] ?? $id);
    }

    protected function owner(): User
    {
        return $this->user(['id' => Util::SITE_OWNER_USER_ID, 'name' => 'Firebird']);
    }

    protected function signIn(User $user): static
    {
        return $this->actingAs($user)->withSession(['last_active_time' => time()]);
    }

    protected function signOut(): void
    {
        Auth::forgetGuards();
        $this->app['session']->flush();
    }

    protected function event(array $attributes = []): int
    {
        return DB::table('event')->insertGetId($attributes + [
            'event_class' => 'wasteland',
            'event_name' => 'Fixture Mission',
            'event_date' => now()->addDays(3)->toDateString(),
            'bounty_hunt' => 0,
            'created_by' => Util::SITE_OWNER_USER_ID,
        ], 'event_id');
    }

    protected function attend(User $user, int $event, ?User $target = null, ?int $replacement = null): void
    {
        DB::table('attending')->insert([
            'user_id' => $user->id, 'event_id' => $event,
            'user_id_of_match' => $target?->id, 'rematch_eligible' => $replacement,
        ]);
    }

    protected function attendance(User $user, int $event): ?object
    {
        return DB::table('attending')->where('user_id', $user->id)->where('event_id', $event)->first();
    }

    protected function fillEvent(int $event, int $count): void
    {
        for ($i = 0; $i < $count; $i++) {
            $this->attend($this->user(), $event);
        }
    }

    protected function choice(User $chooser, User $chosen, int $value, ?string $updated = null): void
    {
        DB::table('choose')->insert([
            'chooser_id' => $chooser->id, 'chosen_id' => $chosen->id,
            'choice' => $value, 'updated_at' => $updated ?? now(),
        ]);
    }

    protected function themedProfile(User $user, Appearance $appearance, array $attributes = []): void
    {
        DB::table('event_profiles')->insert($attributes + [
            'user_id' => $user->id, 'event_class' => $appearance->value,
            'name' => 'Themed '.$user->name, 'description' => '',
            'how_to_find_me' => '', 'number_photos' => 0,
        ]);
    }

    protected function photo(User $user, ?Appearance $appearance = null, int $slot = 1): string
    {
        $file = Util::profile_photo_path($user->id, $slot, $appearance);
        imagejpeg(imagecreatetruecolor(20, 30), $file);

        return $file;
    }
}
