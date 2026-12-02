<?php

namespace App\Services;

use App\Models\ClassEnrollment;
use App\Models\Student;
use App\Models\TahfidzHalaqah;
use App\Models\TahfidzHalaqahMember;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Menangani persistensi penempatan santri ke kelas (`class_enrollments`) dan
 * ke halaqah Tahfidz (`tahfidz_halaqah_members`) untuk board drag-and-drop.
 *
 * Aturan data:
 *  - class_enrollments punya unique(academic_term_id, student_id) → satu kelas
 *    per periode per santri. "Belum ditempatkan" = baris ada tapi status=inactive.
 *  - tahfidz_halaqah_members: satu member aktif per periode per santri (aturan
 *    app). Pindah halaqah = soft-move (lama jadi status=moved + left_at) lalu
 *    buat member aktif baru, supaya riwayat keanggotaan utuh.
 */
class PlacementService
{
    /**
     * Tempatkan santri ke sebuah kelas pada periode tertentu.
     *
     * @param  int  $termId  ID academic_term.
     * @param  int  $studentId  ID santri.
     * @param  int|null  $classroomTermId  ID classroom_term tujuan; null = "belum ditempatkan".
     */
    public function assignClass(int $termId, int $studentId, ?int $classroomTermId): ?ClassEnrollment
    {
        return DB::transaction(function () use ($termId, $studentId, $classroomTermId): ?ClassEnrollment {
            // Selalu ambil baris yang ada (unique term+student) — jangan create duplikat.
            $enrollment = ClassEnrollment::query()
                ->where('academic_term_id', $termId)
                ->where('student_id', $studentId)
                ->lockForUpdate()
                ->first();

            if ($classroomTermId === null) {
                // Pindah ke "belum ditempatkan": nonaktifkan baris (tidak dihapus
                // karena unique constraint butuh satu baris per term+student).
                if ($enrollment && $enrollment->status === 'active') {
                    $enrollment->update(['status' => 'inactive']);
                }

                return $enrollment?->fresh();
            }

            if ($enrollment) {
                $enrollment->update([
                    'classroom_term_id' => $classroomTermId,
                    'status' => 'active',
                ]);

                return $enrollment->fresh();
            }

            return ClassEnrollment::create([
                'academic_term_id' => $termId,
                'classroom_term_id' => $classroomTermId,
                'student_id' => $studentId,
                'status' => 'active',
            ]);
        });
    }

    /**
     * Tempatkan santri ke sebuah halaqah pada periode tertentu (soft-move bila pindah).
     *
     * @param  int  $termId  ID academic_term.
     * @param  int  $studentId  ID santri.
     * @param  int|null  $halaqahId  ID tahfidz_halaqah tujuan; null = "belum dihalaqah" (keluarkan).
     */
    public function assignHalaqah(
        int $termId,
        int $studentId,
        ?int $halaqahId,
        ?int $classroomTermId = null,
        ?int $teacherId = null,
        ?int $fromHalaqahId = null,
    ): ?TahfidzHalaqahMember {
        return DB::transaction(function () use ($termId, $studentId, $halaqahId, $classroomTermId, $teacherId, $fromHalaqahId): ?TahfidzHalaqahMember {
            $student = Student::whereKey($studentId)->lockForUpdate()->firstOrFail();
            $active = TahfidzHalaqahMember::where('student_id', $studentId)->where('status', 'active')
                ->whereHas('halaqah', fn ($query) => $query->where('academic_term_id', $termId))
                ->when($fromHalaqahId, fn ($query) => $query->where('tahfidz_halaqah_id', $fromHalaqahId))
                ->orderBy('id')->lockForUpdate()->get();

            $enrollment = ClassEnrollment::where('academic_term_id', $termId)->where('student_id', $studentId)
                ->where('status', 'active')->lockForUpdate()->first();
            if ($classroomTermId && $enrollment?->classroom_term_id !== $classroomTermId) {
                throw ValidationException::withMessages(['studentId' => 'Santri sudah tidak terdaftar di kelas yang dipilih.']);
            }

            if ($halaqahId === null) {
                $active->each($this->softMove(...));

                return $active->first();
            }

            $halaqah = TahfidzHalaqah::whereKey($halaqahId)
                ->where('academic_term_id', $termId)->where('status', 'active')
                ->when($teacherId, fn ($query) => $query->where('teacher_id', $teacherId))
                ->lockForUpdate()->first();
            $teacher = $halaqah?->teacher;
            if (! $teacher || $teacher->status !== 'active' || ! in_array($teacher->gender, ['male', 'female'], true)) {
                throw ValidationException::withMessages(['halaqahId' => 'Pilih halaqoh aktif dengan guru aktif yang sudah memiliki data jenis kelamin.']);
            }
            if ($student->status !== 'active' || $student->gender !== $teacher->gender) {
                throw ValidationException::withMessages(['studentId' => 'Pilih santri aktif dengan jenis kelamin yang sama dengan guru halaqoh.']);
            }
            $active->where('tahfidz_halaqah_id', '!=', $halaqahId)->each($this->softMove(...));
            if ($current = $active->firstWhere('tahfidz_halaqah_id', $halaqahId)) {
                if ($enrollment && $current->class_enrollment_id !== $enrollment->id) {
                    $current->update(['class_enrollment_id' => $enrollment->id]);
                }

                return $current;
            }

            // unique(tahfidz_halaqah_id, student_id) berlaku untuk SEMUA status,
            // jadi bila santri pernah di halaqah ini (sekarang moved/inactive),
            // reaktifkan baris itu — jangan insert baru (akan tabrakan constraint).
            $existing = TahfidzHalaqahMember::query()
                ->where('tahfidz_halaqah_id', $halaqahId)
                ->where('student_id', $studentId)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                $existing->update([
                    'status' => 'active',
                    'left_at' => null,
                    'joined_at' => now()->toDateString(),
                    'class_enrollment_id' => $enrollment?->id,
                ]);

                return $existing->fresh();
            }

            return TahfidzHalaqahMember::create([
                'tahfidz_halaqah_id' => $halaqahId,
                'student_id' => $studentId,
                'class_enrollment_id' => $enrollment?->id,
                'status' => 'active',
                'joined_at' => now()->toDateString(),
            ]);
        }, 3);
    }

    protected function softMove(?TahfidzHalaqahMember $member): void
    {
        if (! $member) {
            return;
        }

        if ($member->status === 'active') {
            $member->update([
                'status' => 'moved',
                'left_at' => $member->left_at ?? now()->toDateString(),
            ]);
        }
    }
}
