<?php

namespace Tests\Feature\Admin;

use App\Enums\RoleName;
use App\Models\ClientMessage;
use App\Models\Membership;
use App\Models\MembershipPlan;
use App\Models\User;
use App\Notifications\ClientMessageNotification;
use Illuminate\Contracts\Notifications\Dispatcher;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/** Messages from a trainer to a client: sent from the client's page, read in "My messages", emailed too (T10). */
class ClientMessagesTest extends RbacTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-11-22 10:00', config('app.timezone')));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function trainer(): User
    {
        return $this->userWithRole(RoleName::Trainer);
    }

    private function clientOf(User $trainer, array $attributes = []): User
    {
        return $this->customer($attributes + ['trainer_id' => $trainer->id, 'name' => 'Priya Sharma']);
    }

    private function send(User $sender, User $client, string $body = 'Great work this week, keep it up!')
    {
        return $this->actingAs($sender)->post(route('admin.schedules.messages.store', $client), ['body' => $body]);
    }

    private function message(User $client, User $sender, array $overrides = []): ClientMessage
    {
        return ClientMessage::create($overrides + ['customer_id' => $client->id, 'sender_id' => $sender->id, 'body' => 'Keep going']);
    }

    // ---- sending -------------------------------------------------------------------------------------

    public function test_a_trainer_sends_a_message_to_their_client_who_is_emailed(): void
    {
        Notification::fake();
        $trainer = $this->trainer();
        $client = $this->clientOf($trainer);

        $this->send($trainer, $client)->assertRedirect(route('admin.schedules.messages.index', $client))->assertSessionHas('success');

        $message = ClientMessage::firstOrFail();
        $this->assertSame($client->id, $message->customer_id);
        $this->assertSame($trainer->id, $message->sender_id);
        $this->assertSame('Great work this week, keep it up!', $message->body);
        $this->assertNull($message->read_at);
        $this->assertEquals(now(), $message->emailed_at);
        Notification::assertSentTo($client, ClientMessageNotification::class, fn ($n) => $n->message->is($message));
    }

    public function test_the_email_carries_the_text_and_the_sender(): void
    {
        $trainer = $this->trainer();
        $trainer->update(['name' => 'Coach Ravi']);
        $client = $this->clientOf($trainer);
        $message = $this->message($client, $trainer, ['body' => "First line\nSecond line"]);

        $mail = (new ClientMessageNotification($message->load('sender')))->toMail($client);

        $this->assertSame('A message from Coach Ravi', $mail->subject);
        $this->assertContains('First line', $mail->introLines);
        $this->assertContains('Second line', $mail->introLines);
        $this->assertSame(route('my-messages'), $mail->actionUrl);
    }

    public function test_the_text_is_stored_encrypted_and_the_log_never_holds_it(): void
    {
        $trainer = $this->trainer();
        $client = $this->clientOf($trainer);

        $this->send($trainer, $client, 'Your knee scan sounded worrying')->assertSessionHasNoErrors();

        $raw = DB::table('client_messages')->value('body');
        $this->assertStringNotContainsString('knee scan', $raw);

        $log = \App\Models\AuditLog::where('subject_type', (new ClientMessage)->getMorphClass())->first();
        $this->assertNotNull($log);
        $this->assertStringNotContainsString('knee scan', json_encode($log->changes).$log->description);
    }

    public function test_a_failing_mail_does_not_undo_the_message(): void
    {
        $this->mock(Dispatcher::class)->shouldReceive('send')->andThrow(new \RuntimeException('mail server down'));
        $trainer = $this->trainer();
        $client = $this->clientOf($trainer);

        $this->send($trainer, $client)->assertSessionHasNoErrors()->assertSessionHas('success');

        $message = ClientMessage::firstOrFail();
        $this->assertNull($message->emailed_at);

        $this->actingAs($trainer)->get(route('admin.schedules.messages.index', $client))->assertOk()->assertSee('Email not sent');
    }

    public function test_the_message_needs_real_text(): void
    {
        $trainer = $this->trainer();
        $client = $this->clientOf($trainer);

        foreach ([null, '', 'hi', str_repeat('x', ClientMessage::MAX_LENGTH + 1)] as $body) {
            $this->actingAs($trainer)->post(route('admin.schedules.messages.store', $client), ['body' => $body])->assertSessionHasErrors('body');
        }

        $this->assertSame(0, ClientMessage::count());
    }

    public function test_a_blocked_client_cannot_be_messaged(): void
    {
        $trainer = $this->trainer();
        $client = $this->clientOf($trainer, ['is_active' => false]);

        $this->send($trainer, $client)->assertSessionHasErrors('body');
        $this->assertSame(0, ClientMessage::count());
    }

    // ---- who may send ---------------------------------------------------------------------------------

    public function test_a_trainer_cannot_message_someone_elses_client(): void
    {
        $mine = $this->trainer();
        $other = $this->trainer();
        $client = $this->clientOf($other);

        $this->actingAs($mine)->get(route('admin.schedules.messages.index', $client))->assertNotFound();
        $this->send($mine, $client)->assertNotFound();
        $this->assertSame(0, ClientMessage::count());
    }

    public function test_an_admin_can_message_any_client(): void
    {
        $client = $this->clientOf($this->trainer());

        $this->send($this->admin(), $client)->assertSessionHasNoErrors();

        $this->assertSame(1, ClientMessage::count());
    }

    public function test_only_customers_can_be_messaged(): void
    {
        $admin = $this->admin();
        $staff = $this->trainer();

        $this->actingAs($admin)->get(route('admin.schedules.messages.index', $staff))->assertNotFound();
        $this->send($admin, $staff)->assertNotFound();
    }

    public function test_a_customer_cannot_use_the_staff_pages(): void
    {
        $client = $this->customer();

        $this->actingAs($client)->get(route('admin.schedules.messages.index', $client))->assertForbidden();
        $this->send($client, $client)->assertForbidden();
        $this->assertSame(0, ClientMessage::count());
    }

    public function test_guests_are_sent_to_login(): void
    {
        $client = $this->customer();

        $this->get(route('admin.schedules.messages.index', $client))->assertRedirect(route('login'));
        $this->post(route('admin.schedules.messages.store', $client), ['body' => 'hello there'])->assertRedirect(route('login'));
    }

    public function test_a_viewer_without_the_send_permission_sees_the_history_but_cannot_send(): void
    {
        $trainer = $this->trainer();
        \Spatie\Permission\Models\Role::findByName('trainer')->revokePermissionTo('client_messages.create');
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        $client = $this->clientOf($trainer);
        $this->message($client, $this->admin(), ['body' => 'Welcome aboard']);

        $this->actingAs($trainer)->get(route('admin.schedules.messages.index', $client))
            ->assertOk()->assertSee('Welcome aboard')->assertDontSee('Send message');
        $this->send($trainer, $client)->assertForbidden();
    }

    public function test_the_seeder_gives_trainers_and_admins_the_message_permissions(): void
    {
        foreach ([$this->trainer(), $this->admin()] as $staff) {
            $this->assertTrue($staff->can('client_messages.view'));
            $this->assertTrue($staff->can('client_messages.create'));
        }

        $customer = $this->customer();
        $this->assertFalse($customer->can('client_messages.create'));
        $this->assertTrue($customer->can('my_messages.view'));
    }

    // ---- the staff page ---------------------------------------------------------------------------------

    public function test_the_page_lists_what_was_sent_and_whether_it_was_read(): void
    {
        $trainer = $this->trainer();
        $client = $this->clientOf($trainer);
        $this->message($client, $trainer, ['body' => 'Unread one']);
        $this->message($client, $trainer, ['body' => 'Read one', 'read_at' => now()->subHour()]);
        $this->message($this->clientOf($trainer, ['name' => 'Someone Else']), $trainer, ['body' => 'Not for this client']);

        $this->actingAs($trainer)->get(route('admin.schedules.messages.index', $client))
            ->assertOk()
            ->assertSee('Unread one')->assertSee('Read one')->assertSee('Not read yet')->assertSee('Read 1 hour ago')
            ->assertDontSee('Not for this client');
    }

    public function test_the_page_offers_starter_texts_with_the_clients_first_name(): void
    {
        $trainer = $this->trainer();

        $this->actingAs($trainer)->get(route('admin.schedules.messages.index', $this->clientOf($trainer)))
            ->assertOk()
            ->assertSee('We have not seen you')->assertSee('Well done')->assertSee('Plan reminder')
            ->assertSee('Hi Priya, we have not seen you', false);
    }

    public function test_the_schedule_page_links_to_the_messages(): void
    {
        $trainer = $this->trainer();
        $client = $this->clientOf($trainer);

        $this->actingAs($trainer)->get(route('admin.schedules.show', $client))
            ->assertOk()->assertSee(route('admin.schedules.messages.index', $client), false);
    }

    // ---- the client's inbox ---------------------------------------------------------------------------------

    public function test_a_client_reads_their_messages_newest_first_and_they_become_read(): void
    {
        $trainer = $this->trainer();
        $client = $this->clientOf($trainer);
        $old = $this->message($client, $trainer, ['body' => 'Older message', 'created_at' => now()->subDay()]);
        $new = $this->message($client, $trainer, ['body' => 'Newer message']);

        $this->actingAs($client)->get(route('my-messages'))
            ->assertOk()
            ->assertSeeInOrder(['Newer message', 'Older message'])
            ->assertSee('New');

        $this->assertNotNull($old->fresh()->read_at);
        $this->assertNotNull($new->fresh()->read_at);

        // The next visit shows them as ordinary, already-read messages.
        $this->actingAs($client)->get(route('my-messages'))->assertOk()->assertDontSee('ring-indigo-200', false);
    }

    public function test_a_client_only_sees_their_own_messages(): void
    {
        $trainer = $this->trainer();
        $mine = $this->clientOf($trainer);
        $other = $this->clientOf($trainer, ['name' => 'Other Person']);
        $this->message($other, $trainer, ['body' => 'Private to the other person']);
        $this->message($mine, $trainer, ['body' => 'For me']);

        $this->actingAs($mine)->get(route('my-messages'))->assertOk()->assertSee('For me')->assertDontSee('Private to the other person');

        $this->assertNull(ClientMessage::where('body', 'x')->first());
        $this->assertDatabaseHas('client_messages', ['customer_id' => $other->id, 'read_at' => null]);
    }

    public function test_an_empty_inbox_says_so(): void
    {
        $this->actingAs($this->customer())->get(route('my-messages'))->assertOk()->assertSee('No messages yet');
    }

    public function test_the_menu_shows_how_many_are_unread(): void
    {
        $trainer = $this->trainer();
        $client = $this->clientOf($trainer);
        $this->message($client, $trainer);
        $this->message($client, $trainer);
        $this->message($client, $trainer, ['read_at' => now()]);

        $this->actingAs($client)->get(route('my-fitness'))->assertOk()
            ->assertSee('My messages')->assertSee('bg-indigo-500/30', false);

        // Once read, the number goes away.
        $this->actingAs($client)->get(route('my-messages'));
        $this->actingAs($client)->get(route('my-fitness'))->assertOk()->assertDontSee('bg-indigo-500/30', false);
    }

    public function test_a_member_whose_membership_ended_can_still_read_messages(): void
    {
        $trainer = $this->trainer();
        $client = $this->clientOf($trainer);
        Membership::create([
            'customer_id' => $client->id,
            'plan_id' => MembershipPlan::factory()->create(['duration_days' => 30, 'grace_days' => 0])->id,
            'starts_on' => '2026-09-01', 'ends_on' => '2026-09-30', 'amount_paid' => 1000, 'payment_method' => 'cash',
        ]);
        $this->message($client, $trainer, ['body' => 'We miss you, come back soon']);

        $this->actingAs($client)->get(route('my-schedule'))->assertRedirect(route('my-membership'));
        $this->actingAs($client)->get(route('my-messages'))->assertOk()->assertSee('We miss you, come back soon');
    }

    public function test_a_member_waiting_for_approval_cannot_open_the_inbox(): void
    {
        $client = $this->customer(['kyc_status' => 'pending']);

        $this->actingAs($client)->get(route('my-messages'))->assertRedirect(route('kyc.status'));
    }

    public function test_the_inbox_needs_a_login(): void
    {
        $this->get(route('my-messages'))->assertRedirect(route('login'));
    }
}
