@php
    $items = [
        ['route' => 'profile', 'label' => 'Profile', 'active' => request()->routeIs('profile'), 'tour' => null],
        ['route' => 'profile.edit', 'label' => 'Edit profile', 'active' => request()->routeIs('profile.edit'), 'tour' => 'profile-edit'],
        ['route' => 'profile.security', 'label' => 'Security', 'active' => request()->routeIs('profile.security'), 'tour' => null],
        ['route' => 'tickets.index', 'label' => 'Support', 'active' => request()->routeIs('tickets.*'), 'tour' => null],
    ];
@endphp

<nav class="hidden md:flex flex-wrap gap-2" aria-label="Profile menu">
    @foreach ($items as $item)
        <flux:button
            href="{{ route($item['route']) }}"
            wire:navigate
            size="sm"
            variant="{{ $item['active'] ? 'primary' : 'ghost' }}"
            :data-tour="$item['tour']"
        >
            {{ $item['label'] }}
        </flux:button>
    @endforeach

    @if (\App\Support\ProductTour::isAvailableFor(auth()->user()))
        <flux:button type="button" size="sm" variant="ghost" data-product-tour-start="{{ route('profile') }}">
            Take the tour
        </flux:button>
    @endif

    {{ $slot }}
</nav>
