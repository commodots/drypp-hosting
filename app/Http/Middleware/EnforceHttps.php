<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnforceHttps
{
    public function handle(Request $request, Closure $next): Response
    {
        if (config('app.force_https') && ! $request->isSecure()) {
            $httpsBaseUrl = preg_replace('/^http:/i', 'https:', (string) config('app.url'));

            return redirect()->to(rtrim($httpsBaseUrl, '/').$request->getRequestUri(), 301);
        }

        return $next($request);
    }
}
