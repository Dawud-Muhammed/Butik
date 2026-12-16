<?php

// Invoked by tests/recovery.sh in an isolated cluster with synthetic data only.
use App\Models\User;
use App\Services\Measurements;
use App\Services\Money;
use App\Services\Sales;
use App\Services\Settlement;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\LocalDatabase;

require 'vendor/autoload.php';

function checkRecovery(bool $ok, string $message): void
{
    if (! $ok) {
        throw new RuntimeException($message);
    }
}

function recoveryCommand(string $name, array $options = []): void
{
    checkRecovery(Artisan::call($name, $options + ['--no-interaction' => true]) === 0, "$name failed.");
}

function recordOverpayment(string $png): void
{
    $order = DB::table('orders')->whereColumn('paid', '<', 'total')->lockForUpdate()->sole();
    $amount = Money::major($order->total - $order->paid + 100, Sales::terms($order));
    $proof = fn () => ['proof' => UploadedFile::fake()->createWithContent('sample.png', $png)];
    Auth::setUser(User::findOrFail($order->user_id));
    Settlement::submit(Request::create('/', 'POST', [
        'account_id' => Settlement::accountRows($order)->first()->id,
        'amount' => $amount, 'reference' => 'DEMO-RECOVERY',
        'paid_on' => now(Sales::terms($order)['timezone'])->toDateString(),
    ], [], $proof()), $order);

    Auth::setUser(User::where('kind', 'owner')->firstOrFail());
    session(['branch_id' => $order->branch_id]);
    $fields = ['payment_id' => DB::table('payments')->where('reference', 'DEMO-RECOVERY')->sole()->id, 'verified' => 1];
    Settlement::review(Request::create('/', 'POST', $fields + ['amount' => $amount, 'review' => 'Synthetic excess.']), $order, 'approve');
    Settlement::reconcile(Request::create('/', 'POST', $fields + ['reference' => 'DEMO-RETURN'], [], $proof()), $order);
}

function recoveryManifest(string $path, string $png): void
{
    foreach (['orders' => 2, 'payments' => 4, 'measurement_sets' => 2, 'showroom_looks' => 9] as $table => $count) {
        checkRecovery(DB::table($table)->count() === $count, "Incorrect count for $table.");
    }
    foreach (DB::table('measurement_sets')->get() as $row) {
        checkRecovery((bool) Measurements::read($row), 'Missing encrypted measurements.');
    }
    $payment = DB::table('payments')->where('reference', 'DEMO-RECOVERY')->sole();
    $return = DB::table('payment_reconciliations')->where('payment_id', $payment->id)->sole();
    checkRecovery($payment->excess === 100 && $return->reference === 'DEMORETURN', 'Reconciliation is missing.');
    foreach ([$payment, $return] as $row) {
        $encrypted = Storage::disk('local')->get($row->evidence);
        checkRecovery(Crypt::decryptString($encrypted) === $png, 'Proof did not decrypt correctly.');
    }
    $documents = DB::table('issued_documents')->where('order_id', $payment->order_id)->pluck('kind');
    checkRecovery($documents->contains('Payment receipt') && $documents->contains('Overpayment return'), 'Missing issued documents.');
    foreach (['issued_documents', 'payment_reconciliations'] as $table) {
        try {
            DB::table($table)->update(['created_at' => now()]);
            throw new RuntimeException("Missing history protection for $table.");
        } catch (QueryException $e) {
            checkRecovery($e->getCode() === '23514', "Unexpected constraint on $table.");
        }
    }

    $tables = DB::table('pg_tables')->where('schemaname', 'public')->orderBy('tablename')->pluck('tablename');
    $manifest = [];
    foreach ($tables as $name) {
        $table = DB::connection()->getQueryGrammar()->wrapTable($name);
        $manifest[$name] = DB::scalar("SELECT md5(string_agg(t::text, E'\\n' ORDER BY t::text)) FROM $table t");
    }
    $manifest['foreign_keys'] = DB::scalar("SELECT count(*) FROM pg_constraint WHERE contype = 'f' AND connamespace = 'public'::regnamespace AND convalidated");
    $manifest['triggers'] = DB::scalar("SELECT count(*) FROM pg_trigger WHERE NOT tgisinternal AND tgenabled = 'O'");
    checkRecovery(file_put_contents($path, json_encode($manifest, JSON_THROW_ON_ERROR)) !== false, 'Unable to save manifest.');
    echo $tables->count()." tables, {$manifest['foreign_keys']} validated foreign keys, {$manifest['triggers']} enabled user triggers.\n";
}

try {
    [, $side, $action] = $argv;
    $scratch = getenv('PGHOST');
    checkRecovery((bool) preg_match('~^/tmp/butik-restore\.[a-zA-Z0-9]{8}$~D', $scratch)
        && in_array("$side/$action", ['source/seed', 'source/reset', 'target/empty', 'target/verify'], true), 'Use tests/recovery.sh.');
    $path = "$scratch/$side";
    if ($action !== 'empty') {
        putenv('APP_KEY='.file_get_contents("$path/key"));
        $_ENV['APP_KEY'] = $_SERVER['APP_KEY'] = getenv('APP_KEY');
    }
    $app = require 'bootstrap/app.php';
    $app->useEnvironmentPath($scratch)->useStoragePath($path);
    $app->make(Kernel::class)->bootstrap();
    LocalDatabase::verify($app);
    $db = DB::selectOne("SELECT current_database() AS name, current_setting('data_directory') AS directory,
        current_setting('listen_addresses') AS listen, current_setting('port') AS port, current_user AS role");
    checkRecovery($db->name === "butik_test_restore_$side" && $db->directory === "$scratch/data" && $db->listen === ''
        && $db->role === 'butik' && $db->port === '55442' && config('mail.default') === 'array'
        && config('queue.default') === 'database' && config('filesystems.disks.local.root') === "$path/app/private", 'Isolation check failed.');

    $tables = fn () => DB::table('pg_tables')->where('schemaname', 'public')->pluck('tablename')->all();
    if (in_array($action, ['seed', 'empty'], true)) {
        checkRecovery(! $tables(), 'Expected a new, empty database.');
    }
    if ($action === 'empty') {
        exit(0);
    }
    if ($action === 'reset') {
        recoveryCommand('migrate:reset');
        checkRecovery($tables() === ['migrations'] && ! DB::table('migrations')->exists(), 'Rollback left tables or migration entries.');
        echo "Full migration rollback passed.\n";
        exit(0);
    }
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aNxoAAAAASUVORK5CYII=');
    if ($action === 'seed') {
        recoveryCommand('migrate', ['--seed' => true]);
        recoveryCommand('db:seed');
        DB::transaction(fn () => recordOverpayment($png));
    }
    recoveryManifest("$path/manifest", $png);
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage()."\n");
    exit(1);
}
