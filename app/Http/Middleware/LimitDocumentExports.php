<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class LimitDocumentExports
{
    public function handle(Request $request, Closure $next): Response
    {
        $slot = $this->acquire();
        if ($slot === null) {
            $message = 'Ekspor sedang penuh. Silakan coba lagi dalam beberapa detik.';
            $headers = ['Retry-After' => '5', 'Cache-Control' => 'private, no-store'];

            return $request->expectsJson()
                ? response()->json(['message' => $message], 503, $headers)
                : response($message, 503, $headers);
        }

        $streaming = false;
        try {
            $response = $next($request);
            if ($response instanceof StreamedResponse && ($write = $response->getCallback())) {
                // Tahfidz writes the workbook after the controller has returned.
                $response->setCallback(static function () use ($write, $slot): void {
                    try {
                        $write();
                    } finally {
                        fclose($slot);
                    }
                });
                $streaming = true;
            }

            return $response;
        } finally {
            if (! $streaming) {
                fclose($slot);
            }
        }
    }

    /** @return resource|null */
    private function acquire()
    {
        $limit = config('exports.slots');
        $deadline = hrtime(true) + config('exports.wait_ms') * 1_000_000;
        // Keep stable inodes on the local filesystem. Closing the handle (including
        // worker termination) releases the lock. Never unlink a live slot.
        do {
            for ($i = 0; $i < $limit; $i++) {
                $handle = @fopen(base_path("bootstrap/cache/export-{$i}.lock"), 'c');
                if ($handle === false) {
                    report(new \RuntimeException('Cannot open the document export lock.'));

                    return null;
                }
                if (flock($handle, LOCK_EX | LOCK_NB)) {
                    return $handle;
                }
                fclose($handle);
            }
            $remaining = $deadline - hrtime(true);
            if ($remaining <= 0) {
                return null;
            }
            usleep(min(50_000, (int) ceil($remaining / 1000)));
        } while (true);
    }
}
