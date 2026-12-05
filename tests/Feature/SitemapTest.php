<?php

use App\Models\Game;

test('the sitemap lists only the public pages', function () {
    $response = $this->get(route('sitemap'))->assertOk();

    expect($response->headers->get('Content-Type'))->toContain('application/xml');

    $xml = simplexml_load_string($response->getContent());
    expect($xml)->not->toBeFalse();

    $xml->registerXPathNamespace('s', 'http://www.sitemaps.org/schemas/sitemap/0.9');
    $locs = array_map('strval', $xml->xpath('//s:url/s:loc'));
    expect($locs)->toEqualCanonicalizing([route('home'), route('create-game'), route('help'), route('privacy')]);
});

test('the sitemap never lists games or the admin', function () {
    $game = Game::create([
        'code' => Game::generateCode(),
        'name' => 'Test Game',
        'status' => 'waiting',
    ]);

    $this->get(route('sitemap'))->assertOk()
        ->assertDontSee($game->code)
        ->assertDontSee('/game/')
        ->assertDontSee('/join/')
        ->assertDontSee('/watch/')
        ->assertDontSee(url(config('app.admin_path')) . '<', false)
        ->assertDontSee(url(config('app.admin_path')) . '/', false);
});

test('robots.txt points to the sitemap', function () {
    $response = $this->get('/robots.txt')->assertOk()->assertSee('Sitemap: ' . route('sitemap'), false);

    expect($response->headers->get('Content-Type'))->toContain('text/plain');
});

test('robots.txt keeps crawlers out of games but does not reveal the admin path', function () {
    $response = $this->get('/robots.txt')->assertOk()
        ->assertSee("Disallow: /game/\n", false)
        ->assertSee("Disallow: /join/\n", false)
        ->assertSee("Disallow: /watch/\n", false)
        ->assertDontSee('/' . config('app.admin_path'), false);

    // The comment in the template must not end up in the file
    expect($response->getContent())->toStartWith('User-agent: *');
});
