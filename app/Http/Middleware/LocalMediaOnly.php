<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class LocalMediaOnly
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(app()->environment('local', 'testing'), 404);
        // Deliberately use the transport peer, not forwarded IP headers.
        abort_unless(in_array($request->server('REMOTE_ADDR'), ['127.0.0.1', '::1', '::ffff:127.0.0.1'], true), 403);
        abort_unless(in_array(strtolower($request->getHost()), ['localhost', '127.0.0.1', '::1', '[::1]'], true), 403);

        return $next($request);
    }
}
