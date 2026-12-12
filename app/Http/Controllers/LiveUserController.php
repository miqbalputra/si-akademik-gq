<?php

namespace App\Http\Controllers;

use App\Services\UserPresence;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class LiveUserController extends Controller
{
    public function index(Request $request, UserPresence $presence): Response
    {
        return response()->view('admin.live-users.index', [
            'snapshot' => $presence->snapshot($request->user()),
            'refreshSeconds' => UserPresence::REFRESH_SECONDS,
            'onlineSeconds' => UserPresence::ONLINE_SECONDS,
        ], 200, ['Cache-Control' => 'private, no-store']);
    }

    public function feed(Request $request, UserPresence $presence): JsonResponse
    {
        return response()->json($presence->snapshot($request->user()), headers: ['Cache-Control' => 'private, no-store']);
    }

    public function update(Request $request, UserPresence $presence): RedirectResponse
    {
        $request->validate(['enabled' => ['required', 'boolean']]);
        $enabled = $request->boolean('enabled');
        $presence->setEnabled($enabled, $request->user());

        $request->session()->flash('status', $enabled ? 'Live User diaktifkan.' : 'Live User dinonaktifkan.');

        return new RedirectResponse(route('admin.live-users.index'));
    }

    public function heartbeat(Request $request, UserPresence $presence): Response
    {
        $recorded = $presence->markSeen($request->user(), $request->session()->getId());

        return response()->noContent(headers: ['X-Live-User-Enabled' => $recorded ? '1' : '0']);
    }
}
