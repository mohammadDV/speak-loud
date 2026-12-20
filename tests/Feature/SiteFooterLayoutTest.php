<?php

test('app pages keep footer bottom padding on desktop', function (string $route) {
    $this->get(route($route))
        ->assertOk()
        ->assertSee('pb-20 md:pb-8', false)
        ->assertDontSee('pb-20 md:pb-0', false);
})->with([
    'faq' => 'faq.index',
    'learn' => 'learn.index',
]);

test('footer stays stacked until the schedule button is hidden', function () {
    $this->get(route('faq.index'))
        ->assertOk()
        ->assertSee('max-md:pe-20', false)
        ->assertSee('md:flex-row', false)
        ->assertDontSee('sm:flex-row', false);
});
