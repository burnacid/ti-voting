{{-- Search engine and link preview tags for the public pages. Expects $title and $description --}}
<meta name="description" content="{{ $description }}">
<link rel="canonical" href="{{ url()->current() }}">
<meta property="og:type" content="website">
<meta property="og:site_name" content="TI4 Hidden Agenda">
<meta property="og:title" content="{{ $title }}">
<meta property="og:description" content="{{ $description }}">
<meta property="og:url" content="{{ url()->current() }}">
<meta property="og:image" content="{{ asset('app-icons/icon-512.png') }}">
<meta property="og:image:alt" content="TI4 Hidden Agenda logo">
<meta name="twitter:card" content="summary">
