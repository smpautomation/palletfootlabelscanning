<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;

class AdminIpOnly
{
    public function handle(Request $request, Closure $next)
    {
        abort_unless(self::allows($request), 403, 'This computer is not allowed to open the admin page.');

        return $next($request);
    }

    public static function allows(Request $request): bool
    {
        return IpUtils::checkIp((string) $request->ip(), config('scanning.admin_ips'));
    }
}
