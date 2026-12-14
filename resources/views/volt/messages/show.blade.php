<?php

use App\Models\Conversation;
use function Livewire\Volt\{state, mount, title, hydrate};
use App\Repositories\Contracts\IMessageRepository;
use App\Support\Seo;

state([
    'conversation' => null,
    'messages'     => [],
    'newMessage'   => '',
]);

mount(function (int $id) {
    $conversation = Conversation::query()
        ->with(['userA.profile', 'userB.profile'])
        ->find($id);

    if (! $conversation) {
        abort(404);
    }

    $this->authorize('view', $conversation);

    if ($conversation->isScheduleGroup()) {
        $conversation->loadMissing('schedule');
        $this->redirect(route('schedules.show', $conversation->schedule), navigate: true);

        return;
    }

    $this->conversation = $conversation;
    $this->loadMessages();

    Seo::share([
        'seoTitle' => 'Conversation',
        'seoDescription' => 'SpeakLoudMate private conversation.',
        'seoUrl' => route('messages.show', $id),
        'seoRobots' => 'noindex, nofollow',
    ]);
});

hydrate(function () {
    if (! $this->conversation) {
        return;
    }

    $this->authorize('view', $this->conversation);
    $this->conversation->loadMissing(['userA.profile', 'userB.profile']);
});

title(fn () => Seo::pageTitle('Conversation'));

$loadMessages = function () {
    if (! $this->conversation) {
        abort(403);
    }

    $this->authorize('view', $this->conversation);

    $messages = app(IMessageRepository::class);
    $this->messages = $messages->forConversation($this->conversation->id);
    $messages->markRead($this->conversation->id, auth()->id());
};

$sendMessage = function () {
    if (! trim($this->newMessage) || ! $this->conversation) {
        return;
    }

    $this->authorize('sendMessage', $this->conversation);

    $this->validate([
        'newMessage' => 'required|string|max:5000',
    ]);

    app(IMessageRepository::class)->create([
        'conversation_id' => $this->conversation->id,
        'sender_id'       => auth()->id(),
        'body'            => trim($this->newMessage),
    ]);

    $this->conversation->update(['last_message_at' => now()]);
    $this->newMessage = '';
    $this->loadMessages();
};

?>

<div class="flex flex-col h-[calc(100dvh-52px-3.5rem-env(safe-area-inset-bottom,0px))] md:h-[calc(100dvh-52px)] max-w-3xl mx-auto bg-[#FFF8F0]">
    @if ($conversation)
        @php
            $partnerUser = $conversation->user_a_id === auth()->id()
                ? $conversation->userB
                : $conversation->userA;
            $partnerAvatarUrl = $partnerUser?->profile?->profileImageUrl();
        @endphp

        <div class="flex items-center gap-3 px-4 py-3 border-b border-[#3D2B1F]/10 shrink-0">
            <a href="{{ route('messages') }}" wire:navigate class="text-sm font-medium text-[#FF8C42] hover:underline shrink-0">← Chats</a>
            @if ($partnerAvatarUrl)
                <img
                    src="{{ $partnerAvatarUrl }}"
                    alt="Profile picture of {{ $partnerUser?->profile?->display_name ?? 'User' }}"
                    class="w-9 h-9 rounded-full object-cover ring-2 ring-[#FFF8F0] shrink-0"
                >
            @else
                <div class="w-9 h-9 rounded-full bg-[#FF8C42] flex items-center justify-center text-white font-bold text-sm shrink-0">
                    {{ strtoupper(substr($partnerUser?->profile?->display_name ?? '?', 0, 1)) }}
                </div>
            @endif
            <div class="min-w-0">
                <p class="font-semibold text-[#3D2B1F] text-sm truncate">{{ $partnerUser?->profile?->display_name ?? 'User' }}</p>
            </div>
        </div>

        <div class="flex-1 overflow-y-auto p-4 md:p-6 space-y-4">
            @forelse ($messages as $msg)
                <div class="flex {{ $msg->sender_id === auth()->id() ? 'justify-end' : 'justify-start' }}">
                    <div class="max-w-[85%] sm:max-w-sm px-4 py-2 rounded-2xl text-sm break-words {{ $msg->sender_id === auth()->id() ? 'bg-[#FF8C42] text-white' : 'bg-[#FFF0E0] text-[#3D2B1F]' }}">
                        {{ $msg->body }}
                    </div>
                </div>
            @empty
                <p class="text-center text-[#3D2B1F]/40 text-sm">No messages yet.</p>
            @endforelse
        </div>

        <div class="p-3 md:p-4 border-t border-[#3D2B1F]/10 flex gap-2 md:gap-3 shrink-0">
            <flux:textarea wire:model="newMessage" placeholder="Type a message..." rows="1" class="flex-1" />
            <flux:button wire:click="sendMessage" variant="primary">Send</flux:button>
        </div>
    @else
        <div class="flex-1 flex items-center justify-center text-[#3D2B1F]/40">
            Conversation not found.
        </div>
    @endif
</div>
