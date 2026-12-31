<?php

namespace Tests\Feature;

use App\Filament\Resources\DiniyyahClassJournals\Pages\ListDiniyyahClassJournals;
use App\Models\User;
use App\Support\JournalSettings;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class JournalRppSettingTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_admin_can_toggle_the_journal_requirement(): void
    {
        $this->withoutVite();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        foreach (['kabag_diniyyah', 'admin'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
            $user = User::factory()->create();
            $user->assignRole($role);
            $this->actingAs($user, 'admin');
            if ($role === 'kabag_diniyyah') {
                Livewire::test(ListDiniyyahClassJournals::class)->assertActionHidden('journalRpp');
            }
        }

        foreach ([true, false] as $required) {
            config(['rpp.journal_required' => ! $required]);
            Livewire::test(ListDiniyyahClassJournals::class)
                ->callAction('journalRpp', ['required' => $required])
                ->assertHasNoErrors();
            $this->assertSame($required, JournalSettings::requiresRpp());
        }
    }
}
