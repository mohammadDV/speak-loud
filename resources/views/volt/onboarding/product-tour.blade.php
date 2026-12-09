<?php

use App\Actions\MarkProductTourSeen;
use App\Support\ProductTour;
use function Livewire\Volt\{on, with};

with(function () {
    $user = auth()->user();

    return [
        'autostart' => ProductTour::shouldAutoStartFor($user),
        'config' => $user ? ProductTour::config($user) : null,
    ];
});

$markSeen = function (MarkProductTourSeen $action): void {
    $user = auth()->user();

    if ($user !== null) {
        $action->execute($user);
    }
};

on(['product-tour-finished' => 'markSeen']);

?>

{{-- Carries the tour definition to resources/js/product-tour.js, which renders it. --}}
<div
    hidden
    data-product-tour
    data-autostart="{{ $autostart ? 'true' : 'false' }}"
    @if ($config) data-config="{{ json_encode($config) }}" @endif
></div>
