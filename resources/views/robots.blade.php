{{-- Served at /robots.txt. The admin path is left out on purpose: listing it here would make a renamed path public, its pages send noindex instead --}}
User-agent: *
Disallow: /game/
Disallow: /join/
Disallow: /watch/
Disallow: /my-games/

Sitemap: {{ route('sitemap') }}
