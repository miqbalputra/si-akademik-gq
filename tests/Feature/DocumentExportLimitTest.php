<?php

namespace Tests\Feature;

use App\Http\Middleware\LimitDocumentExports;
use Illuminate\Http\Request;
use RuntimeException;
use Tests\TestCase;

class DocumentExportLimitTest extends TestCase
{
    public function test_streams_hold_slots_until_sent_and_refuse_excess_work(): void
    {
        config(['exports.slots' => 2, 'exports.wait_ms' => 0]);
        $guard = new LimitDocumentExports;
        $request = Request::create('/export');
        $stream = fn () => response()->stream(static function () {});
        $first = $guard->handle($request, $stream);
        $second = $guard->handle($request, $stream);
        $busy = $guard->handle($request, fn () => $this->fail('Excess export started'));
        $this->assertSame(503, $busy->getStatusCode());
        $this->assertSame('5', $busy->headers->get('Retry-After'));
        $first->sendContent();
        $this->assertSame(200, $guard->handle($request, fn () => response('ok'))->getStatusCode());
        $second->sendContent();
    }

    public function test_failed_controller_and_failed_stream_both_release_capacity(): void
    {
        config(['exports.slots' => 1, 'exports.wait_ms' => 0]);
        $guard = new LimitDocumentExports;
        $request = Request::create('/export');
        $fail = fn () => throw new RuntimeException('render failed');
        foreach ([$fail, fn () => response()->stream($fail)] as $action) {
            try {
                $guard->handle($request, $action)->sendContent();
                $this->fail('Expected renderer failure');
            } catch (RuntimeException $exception) {
                $this->assertSame('render failed', $exception->getMessage());
            }
            $this->assertSame(200, $guard->handle($request, fn () => response('ok'))->getStatusCode());
        }
    }
}
