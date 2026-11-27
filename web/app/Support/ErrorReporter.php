<?php

namespace App\Support;

use App\Models\SystemError;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Throwable;

/**
 * Records server failures for the developer panel and produces the only thing end users ever see about them:
 * a plain message and a short reference. Raw exception text, SQL, paths and stack traces never leave the server.
 */
class ErrorReporter
{
    public const USER_MESSAGE = "We're temporarily unable to load this information. Please try again.";

    /** Returns the support reference, or null when the failure could not even be stored. */
    public static function record(Throwable $e, ?Request $request = null, int $status = 500): ?string
    {
        $reference = strtoupper(Str::random(8));

        try {
            $request ??= app()->bound('request') ? request() : null;

            SystemError::create([
                'reference' => $reference,
                'exception_class' => $e::class,
                'message' => self::scrub($e->getMessage()),
                'location' => self::location($e),
                'method' => $request?->method(),
                'path' => $request ? '/'.ltrim($request->path(), '/') : null,
                'status' => $status,
                'user_id' => $request?->user()?->getAuthIdentifier(),
                'ip_address' => $request?->ip(),
                // A matched route means an HTTP request; an artisan command has none.
                'channel' => $request?->route() ? ($request->is('api/*') ? 'api' : 'web') : 'console',
            ]);

            return $reference;
        } catch (Throwable) {
            // The database may be the thing that is broken. The normal log still has the full exception.
            return null;
        }
    }

    public static function scrub(string $message): string
    {
        $message = preg_replace('/Bearer\s+[A-Za-z0-9\-._~+\/]+=*/i', 'Bearer [redacted]', $message) ?? $message;
        $message = preg_replace('/[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}/', '[email]', $message) ?? $message;
        // QueryException text ends with "(Connection: ..., SQL: select ... )" which embeds bound values.
        $message = preg_replace('/\(Connection:.*$/s', '', $message) ?? $message;
        $message = preg_replace('/(password|secret|token|key|authorization)\s*[=:]\s*\S+/i', '$1=[redacted]', $message) ?? $message;

        return Str::limit(trim($message), 500, '…');
    }

    private static function location(Throwable $e): ?string
    {
        $file = str_replace('\\', '/', $e->getFile());
        $base = str_replace('\\', '/', base_path()).'/';

        return Str::after($file, $base).':'.$e->getLine();
    }
}
