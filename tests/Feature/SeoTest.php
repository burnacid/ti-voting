<?php

use App\Events\TriggerRefresh;
use Illuminate\Support\Facades\Event;

beforeEach(function () {
    Event::fake([TriggerRefresh::class]);
});

test('public pages have a description, canonical url and link preview tags', function (string $route) {
    $this->get(route($route))->assertOk()
        ->assertSee('<meta name="description" content="', false)
        ->assertSee('<link rel="canonical" href="' . route($route) . '">', false)
        ->assertSee('<meta property="og:title"', false)
        ->assertSee('<meta property="og:image" content="' . asset('app-icons/icon-512.png') . '">', false)
        ->assertDontSee('noindex', false);
})->with(['home', 'create-game', 'help', 'privacy']);

test('the home page describes the site as a web application', function () {
    $html = $this->get(route('home'))->assertOk()->getContent();

    preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $html, $match);
    $data = json_decode($match[1] ?? '', true);

    expect($data)->toMatchArray([
        '@type' => 'WebApplication',
        'name' => 'TI4 Hidden Agenda',
        'url' => route('home'),
        'isAccessibleForFree' => true,
    ]);
});

test('game, join and rejoin pages are kept out of search engines', function () {
    [$game, $speaker] = makeGame();

    $this->withSession(['player_token' => $speaker->session_token])
        ->get(route('game.show', $game->code))
        ->assertOk()->assertSee('<meta name="robots" content="noindex, nofollow">', false);

    $this->get(route('join-group', $game->code))
        ->assertOk()->assertSee('<meta name="robots" content="noindex, nofollow">', false);

    $this->get(route('game.rejoin', $game->code))
        ->assertOk()->assertSee('<meta name="robots" content="noindex, nofollow">', false);
});
