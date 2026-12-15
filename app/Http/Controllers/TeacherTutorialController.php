<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\DriveVideo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TeacherTutorialController extends Controller
{
    private const AUDIENCES = [
        'homeroom' => 'Wali kelas aktif',
        'selected' => 'Guru tertentu',
        'all' => 'Semua guru',
    ];

    private function teachers()
    {
        return User::whereHas('roles', fn ($roles) => $roles->where('name', 'guru')->where('guard_name', 'web'));
    }

    private function isHomeroom(User $user): bool
    {
        $teacher = $user->teacher;
        $today = now('Asia/Jakarta')->toDateString();

        return $teacher && $teacher->status === 'active' && $teacher->homeroomAssignments()
            ->whereHas('classroomTerm.academicTerm', fn ($term) => $term->where('is_active', true))
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', $today))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', $today))
            ->exists();
    }

    public function index(Request $request)
    {
        $admin = $request->routeIs('admin.tutorials.*');
        $query = DB::table('teacher_tutorials');
        if (! $admin) {
            $allowed = $this->isHomeroom($request->user()) ? ['all', 'homeroom'] : ['all'];
            $recipients = DB::table('teacher_tutorial_recipients')->select('tutorial_id')->where('user_id', $request->user()->id);
            $query->whereIn('audience', $allowed)
                ->orWhere(fn ($q) => $q->where('audience', 'selected')->whereIn('id', $recipients));
        }

        $videos = $query->orderByDesc('id')->get();
        $selected = $request->has('video') ? $videos->firstWhere('id', $request->integer('video')) : $videos->first();
        abort_if($request->has('video') && ! $selected, 404);
        $url = $selected ? DriveVideo::normalize($selected->drive_url) : null;
        $preview = $url ? preg_replace('~/view(?=\?|$)~', '/preview', $url) : null;

        return response()->view('tutorials.index', compact('admin', 'videos', 'selected', 'url', 'preview') + [
            'audiences' => self::AUDIENCES,
            'teachers' => $admin ? $this->teachers()->orderBy('name')->get(['id', 'name', 'username']) : [],
            'recipientIds' => $admin && $selected ? DB::table('teacher_tutorial_recipients')
                ->where('tutorial_id', $selected->id)->pluck('user_id')->all() : [],
        ])->header('Cache-Control', 'private, no-store');
    }

    public function save(Request $request, ?int $id = null)
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'drive_url' => ['required', 'string', 'max:2048'],
            'audience' => ['required', Rule::in(array_keys(self::AUDIENCES))],
            'recipients' => ['exclude_unless:audience,selected', 'required', 'array', 'min:1'],
            'recipients.*' => ['integer', 'distinct'],
        ], [
            'recipients.required' => 'Pilih minimal satu guru.',
        ], ['title' => 'judul', 'drive_url' => 'tautan Google Drive', 'audience' => 'hak akses']);

        $ids = $data['recipients'] ?? [];
        unset($data['recipients']);
        if ($ids && $this->teachers()->whereKey($ids)->count() !== count($ids)) {
            throw ValidationException::withMessages(['recipients' => 'Pilih akun guru yang tersedia.']);
        }

        $data['drive_url'] = DriveVideo::normalize($data['drive_url']);
        if (! $data['drive_url']) {
            throw ValidationException::withMessages(['drive_url' => 'Salin tautan file video dari Google Drive, bukan tautan folder.']);
        }

        $id = DB::transaction(function () use ($id, $data, $ids) {
            $data['updated_at'] = now();
            $table = DB::table('teacher_tutorials');
            if ($id === null) {
                $id = $table->insertGetId($data + ['created_at' => now()]);
            } else {
                abort_unless($table->where('id', $id)->lockForUpdate()->first(), 404);
                $table->update($data);
                DB::table('teacher_tutorial_recipients')->where('tutorial_id', $id)->delete();
            }
            if ($ids) {
                DB::table('teacher_tutorial_recipients')->insert(array_map(
                    fn ($userId) => ['tutorial_id' => $id, 'user_id' => $userId], $ids
                ));
            }

            return $id;
        });

        return to_route('admin.tutorials.index', ['video' => $id])->with('status', 'Tutorial dan hak akses berhasil disimpan.');
    }

    public function destroy(int $id)
    {
        abort_unless(DB::table('teacher_tutorials')->delete($id), 404);

        return to_route('admin.tutorials.index')->with('status', 'Tutorial dihapus dari portal. File tetap ada di Google Drive.');
    }
}
