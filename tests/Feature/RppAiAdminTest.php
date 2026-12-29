<?php

namespace Tests\Feature;

use App\Filament\Resources\RppAiSettings\Pages\CreateRppAiSetting;
use App\Filament\Resources\RppAiSettings\Pages\EditRppAiSetting;
use App\Models\RppAiSetting;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RppAiAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_discovery_rejects_invalid_configuration_and_handles_provider_errors(): void
    {
        Http::preventStrayRequests();
        Http::fake(['provider.test/v1/models' => Http::sequence()
            ->push([], 401)->push([], 302, ['Location' => 'https://other.test'])
            ->push(['data' => []])->push(['models' => [['name' => 'vision'], ['name' => 'vision']]])]);
        $service = app(\App\Services\RppAiService::class);
        $url = 'https://provider.test/v1';
        foreach ([
            ['http://provider.test/v1', 'dummy', 'endpoint'],
            [$url, '', 'api_key'],
            [$url, 'dummy', 'api_key'],
            [$url, 'dummy', 'endpoint'],
            [$url, 'dummy', 'endpoint'],
        ] as [$endpoint, $key, $field]) {
            try {
                $service->discover($endpoint, $key);
                $this->fail('Konfigurasi tidak valid seharusnya ditolak.');
            } catch (\Illuminate\Validation\ValidationException $e) {
                $this->assertArrayHasKey('data.'.$field, $e->errors());
            }
        }
        $this->assertSame(['vision' => 'vision'], $service->discover($url.'/', 'dummy'));
        Http::assertSentCount(4);
        $this->assertDatabaseCount('rpp_ai_settings', 0);
    }

    public function test_only_admin_can_discover_and_save_a_model(): void
    {
        $this->withoutVite();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        foreach (['guru', 'kabag_diniyyah', 'admin'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
            $user = User::factory()->create();
            $user->assignRole($role);
            $this->actingAs($user, 'admin');
            if ($role !== 'admin') {
                $this->get('/admin/rpp-ai-settings/create')->assertForbidden();
            }
        }
        Http::preventStrayRequests();
        Http::fake(['provider.test/v1/models' => Http::response(['data' => [['id' => 'vision-a'], ['id' => 'vision-b']]])]);
        Livewire::test(CreateRppAiSetting::class)
            ->fillForm(['endpoint' => 'https://provider.test/v1', 'api_key' => 'dummy-key'])
            ->callFormComponentAction('api_key', 'detectModels')
            ->assertHasNoFormErrors()
            ->assertSet('data.detected_models.vision-b', 'vision-b')
            ->fillForm(['model' => 'vision-b', 'enabled' => true])
            ->call('create')->assertHasNoFormErrors();
        $row = RppAiSetting::sole();
        $this->assertSame('vision-b', $row->model);
        $this->assertSame($user->id, $row->updated_by);
        $this->assertNotSame('dummy-key', $row->getRawOriginal('api_key'));
        $this->assertSame('dummy-key', $row->api_key);
        Livewire::test(EditRppAiSetting::class, ['record' => $row->id])
            ->assertSet('data.api_key', null)
            ->fillForm(['endpoint' => 'https://other.test/v1'])
            ->call('save')->assertHasFormErrors(['api_key']);
        $this->assertSame('https://provider.test/v1', $row->refresh()->endpoint);
        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'other.test'));
    }
}
