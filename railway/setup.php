<?php
// Database steps for the Railway entrypoint, run as www-data.
//   check    -> 0 connected (prints "installed VERSION", "empty", "partial" or "foreign"),
//               2 credentials or database refused, 3 unreachable
//   settings -> 4 when a first-install variable isn't one InvoiceShelf knows
//   install  -> tables, countries and currencies, then the administrator and first company
//   upgrade  -> runs the migrations a new image brought
//   password -> gives the first administrator ADMIN_PASSWORD when that variable has changed
$env = fn (string $k): string => (string) getenv($k);
$fail = function (string $m, int $code = 1): never { echo $m, "\n"; exit($code); };
$step = $argv[1] ?? '';
$app = '/var/www/html';

if ($step === 'check') {
    try {
        $db = new PDO("pgsql:host={$env('DB_HOST')};port={$env('DB_PORT')};dbname={$env('DB_DATABASE')};connect_timeout=5",
            $env('DB_USERNAME'), $env('DB_PASSWORD'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $tables = $db->query("select tablename from pg_tables where schemaname = 'public'")->fetchAll(PDO::FETCH_COLUMN);
        if (! $tables) $fail('empty', 0);
        if (! in_array('migrations', $tables, true)) $fail('foreign', 0);
        $setting = function (string $name) use ($db, $tables): string {
            if (! in_array('settings', $tables, true)) return '';
            $q = $db->prepare('select value from settings where option = ?');
            $q->execute([$name]);
            return (string) $q->fetchColumn();
        };
        // The install writes this last, so without it nobody has ever been able to sign in.
        if ($setting('profile_complete') === 'COMPLETED') $fail('installed '.($setting('version') ?: '0'), 0);
        $used = 0;
        foreach (['customers', 'invoices', 'items', 'expenses'] as $t) {
            if (in_array($t, $tables, true)) $used += (int) $db->query("select count(*) from \"$t\"")->fetchColumn();
        }
        $fail($used || ! preg_grep('/^(users|currencies|migrations|companies|settings)$/', $tables) ? 'foreign' : 'partial', 0);
    } catch (PDOException $e) {
        $m = trim(preg_replace('/^SQLSTATE\[\w+\] (\[\d+\] )?/', '', $e->getMessage()));
        // Only the server itself says these; anything else can pass by itself.
        $fail($m, preg_match('/password authentication failed|role ".*" does not exist|database ".*" does not exist|no pg_hba\.conf entry|permission denied/', $m) ? 2 : 3);
    }
}

require "$app/vendor/autoload.php";
$laravel = require "$app/bootstrap/app.php";
$laravel->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Facades\Hashids;
use App\Models\Company;
use App\Models\CompanySetting;
use App\Models\Setting;
use App\Models\User;
use App\Space\InstallUtils;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Silber\Bouncer\BouncerFacade;

$applied = "$app/storage/app/.railway-admin.json";
$remember = function (int $id) use ($applied, $env): void {
    file_put_contents("$applied.new", json_encode(['user' => $id, 'password' => password_hash($env('ADMIN_PASSWORD'), PASSWORD_DEFAULT)]));
    chmod("$applied.new", 0600);
    rename("$applied.new", $applied);
};
$artisan = function (string $command, array $options = []) use ($fail): void {
    if (Artisan::call($command, $options + ['--force' => true]) !== 0) $fail(trim(Artisan::output()) ?: "$command failed");
};

try {
    switch ($step) {
    case 'settings':
        // The list the install loads; read from the seeder's file, since there are no tables yet.
        preg_match_all("/'code' => '([A-Z]{3})'/", file_get_contents("$app/database/seeders/CurrenciesTableSeeder.php"), $m);
        if (! in_array($env('DEFAULT_CURRENCY'), $m[1], true)) {
            $fail("DEFAULT_CURRENCY|InvoiceShelf doesn't know this currency. Use a three-letter code such as EUR, GBP or PLN", 4);
        }
        if (! in_array($env('DEFAULT_LANGUAGE'), array_column(config('invoiceshelf.languages'), 'code'), true)) {
            $fail('DEFAULT_LANGUAGE|InvoiceShelf has these languages: '.implode(', ', array_column(config('invoiceshelf.languages'), 'code')), 4);
        }
        if (! in_array($env('DEFAULT_TIME_ZONE'), DateTimeZone::listIdentifiers(), true)) {
            $fail('DEFAULT_TIME_ZONE|Use a name such as Europe/Paris', 4);
        }
        exit(0);

    case 'install':
        // migrate:fresh also clears what an install that was cut off left behind; the
        // entrypoint only gets here when nobody can have used the database.
        $artisan('migrate:fresh');
        $artisan('db:seed', ['--class' => 'Database\Seeders\CurrenciesTableSeeder']);
        $artisan('db:seed', ['--class' => 'Database\Seeders\CountriesTableSeeder']);
        // What upstream's UsersTableSeeder and setup pages do, with this deploy's own values.
        DB::transaction(function () use ($env, $remember): void {
            $user = User::create([
                'email' => $env('ADMIN_EMAIL'),
                'name' => $env('ADMIN_NAME'),
                'role' => 'super admin',
                'password' => $env('ADMIN_PASSWORD'),
            ]);
            $company = Company::create([
                'name' => $env('COMPANY_NAME'),
                'owner_id' => $user->id,
                'slug' => Str::slug($env('COMPANY_NAME')) ?: 'company',
            ]);
            $company->unique_hash = Hashids::connection(Company::class)->encode($company->id);
            $company->save();
            $company->setupDefaultData();
            // Without an address the company's name is missing from its invoices.
            $company->address()->create([]);
            $user->companies()->attach($company->id);
            BouncerFacade::scope()->to($company->id);
            $user->assign('super admin');
            CompanySetting::setSettings([
                'currency' => DB::table('currencies')->where('code', $env('DEFAULT_CURRENCY'))->value('id'),
                'time_zone' => $env('DEFAULT_TIME_ZONE'),
                'language' => $env('DEFAULT_LANGUAGE'),
                'notification_email' => $env('ADMIN_EMAIL'),
            ], $company->id);
            $user->setSettings(['language' => $env('DEFAULT_LANGUAGE')]);
            Setting::setSetting('profile_language', $env('DEFAULT_LANGUAGE'));
            InstallUtils::setCurrentVersion();
            $remember($user->id);
            Setting::setSetting('profile_complete', 'COMPLETED');
        });
        exit(0);

    case 'upgrade':
        $artisan('migrate');
        InstallUtils::setCurrentVersion();
        exit(0);

    case 'password':
        $known = is_file($applied) ? json_decode(file_get_contents($applied), true) : null;
        if (! $known) {
            // A new volume or a restored database: only a later change of the variable counts.
            $first = User::where('role', 'super admin')->orderBy('id')->first();
            if ($first) $remember($first->id);
            exit(0);
        }
        if (password_verify($env('ADMIN_PASSWORD'), $known['password'])) exit(0);
        $user = User::find($known['user']);
        if (! $user) $fail('ADMIN_PASSWORD changed, but the first administrator no longer exists: nothing was reset', 0);
        $user->password = $env('ADMIN_PASSWORD');
        $user->setRememberToken(Str::random(60));
        $user->save();
        $remember($user->id);
        $fail("ADMIN_PASSWORD changed: $user->email has the new password", 0);
    }
} catch (Throwable $e) {
    $fail(get_class($e).': '.$e->getMessage());
}
$fail('unknown step');
