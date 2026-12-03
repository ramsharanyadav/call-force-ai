<?php

namespace App\Http\Middleware;

use App\Models\AuditLog;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class AuditAdminMutations
{
    public function handle(Request $request, Closure $next): Response
    {
        $actorId = $request->user()?->getAuthIdentifier();
        $method = strtoupper($request->method());

        if (! $actorId || ! in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            return $next($request);
        }

        $route = $request->route();
        $subject = collect($route?->parameters() ?? [])->first(fn ($value) => $value instanceof Model);
        $changedFields = collect(array_keys($request->all()))
            ->reject(fn ($field) => preg_match('/password|secret|token|credential|authorization|file|key/i', (string) $field))
            ->values()
            ->all();

        $response = $next($request);

        try {
            AuditLog::query()->create([
                'user_id' => $actorId,
                'action' => $route?->getActionName() ?? 'unknown',
                'method' => $method,
                'route' => $route?->uri() ?? $request->path(),
                'subject_type' => $subject ? class_basename($subject) : null,
                'subject_id' => $subject?->getKey(),
                'status_code' => $response->getStatusCode(),
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 1000) ?: null,
                'changed_fields' => $changedFields,
            ]);
        } catch (Throwable $exception) {
            // Auditing must never turn a successful staff action into an API failure.
            Log::error('Unable to write admin audit log.', ['exception' => $exception]);
        }

        return $response;
    }
}
