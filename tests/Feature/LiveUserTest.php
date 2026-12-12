<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\UserPresence;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class LiveUserTest extends TestCase
{
    use RefreshDatabase;

    public function test_live_user_page_and_feed_require_an_admin_and_presence_requires_login(): void
    {
        $this->getJson(route('admin.live-users.feed'))->assertUnauthorized();
        $this->postJson(route('presence.heartbeat'))->assertUnauthorized();
        $this->get(route('home'))->assertOk()->assertDontSee('name="gq-presence"', false);

        $kabag = $this->user('kabag_diniyyah', 'Kabag Penguji');
        $this->actingAs($kabag, 'admin')->get(route('admin.live-users.index'))->assertForbidden();
        $this->getJson(route('admin.live-users.feed'))->assertForbidden();
        $this->put(route('admin.live-users.update'), ['enabled' => true])->assertForbidden();

        $admin = $this->user('admin', 'Admin Penguji');
        $this->actingAs($admin, 'admin')->get(route('admin.live-users.index'))
            ->assertOk()->assertHeaderContains('Cache-Control', 'no-store')
            ->assertSee('Live User')->assertSee('aria-checked="false"', false)
            ->assertDontSee('name="gq-presence"', false);
        $this->getJson(route('admin.live-users.feed'))->assertOk()->assertHeaderContains('Cache-Control', 'no-store')
            ->assertJsonPath('enabled', false)->assertJsonPath('users', []);
    }

    public function test_toggle_stops_presence_and_resumes_it_on_the_existing_notification_poll(): void
    {
        $teacher = $this->user('guru', 'Guru Penguji');
        $admin = $this->user('admin', 'Admin Penguji');
        $update = route('admin.live-users.update');
        $page = route('admin.live-users.index');
        $feed = route('admin.live-users.feed');
        $notifications = route('notifications.feed');

        $this->actingAs($teacher)->withCredentials()->withCookie(config('session.cookie'), str_repeat('c', 40));
        $this->getJson($notifications)->assertOk()->assertJsonPath('unread_count', 0);
        $this->postJson(route('presence.heartbeat'))->assertNoContent()->assertHeader('X-Live-User-Enabled', '0');
        $this->get(route('home'))->assertOk()->assertDontSee('name="gq-presence"', false);
        $this->assertDatabaseCount('user_presence', 0);

        $this->actingAs($admin, 'admin')->put($update, ['enabled' => 1])->assertRedirect($page);
        $this->get($page)->assertOk()->assertSee('Live User diaktifkan.')->assertSee('aria-checked="true"', false);
        $this->getJson($feed)->assertOk()->assertJsonPath('enabled', true)->assertJsonPath('users', []);
        $this->actingAs($teacher)->getJson($notifications)->assertOk();
        $this->actingAs($admin, 'admin')->getJson($feed)->assertOk()
            ->assertJsonPath('teacher_count', 1)->assertJsonPath('users.0.id', $teacher->id);
        $this->getJson(route('admin.notifications.feed'))->assertOk();
        $this->assertDatabaseCount('user_presence', 2);

        $this->put($update, ['enabled' => 0])->assertRedirect($page);
        $this->getJson($feed)->assertOk()->assertJsonPath('enabled', false)->assertJsonPath('users', []);
        $this->actingAs($teacher)->getJson($notifications)->assertOk()->assertJsonPath('unread_count', 0);
        $this->postJson(route('presence.heartbeat'))->assertNoContent()->assertHeader('X-Live-User-Enabled', '0');
        $this->assertDatabaseCount('user_presence', 0);

        $this->actingAs($admin, 'admin')->put($update, ['enabled' => 1])->assertRedirect($page);
        $this->getJson($feed)->assertOk()->assertJsonPath('users', [])->assertJsonPath('teacher_count', 0);
        $this->actingAs($teacher)->getJson($notifications)->assertOk();
        $this->actingAs($admin, 'admin')->getJson($feed)->assertOk()->assertJsonPath('teacher_count', 1);
    }

    public function test_teacher_heartbeat_records_the_signed_in_account_and_one_row_per_session(): void
    {
        $teacher = $this->user('guru', 'Guru Penguji');
        $admin = $this->user('admin', 'Admin Penguji');
        app(UserPresence::class)->setEnabled(true, $admin);
        $sessionId = str_repeat('a', 40);
        $this->travelTo(now()->startOfDay());
        $this->actingAs($teacher)->withCredentials()->withCookie(config('session.cookie'), $sessionId)
            ->postJson(route('presence.heartbeat'), ['user_id' => $admin->id])->assertNoContent();
        $this->travel(25)->seconds();
        $this->postJson(route('presence.heartbeat'))->assertNoContent();

        $this->assertDatabaseCount('user_presence', 1);
        $row = DB::table('user_presence')->sole();
        $this->assertSame($teacher->id, $row->user_id);
        $this->assertNotSame($sessionId, $row->session_hash);
        $this->assertSame(now()->toDateTimeString(), $row->last_seen_at);
        $this->get(route('home'))->assertOk()->assertSee(route('presence.heartbeat'));

        $this->actingAs($admin, 'admin')->getJson(route('admin.live-users.feed'))->assertOk()
            ->assertJsonPath('other_count', 1)->assertJsonPath('teacher_count', 1)
            ->assertJsonPath('users.0.id', $teacher->id)
            ->assertJsonPath('users.0.roles.0', 'Guru')
            ->assertJsonPath('users.0.last_seen', '00:00:25')
            ->assertJsonMissingPath('users.0.session_hash');
    }

    public function test_logout_removes_only_that_session_and_accounts_expire_automatically(): void
    {
        $teacher = $this->user('guru', 'Guru Penguji');
        $viewer = $this->user('admin', 'Admin Penguji');
        $presence = app(UserPresence::class);
        $presence->setEnabled(true, $viewer);
        $sessionId = str_repeat('a', 40);

        $this->travelTo(now()->startOfDay());
        $presence->markSeen($teacher, $sessionId);
        $this->travel(25)->seconds();
        $presence->markSeen($teacher, str_repeat('b', 40));
        $presence->markSeen($viewer, str_repeat('c', 40));

        $snapshot = $presence->snapshot($viewer);
        $this->assertCount(2, $snapshot['users']);
        $this->assertSame(1, $snapshot['other_count']);
        $this->assertSame(1, $snapshot['teacher_count']);
        $this->assertTrue(collect($snapshot['users'])->firstWhere('id', $viewer->id)['is_viewer']);
        $this->assertSame('00:00:25', collect($snapshot['users'])->firstWhere('id', $teacher->id)['last_seen']);

        $this->actingAs($teacher)->withCookie(config('session.cookie'), $sessionId)
            ->post(route('logout'))->assertRedirect(route('login'));
        $this->assertDatabaseCount('user_presence', 2);
        $this->assertSame(1, $presence->snapshot($viewer)['teacher_count']);

        $this->travel(UserPresence::ONLINE_SECONDS)->seconds();
        $this->assertSame([], $presence->snapshot($viewer)['users']);
        $presence->prune();
        $this->assertDatabaseCount('user_presence', 0);
    }

    private function user(string $role, string $name): User
    {
        Role::findOrCreate($role, 'web');

        return User::factory()->create(['name' => $name])->assignRole($role);
    }
}
