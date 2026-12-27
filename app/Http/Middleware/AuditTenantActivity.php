<?php

namespace App\Http\Middleware;

use App\Models\AuditLog;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class AuditTenantActivity
{
    public function handle(Request $request, \Closure $next): Response
    {
        $response = $next($request);

        if (! in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            return $response;
        }

        $tenant = $request->attributes->get('currentTenant') ?? $request->route('tenant');
        $actor = $request->user();

        if (! $tenant instanceof Tenant || ! $actor) {
            return $response;
        }

        try {
            $parameters = collect($request->route()?->parameters() ?? [])
                ->reject(fn ($value, string $key): bool => $key === 'tenant')
                ->map(function ($value) {
                    if ($value instanceof Model) {
                        return ['type' => class_basename($value), 'id' => (string) $value->getKey()];
                    }

                    return is_scalar($value) ? $value : null;
                })
                ->filter()
                ->all();

            $subject = collect($request->route()?->parameters() ?? [])
                ->first(fn ($value, $key): bool => $key !== 'tenant' && $value instanceof Model);

            AuditLog::query()->create([
                'tenant_id' => $tenant->id,
                'user_id' => $actor->id,
                'event' => Str::limit($request->route()?->getName() ?? $request->method().' '.$request->path(), 120, ''),
                'subject_type' => $subject ? $subject::class : null,
                'subject_id' => $subject ? (string) $subject->getKey() : null,
                'properties' => [
                    'method' => $request->method(),
                    'route' => $request->route()?->getName(),
                    'status_code' => $response->getStatusCode(),
                    'parameters' => $parameters,
                ],
                'ip_address' => $request->ip(),
                'user_agent' => Str::limit((string) $request->userAgent(), 512, ''),
            ]);
        } catch (Throwable $exception) {
            report($exception);
        }

        return $response;
    }
}
