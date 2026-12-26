<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

final class SecurityHeaders
{
    public function handle(Request $request, Closure $next): mixed
    {
        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('Content-Security-Policy', "default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; base-uri 'none'; form-action 'self'; frame-ancestors 'none'");
        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000');
        }

        if (app()->environment('testing') && $response->getStatusCode()<400) {
            if ($changed=$request->attributes->get('li.changed')) $response->headers->set('X-LI-Changed',$changed);
            if ($request->is('patient') && $request->hasSession()) {
                $who=$request->session()->get('app25');
                $response->headers->set('X-LI-Channel',$who?\App\Services\MobileSignal::channel($who):'signed-out');
            }
        }
        return $response;
    }
}
