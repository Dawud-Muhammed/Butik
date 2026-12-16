<?php

namespace App\Http;

use App\Services\Settings;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

final class ErrorResponse
{
    /** Keep framework redirects and validation bags. Never send exception text or debug pages to a browser. */
    public static function render(Throwable $error, Request $request): ?Response
    {
        if ($error instanceof AuthenticationException || $error instanceof ValidationException || $error instanceof HttpResponseException) {
            return null;
        }

        $status = $error instanceof HttpExceptionInterface ? $error->getStatusCode() : 500;
        $headers = $error instanceof HttpExceptionInterface ? $error->getHeaders() : [];
        $headers['Cache-Control'] = 'private, no-store';
        $headers['X-Robots-Tag'] = 'noindex, nofollow, noarchive';
        [$heading, $message] = match ($status) {
            401, 419 => ['Session expired', 'Sign in again before continuing.'],
            403 => ['Access restricted', 'Check your account and the selected branch. Contact the shop administrator if you need access.'],
            404 => ['Page not found', 'Check the address or browse the current collection.'],
            405 => ['Action unavailable', 'Return to the previous page and try the available actions.'],
            409 => ['The record has changed', 'Reopen the record to review the latest information.'],
            410 => ['Link expired', 'Request a new link from the shop.'],
            413 => ['Upload too large', 'Choose a smaller file or upload fewer images at once.'],
            422 => ['Check the information', 'Review the form and try again.'],
            429 => ['Too many attempts', 'Please wait a moment before trying again.'],
            default => ['Temporarily unavailable', 'Please try again later. If you were submitting a payment or order, check its status first.'],
        };
        if ($request->expectsJson() && ! $request->headers->has('X-Inertia')) {
            return response()->json(['message' => $heading.'. '.$message], $status, $headers);
        }

        $staff = $request->is('desk', 'desk/*', 'staff/*');
        $target = in_array($status, [401, 419]) ? ($staff ? '/staff/login' : '/login') : ($staff ? '/desk' : '/');
        $label = in_array($status, [401, 419]) ? 'Sign in' : ($staff ? 'Staff workspace' : 'Back to shop');
        $data = compact('status', 'heading', 'message', 'target', 'label');
        $brand = null;
        if ($status < 500) {
            try {
                if ($request->headers->has('X-Inertia') && Inertia::getShared('brand')) {
                    $response = Inertia::render('Missing', $data + ['seo' => null])->toResponse($request);
                    $response->headers->add($headers);

                    return $response->setStatusCode($status);
                }
                if (Settings::active()) {
                    $brand = Settings::publicData();
                }
            } catch (Throwable) {
                // An error screen must work during first setup or a database outage.
            }
        }

        return response()->view('problem', $data + ['brand' => $brand], $status, $headers);
    }
}
