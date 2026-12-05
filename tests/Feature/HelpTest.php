<?php

test('the help page is linked in the footer', function () {
    $this->get('/')->assertOk()->assertSee(route('help'));
});

test('the help page shows the FAQ', function () {
    $this->get(route('help'))->assertOk()
        ->assertSee('Help & FAQ', false)
        ->assertSee('How do I vote?')
        ->assertSee('Can someone watch without playing?');
});

test('the help page shows the configured retention period', function () {
    config(['app.game_retention_days' => 9]);

    $this->get(route('help'))->assertOk()->assertSee('after 9 days without any activity');
});
