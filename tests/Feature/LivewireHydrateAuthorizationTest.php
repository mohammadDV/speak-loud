<?php

use App\Models\Conversation;
use App\Models\Language;
use App\Models\Message;
use App\Models\Schedule;
use App\Models\ScheduleRecurringRule;
use App\Models\User;
use App\Models\UserProfile;
use App\Support\ScheduleDescription;
use Livewire\Volt\Volt;

function hydrateAuthLanguage(): Language
{
    return Language::where('code', 'en')->first()
        ?? Language::create(['code' => 'en', 'name_en' => 'English', 'name_native' => 'English', 'is_active' => true]);
}

function hydrateAuthUser(string $email, string $username): User
{
    $user = User::factory()->create([
        'email' => $email,
        'email_verified_at' => now(),
    ]);

    UserProfile::create([
        'user_id' => $user->id,
        'username' => $username,
        'profile_slug' => $username,
        'display_name' => $username,
    ]);

    return $user;
}

test('schedule show allows outsiders to view active slots but hides host-only title', function () {
    $host = hydrateAuthUser('hydrate-host@speakloudmate.test', 'hydratehost');
    $outsider = hydrateAuthUser('hydrate-outsider@speakloudmate.test', 'hydrateoutsider');

    $schedule = Schedule::create([
        'user_id' => $host->id,
        'title' => 'Host-only private title',
        'description' => ScheduleDescription::EXAMPLES[0],
        'type' => 'recurring',
        'language_id' => hydrateAuthLanguage()->id,
        'max_participants' => 2,
        'status' => 'active',
    ]);

    ScheduleRecurringRule::create([
        'schedule_id' => $schedule->id,
        'day_of_week' => 'Mon',
        'start_time' => '18:00:00',
        'end_time' => '19:00:00',
    ]);

    // Active slots are publicly viewable (Discover "View details"); title/chat stay private.
    $this->actingAs($outsider)
        ->get(route('schedules.show', $schedule))
        ->assertOk()
        ->assertDontSee('Host-only private title');

    $this->actingAs($outsider)
        ->get(route('schedules.show', Schedule::create([
            'user_id' => $host->id,
            'title' => 'Inactive slot',
            'description' => ScheduleDescription::EXAMPLES[0],
            'type' => 'recurring',
            'language_id' => hydrateAuthLanguage()->id,
            'max_participants' => 2,
            'status' => 'inactive',
        ])))
        ->assertForbidden();
});

test('messages show forbids non participants', function () {
    $alice = hydrateAuthUser('hydrate-alice@speakloudmate.test', 'hydratealice');
    $bob = hydrateAuthUser('hydrate-bob@speakloudmate.test', 'hydratebob');
    $eve = hydrateAuthUser('hydrate-eve@speakloudmate.test', 'hydrateeve');

    $conversation = Conversation::create([
        'type' => 'direct',
        'user_a_id' => min($alice->id, $bob->id),
        'user_b_id' => max($alice->id, $bob->id),
    ]);

    $this->actingAs($eve)
        ->get(route('messages.show', $conversation->id))
        ->assertForbidden();

    Volt::actingAs($eve)
        ->test('messages.show', ['id' => $conversation->id])
        ->assertForbidden();
});

test('messages show actions stay authorized for participants', function () {
    $alice = hydrateAuthUser('hydrate-alice2@speakloudmate.test', 'hydratealice2');
    $bob = hydrateAuthUser('hydrate-bob2@speakloudmate.test', 'hydratebob2');

    $conversation = Conversation::create([
        'type' => 'direct',
        'user_a_id' => min($alice->id, $bob->id),
        'user_b_id' => max($alice->id, $bob->id),
    ]);

    Volt::actingAs($alice)
        ->test('messages.show', ['id' => $conversation->id])
        ->assertOk()
        ->set('newMessage', 'Hydrate auth hello')
        ->call('sendMessage')
        ->assertSee('Hydrate auth hello');
});

test('messages index cannot open another users conversation', function () {
    $alice = hydrateAuthUser('hydrate-alice3@speakloudmate.test', 'hydratealice3');
    $bob = hydrateAuthUser('hydrate-bob3@speakloudmate.test', 'hydratebob3');
    $eve = hydrateAuthUser('hydrate-eve3@speakloudmate.test', 'hydrateeve3');

    $conversation = Conversation::create([
        'type' => 'direct',
        'user_a_id' => min($alice->id, $bob->id),
        'user_b_id' => max($alice->id, $bob->id),
    ]);

    Message::create([
        'conversation_id' => $conversation->id,
        'sender_id' => $bob->id,
        'body' => 'Secret DM body',
    ]);

    Volt::actingAs($eve)
        ->test('messages.index')
        ->call('selectConversation', $conversation->id)
        ->assertSet('activeConversation', null)
        ->assertDontSee('Secret DM body');
});
