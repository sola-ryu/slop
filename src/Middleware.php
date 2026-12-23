<?php

declare(strict_types=1);

namespace Slop;

/**
 * Ready-made middleware factories. Each returns
 * fn (Request $request, Closure $next): Response, for use with
 * $app->addMiddleware() or $route->addMiddleware().
 */
class Middleware
{
    /**
     * HTTP basic auth against fixed credentials. Comparison is timing-safe.
     * Basic auth is plaintext on the wire — use behind TLS.
     */
    public static function basicAuth(string $user, string $password, string $realm = 'slop'): callable
    {
        return function (Request $request, \Closure $next) use ($user, $password, $realm): Response {
            $header = (string) $request->header('Authorization', '');

            if (str_starts_with($header, 'Basic ')) {
                $decoded = base64_decode(substr($header, 6), true);
                if (is_string($decoded) && str_contains($decoded, ':')) {
                    [$givenUser, $givenPassword] = explode(':', $decoded, 2);
                    if (hash_equals($user, $givenUser) && hash_equals($password, $givenPassword)) {
                        return $next($request);
                    }
                }
            }

            return Response::json(['error' => 'Unauthorized', 'slop' => true], 401)
                ->withHeader('WWW-Authenticate', "Basic realm=\"{$realm}\"");
        };
    }

    /** Require a session key (e.g. 'user'); 401 otherwise. */
    public static function sessionGuard(Session $session, string $key = 'user'): callable
    {
        return function (Request $request, \Closure $next) use ($session, $key): Response {
            if (!$session->has($key)) {
                return Response::json(['error' => 'Unauthorized', 'slop' => true], 401);
            }

            return $next($request);
        };
    }

    /**
     * CORS: add Access-Control-Allow-Origin to responses and answer preflight
     * OPTIONS requests. Origins not listed get no CORS headers, so browsers
     * block them; everything else passes through untouched.
     *
     * @param string[] $origins Allowed origins, or ['*'] for any.
     */
    public static function cors(
        array $origins = ['*'],
        array $methods = ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],
    ): callable {
        return function (Request $request, \Closure $next) use ($origins, $methods): Response {
            $origin = (string) $request->header('Origin', '');
            $wildcard = in_array('*', $origins, true);

            if (!$wildcard && !in_array($origin, $origins, true)) {
                return $next($request);
            }

            $allowOrigin = $wildcard ? '*' : $origin;

            if ($request->method() === 'OPTIONS') {
                return Response::text('', 204)
                    ->withHeader('Access-Control-Allow-Origin', $allowOrigin)
                    ->withHeader('Access-Control-Allow-Methods', implode(', ', $methods))
                    ->withHeader('Access-Control-Allow-Headers', (string) $request->header('Access-Control-Request-Headers', '*'));
            }

            return $next($request)->withHeader('Access-Control-Allow-Origin', $allowOrigin);
        };
    }
}
