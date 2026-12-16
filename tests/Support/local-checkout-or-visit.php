<?php

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Support\LocalDatabase;

// CLI fixture for ConcurrencyTest. Signed-in synthetic users only, no network.
if (PHP_SAPI !== 'cli' || getenv('APP_ENV') !== 'testing') {
    exit(1);
}
require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
LocalDatabase::verify($app);
$payload = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
[$client, $id, $path, $params] = $payload;
if (! $app->environment('testing') || $app->configurationIsCached() || config('mail.default') !== 'array'
    || DB::connection()->getDatabaseName() !== getenv('DB_DATABASE')
    || (! in_array($path, ['/checkout', '/desk/counter', '/book', '/desk/shifts', '/desk/payments'], true)
        && ! preg_match('~^/orders/[0-9]+/proof$~D', $path))) {
    exit(1);
}
DB::select("SELECT set_config('application_name', ?, false)", [$client]);
DB::statement("SET lock_timeout = '20s'");
Queue::fake();
CarbonImmutable::setTestNow('2027-02-01 04:00 UTC');
Carbon::setTestNow('2027-02-01 04:00 UTC');
$request = Request::create($path, 'POST', $params, server: ['HTTP_ACCEPT' => 'application/json']);
if (isset($payload[4])) {
    $request->headers->set('X-Butik-Currency', $payload[4]);
}
$app->instance('request', $request);
Auth::setUser(User::findOrFail($id));
$response = $kernel->handle($request);
$errors = $response->getStatusCode() === 422 ? json_decode($response->getContent(), true)['errors'] : [];
echo json_encode([$response->getStatusCode(), array_keys($errors)], JSON_THROW_ON_ERROR);
$kernel->terminate($request, $response);
