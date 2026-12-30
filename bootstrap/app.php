<?php

use App\Http\Middleware\AuditTenantActivity;
use App\Http\Middleware\EnsureActiveSubscription;
use App\Http\Middleware\EnsurePlatformAdmin;
use App\Http\Middleware\EnsureTenantMembership;
use App\Http\Middleware\EnsureTenantOwner;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Trust forwarded headers only from loopback/private proxies
        // (Cloudflare Tunnel, same-host Nginx, private load balancers) so
        // asset and form URLs use the visitor's HTTPS scheme instead of
        // the plain HTTP scheme seen at the origin. Direct public clients
        // cannot spoof X-Forwarded-* headers.
        $middleware->trustProxies(
            at: '127.0.0.1,::1,10.0.0.0/8,172.16.0.0/12,192.168.0.0/16',
            headers: Request::HEADER_X_FORWARDED_FOR
                | Request::HEADER_X_FORWARDED_HOST
                | Request::HEADER_X_FORWARDED_PORT
                | Request::HEADER_X_FORWARDED_PROTO,
        );
        $middleware->append(SecurityHeaders::class);
        $middleware->validateCsrfTokens(except: ['webhooks/midtrans']);
        $middleware->alias([
            'tenant.member' => EnsureTenantMembership::class,
            'tenant.owner' => EnsureTenantOwner::class,
            'subscription.active' => EnsureActiveSubscription::class,
            'audit.tenant' => AuditTenantActivity::class,
            'platform.admin' => EnsurePlatformAdmin::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
