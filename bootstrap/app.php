<?php

use App\Http\ErrorResponse;
use App\Http\Middleware\CheckAccount;
use App\Http\Middleware\CheckSetup;
use App\Http\Middleware\DiscoverPage;
use App\Http\Middleware\DiscoveryHeaders;
use App\Http\Middleware\InertiaProps;
use App\Http\Middleware\RequireDesk;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(web: __DIR__.'/../routes/web.php', commands: __DIR__.'/../routes/console.php', health: '/up')
    ->withMiddleware(function (Middleware $middleware): void {
        if (getenv('APP_ENV') === 'demo') {
            $middleware->trustProxies(at: '*', headers: Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO);
        }
        $middleware->append(DiscoveryHeaders::class);
        $middleware->web(append: [CheckAccount::class, CheckSetup::class, InertiaProps::class, DiscoverPage::class]);
        $middleware->alias(['desk' => RequireDesk::class]);
        $middleware->redirectGuestsTo(fn (Request $r) => $r->is('desk', 'desk/*') ? '/staff/login' : '/login');
        $middleware->redirectUsersTo(fn (Request $r) => $r->user()?->kind === 'customer' ? '/account' : '/desk');
    })->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(fn (Throwable $error, Request $request) => ErrorResponse::render($error, $request));
        $exceptions->respond(function ($response) {
            if ($response->getStatusCode() === 419 && request()->header('X-Inertia')) {
                return redirect(request()->is('staff/*', 'desk/*') ? '/staff/login' : '/login')->with('error', 'Session expired. Please sign in and try again.');
            }

            return $response;
        });
    })->create();
