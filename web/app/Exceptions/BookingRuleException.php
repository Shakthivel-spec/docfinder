<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * A business-rule violation (slot taken, deadline passed, invalid transition...).
 * Rendered as 422 JSON for the API and as a flash error for the web channel.
 */
class BookingRuleException extends RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly int $status = 422,
        /** The existing record the client should open instead (e.g. notes that already exist). */
        public readonly ?int $resourceId = null,
        /** Extra machine-readable context for API clients (e.g. the bookings a schedule change would strand). */
        public readonly array $details = [],
    ) {
        parent::__construct($message);
    }

    public function render(Request $request): JsonResponse|\Illuminate\Http\RedirectResponse
    {
        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json([
                'message' => $this->getMessage(),
                'error' => array_filter(['code' => $this->errorCode, 'id' => $this->resourceId, 'details' => $this->details ?: null], fn ($v) => $v !== null),
            ], $this->status);
        }

        return back()->withInput()->with('error', $this->getMessage());
    }
}
