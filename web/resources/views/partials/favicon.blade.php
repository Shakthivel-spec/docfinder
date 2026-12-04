{{-- Browser tab / home-screen / share-card images (the Engal Doctor mark). Built by scripts/build-brand.php. The ?v= number forces browsers to drop a cached older icon: raise it whenever the icons change. --}}
<link rel="icon" href="{{ asset('favicon-32.png').'?v=3' }}" type="image/png" sizes="32x32">
<link rel="icon" href="{{ asset('favicon-96.png').'?v=3' }}" type="image/png" sizes="96x96">
<link rel="icon" href="{{ asset('favicon.ico').'?v=3' }}" sizes="any">
<link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png').'?v=3' }}">
<meta name="theme-color" content="#0b7f76">
<meta property="og:site_name" content="{{ config('app.name') }}">
<meta property="og:image" content="{{ asset('brand/og-image.png') }}">
