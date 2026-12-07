<?php

namespace Tests\Feature\Admin;

use App\Enums\RoleName;
use App\Models\AuditLog;
use App\Models\ClientNote;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

/** Staff notes about a client: session notes, injuries seen, goals reached (T5). */
class ClientNotesTest extends RbacTestCase
{
    private User $trainer;

    private User $mine;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-11-19 10:00', config('app.timezone')));

        $this->trainer = $this->userWithRole(RoleName::Trainer);
        $this->mine = $this->customer(['name' => 'Mina Mine', 'trainer_id' => $this->trainer->id]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function note(User $customer, ?User $author = null, array $overrides = []): ClientNote
    {
        return ClientNote::create($overrides + [
            'customer_id' => $customer->id, 'author_id' => ($author ?? $this->trainer)->id,
            'type' => 'session', 'noted_on' => '2026-11-18', 'body' => 'Good form on deadlifts.',
        ]);
    }

    private function add(User $by, User $customer, array $data = [])
    {
        return $this->actingAs($by)->post(route('admin.schedules.notes.store', $customer), $data + ['type' => 'session', 'noted_on' => '2026-11-19', 'body' => 'Worked on squat depth.']);
    }

    // ---- writing ------------------------------------------------------------------------------

    public function test_a_trainer_can_add_a_note_about_their_client(): void
    {
        $this->add($this->trainer, $this->mine, ['type' => 'injury', 'body' => 'Left knee tight on squats.'])
            ->assertRedirect(route('admin.schedules.notes.index', $this->mine))->assertSessionHas('success');

        $note = ClientNote::firstOrFail();
        $this->assertSame($this->mine->id, $note->customer_id);
        $this->assertSame($this->trainer->id, $note->author_id);
        $this->assertSame('injury', $note->type);
        $this->assertSame('2026-11-19', $note->noted_on->toDateString());
        $this->assertSame('Left knee tight on squats.', $note->body);
    }

    public function test_the_text_is_stored_encrypted(): void
    {
        $this->add($this->trainer, $this->mine, ['body' => 'Recovering from a torn hamstring.']);

        $raw = DB::table('client_notes')->value('body');

        $this->assertStringNotContainsString('hamstring', $raw);
        $this->assertSame('Recovering from a torn hamstring.', ClientNote::firstOrFail()->body);
    }

    public function test_the_audit_log_records_a_note_without_its_text(): void
    {
        $this->add($this->trainer, $this->mine, ['body' => 'Secret injury details here.']);

        $log = AuditLog::where('action', 'clientnote.created')->firstOrFail();

        $this->assertStringNotContainsString('Secret injury', json_encode($log->toArray()));
    }

    public function test_the_form_is_checked(): void
    {
        $this->add($this->trainer, $this->mine, ['body' => ''])->assertSessionHasErrors('body');
        $this->add($this->trainer, $this->mine, ['body' => 'ok'])->assertSessionHasErrors('body');
        $this->add($this->trainer, $this->mine, ['body' => str_repeat('a', 2001)])->assertSessionHasErrors('body');
        $this->add($this->trainer, $this->mine, ['type' => 'gossip'])->assertSessionHasErrors('type');
        $this->add($this->trainer, $this->mine, ['noted_on' => '2026-11-20'])->assertSessionHasErrors('noted_on');
        $this->add($this->trainer, $this->mine, ['noted_on' => 'yesterday-ish'])->assertSessionHasErrors('noted_on');

        $this->assertSame(0, ClientNote::count());
    }

    // ---- reading ------------------------------------------------------------------------------

    public function test_notes_show_newest_first_with_kind_date_and_author(): void
    {
        $other = $this->userWithRole(RoleName::Trainer, ['name' => 'Cover Chris']);
        $this->note($this->mine, $this->trainer, ['noted_on' => '2026-11-10', 'body' => 'Older note text']);
        $this->note($this->mine, $other, ['noted_on' => '2026-11-18', 'type' => 'goal', 'body' => 'Hit a 100 kg squat']);

        $page = $this->actingAs($this->trainer)->get(route('admin.schedules.notes.index', $this->mine))
            ->assertOk()
            ->assertSee('Hit a 100 kg squat')->assertSee('Goal reached')->assertSee('Wed, 18 Nov 2026')->assertSee('by Cover Chris')
            ->assertSee('Older note text')->assertSee('Session note');

        $page->assertSeeInOrder(['Hit a 100 kg squat', 'Older note text']);
    }

    public function test_every_trainer_with_access_sees_all_notes_whoever_wrote_them(): void
    {
        $admin = $this->admin();
        $this->note($this->mine, $admin, ['body' => 'Written by the front desk admin']);

        $this->actingAs($this->trainer)->get(route('admin.schedules.notes.index', $this->mine))->assertSee('Written by the front desk admin');
    }

    public function test_notes_can_be_filtered_by_kind(): void
    {
        $this->note($this->mine, null, ['type' => 'injury', 'body' => 'Shoulder pinch']);
        $this->note($this->mine, null, ['type' => 'goal', 'body' => 'Ran 5k']);

        $this->actingAs($this->trainer)->get(route('admin.schedules.notes.index', [$this->mine, 'type' => 'injury']))
            ->assertSee('Shoulder pinch')->assertDontSee('Ran 5k');
        // Nonsense is ignored.
        $this->actingAs($this->trainer)->get(route('admin.schedules.notes.index', [$this->mine, 'type' => 'zzz']))
            ->assertOk()->assertSee('Shoulder pinch')->assertSee('Ran 5k');
    }

    public function test_an_empty_list_says_so(): void
    {
        $this->actingAs($this->trainer)->get(route('admin.schedules.notes.index', $this->mine))->assertOk()->assertSee('No notes about Mina Mine yet');
    }

    public function test_the_customer_cannot_read_notes_about_themselves(): void
    {
        $this->note($this->mine);

        $this->actingAs($this->mine)->get(route('admin.schedules.notes.index', $this->mine))->assertForbidden();
        $this->actingAs($this->mine)->get(route('my-fitness'))->assertOk()->assertDontSee('Good form on deadlifts');
    }

    // ---- who may reach whom -------------------------------------------------------------------

    public function test_a_trainer_cannot_reach_someone_elses_client(): void
    {
        // This gym lets trainers delete notes too: the checks below are about whose notes they can reach.
        Role::findByName('trainer')->givePermissionTo('client_notes.delete');

        $theirs = $this->customer(['trainer_id' => $this->userWithRole(RoleName::Trainer)->id]);
        $note = $this->note($theirs, $this->admin(), ['body' => 'Private to their trainer']);

        $this->actingAs($this->trainer)->get(route('admin.schedules.notes.index', $theirs))->assertNotFound();
        $this->add($this->trainer, $theirs)->assertNotFound();
        $this->actingAs($this->trainer)->get(route('admin.schedules.notes.edit', [$theirs, $note]))->assertNotFound();
        $this->actingAs($this->trainer)->delete(route('admin.schedules.notes.destroy', [$theirs, $note]))->assertNotFound();

        $this->assertSame(1, ClientNote::count());
    }

    public function test_a_note_cannot_be_reached_through_another_clients_address(): void
    {
        // This gym lets trainers delete notes too: the checks below are about whose notes they can reach.
        Role::findByName('trainer')->givePermissionTo('client_notes.delete');

        $other = $this->customer(['trainer_id' => $this->trainer->id]);
        $note = $this->note($other, $this->trainer, ['body' => 'About the other client']);

        $this->actingAs($this->trainer)->get(route('admin.schedules.notes.edit', [$this->mine, $note]))->assertNotFound();
        $this->actingAs($this->trainer)->put(route('admin.schedules.notes.update', [$this->mine, $note]), ['type' => 'general', 'noted_on' => '2026-11-19', 'body' => 'Changed through the wrong client'])->assertNotFound();
        $this->actingAs($this->trainer)->delete(route('admin.schedules.notes.destroy', [$this->mine, $note]))->assertNotFound();

        $this->assertSame('About the other client', $note->fresh()->body);
    }

    public function test_notes_are_only_about_customers(): void
    {
        $this->actingAs($this->admin())->get(route('admin.schedules.notes.index', $this->userWithRole(RoleName::Trainer)))->assertNotFound();
    }

    public function test_admins_see_and_write_notes_for_any_client(): void
    {
        $admin = $this->admin();
        $unassigned = $this->customer(['name' => 'Free Agent']);

        $this->add($admin, $unassigned, ['body' => 'First chat at the desk'])->assertSessionHas('success');
        $this->actingAs($admin)->get(route('admin.schedules.notes.index', $unassigned))->assertSee('First chat at the desk');
    }

    // ---- editing and deleting -----------------------------------------------------------------

    public function test_the_author_can_edit_and_delete_their_own_note(): void
    {
        // This gym lets trainers delete notes too: the checks below are about whose notes they can reach.
        Role::findByName('trainer')->givePermissionTo('client_notes.delete');

        $note = $this->note($this->mine, $this->trainer);

        $this->actingAs($this->trainer)->get(route('admin.schedules.notes.edit', [$this->mine, $note]))->assertOk()->assertSee('Good form on deadlifts');

        $this->actingAs($this->trainer)->put(route('admin.schedules.notes.update', [$this->mine, $note]), ['type' => 'goal', 'noted_on' => '2026-11-17', 'body' => 'Corrected: PB on deadlifts.'])
            ->assertRedirect(route('admin.schedules.notes.index', $this->mine));

        $note->refresh();
        $this->assertSame('goal', $note->type);
        $this->assertSame('Corrected: PB on deadlifts.', $note->body);
        $this->assertSame($this->trainer->id, $note->author_id);

        $this->actingAs($this->trainer)->delete(route('admin.schedules.notes.destroy', [$this->mine, $note]))->assertSessionHas('success');
        $this->assertSame(0, ClientNote::count());
    }

    public function test_a_trainer_cannot_change_a_colleagues_note_but_an_admin_can(): void
    {
        $colleague = $this->userWithRole(RoleName::Trainer);
        $note = $this->note($this->mine, $colleague, ['body' => 'Colleague wrote this']);
        $payload = ['type' => 'general', 'noted_on' => '2026-11-19', 'body' => 'Rewritten'];

        // Both trainers may read it (they share the client), neither may touch the other's words.
        $this->actingAs($this->trainer)->get(route('admin.schedules.notes.index', $this->mine))->assertSee('Colleague wrote this');
        $this->actingAs($this->trainer)->get(route('admin.schedules.notes.edit', [$this->mine, $note]))->assertForbidden();
        $this->actingAs($this->trainer)->put(route('admin.schedules.notes.update', [$this->mine, $note]), $payload)->assertForbidden();
        Role::findByName('trainer')->givePermissionTo('client_notes.delete');
        $this->actingAs($this->trainer)->delete(route('admin.schedules.notes.destroy', [$this->mine, $note]))->assertForbidden();
        $this->assertSame('Colleague wrote this', $note->fresh()->body);

        $this->actingAs($this->admin())->put(route('admin.schedules.notes.update', [$this->mine, $note]), $payload)->assertSessionHas('success');
        $this->assertSame('Rewritten', $note->fresh()->body);
    }

    public function test_a_note_survives_its_authors_account_being_deleted(): void
    {
        $author = $this->userWithRole(RoleName::Trainer, ['name' => 'Leaver Leo']);
        $this->note($this->mine, $author);
        DB::table('client_notes')->update(['author_id' => null]);   // what the database does when the account is removed

        $this->actingAs($this->trainer)->get(route('admin.schedules.notes.index', $this->mine))->assertOk()->assertSee('by a former staff member');
    }

    // ---- permissions and links ----------------------------------------------------------------

    public function test_the_permissions_control_each_action(): void
    {
        $note = $this->note($this->mine, $this->trainer);

        Role::findByName('trainer')->revokePermissionTo('client_notes.create');
        $this->add($this->trainer, $this->mine)->assertForbidden();
        $this->actingAs($this->trainer)->get(route('admin.schedules.notes.index', $this->mine))->assertOk()->assertDontSee('Add a note');

        Role::findByName('trainer')->revokePermissionTo('client_notes.edit');
        $this->actingAs($this->trainer)->get(route('admin.schedules.notes.edit', [$this->mine, $note]))->assertForbidden();

        Role::findByName('trainer')->revokePermissionTo('client_notes.delete');
        $this->actingAs($this->trainer)->delete(route('admin.schedules.notes.destroy', [$this->mine, $note]))->assertForbidden();

        Role::findByName('trainer')->revokePermissionTo('client_notes.view');
        $this->actingAs($this->trainer)->get(route('admin.schedules.notes.index', $this->mine))->assertForbidden();
    }

    public function test_trainers_get_view_add_and_edit_but_not_delete_by_default(): void
    {
        $role = Role::findByName('trainer');

        $this->assertTrue($role->hasPermissionTo('client_notes.view'));
        $this->assertTrue($role->hasPermissionTo('client_notes.create'));
        $this->assertTrue($role->hasPermissionTo('client_notes.edit'));
        $this->assertFalse($role->hasPermissionTo('client_notes.delete'));
        $this->assertTrue(Role::findByName('admin')->hasPermissionTo('client_notes.delete'));
        $this->assertFalse(Role::findByName('customer')->hasPermissionTo('client_notes.view'));
    }

    public function test_the_schedule_page_shows_the_latest_notes_and_links_to_all(): void
    {
        foreach (range(1, 4) as $i) {
            $this->note($this->mine, null, ['noted_on' => "2026-11-0{$i}", 'body' => "Note number {$i}"]);
        }
        $this->note($this->mine, null, ['type' => 'injury', 'noted_on' => '2026-11-10', 'body' => 'Wrist sprain this week']);

        $this->actingAs($this->trainer)->get(route('admin.schedules.show', $this->mine))
            ->assertOk()
            ->assertSee('Wrist sprain this week')->assertSee('Note number 4')->assertSee('Note number 3')
            ->assertDontSee('Note number 1')
            ->assertSee(route('admin.schedules.notes.index', $this->mine), false);
    }

    public function test_the_schedule_page_hides_notes_without_the_view_permission(): void
    {
        $this->note($this->mine, null, ['body' => 'Hidden from view']);
        Role::findByName('trainer')->revokePermissionTo('client_notes.view');

        $this->actingAs($this->trainer)->get(route('admin.schedules.show', $this->mine))->assertOk()->assertDontSee('Hidden from view');
    }
}
