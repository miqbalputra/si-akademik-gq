<?php

namespace Tests\Feature;

use App\Filament\Resources\DiniyyahAssessmentResults\DiniyyahAssessmentResultResource;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class GradeInputAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_close_and_reopen_input_and_see_who_changed_it_and_when(): void
    {
        Role::findOrCreate('admin', 'web');
        $admin = User::factory()->create(['name' => 'Admin Nilai'])->assignRole('admin');
        $page = route('admin.grade-input-access.index');
        $update = route('admin.grade-input-access.update');

        $this->actingAs($admin, 'admin')->get($page)->assertOk()
            ->assertSee('Tutup Akses Input')->assertSee('Belum ada perubahan akses.');
        $this->travelTo(now()->setDate(2026, 12, 12)->setTime(23, 59));
        $this->put($update, ['enabled' => 0])->assertRedirect($page)->assertSessionHasNoErrors();
        $this->put($update, ['enabled' => 0])->assertRedirect($page);
        $this->get($page)->assertOk()->assertSee('Buka Kembali Akses Input');
        $this->get(DiniyyahAssessmentResultResource::getUrl('index'))->assertOk();
        $this->get(DiniyyahAssessmentResultResource::getUrl('create'))->assertForbidden();
        $this->assertDatabaseHas('grade_input_access', ['id' => 1, 'enabled' => false]);
        $this->assertDatabaseCount('grade_input_access_changes', 1);

        $this->travel(2)->minutes();
        $this->put($update, ['enabled' => 1])->assertRedirect($page)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('grade_input_access', ['id' => 1, 'enabled' => true]);
        $this->get(DiniyyahAssessmentResultResource::getUrl('create'))->assertOk();
        $changes = DB::table('grade_input_access_changes')->orderBy('id')->get();
        $this->assertSame([false, true], $changes->map(fn ($change) => (bool) $change->enabled)->all());
        $this->assertSame([$admin->id, $admin->id], $changes->pluck('changed_by')->all());
        $this->get($page)->assertOk()->assertSeeInOrder(['13 Des 2026, 00:01:00', 'Dibuka kembali', 'Admin Nilai', '12 Des 2026, 23:59:00', 'Ditutup', 'Admin Nilai']);
    }

    public function test_management_without_admin_role_cannot_view_or_change_grade_access(): void
    {
        Role::findOrCreate('kabag_diniyyah', 'web');
        $user = User::factory()->create()->assignRole('kabag_diniyyah');

        $this->actingAs($user, 'admin')->get(route('admin.grade-input-access.index'))->assertForbidden();
        $this->put(route('admin.grade-input-access.update'), ['enabled' => 0])->assertForbidden();
        $this->assertDatabaseHas('grade_input_access', ['id' => 1, 'enabled' => true]);
        $this->assertDatabaseCount('grade_input_access_changes', 0);
    }
}
