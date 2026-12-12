<?php

namespace App\Http\Controllers;

use App\Services\GradeInputAccess;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class GradeInputAccessController extends Controller
{
    public function index(GradeInputAccess $access): View
    {
        return view('admin.grade-input-access.index', [
            'enabled' => $access->isOpen(),
            'changes' => DB::table('grade_input_access_changes')->orderByDesc('id')->paginate(20),
        ]);
    }

    public function update(Request $request, GradeInputAccess $access): RedirectResponse
    {
        $request->validate(['enabled' => ['required', 'boolean']]);
        $enabled = $request->boolean('enabled');
        $changed = $access->change($enabled, $request->user('admin'));

        $request->session()->flash('status', match (true) {
            ! $changed => $enabled ? 'Akses input nilai sudah terbuka.' : 'Akses input nilai sudah ditutup.',
            $enabled => 'Akses input dan edit nilai dibuka kembali.',
            default => 'Akses input dan edit nilai ditutup.',
        });

        return new RedirectResponse(route('admin.grade-input-access.index'));
    }
}
