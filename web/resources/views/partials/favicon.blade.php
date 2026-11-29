{{-- Browser tab / home-screen / share-card images (the Doctor Around mark). Built by scripts/build-brand.php; files live in public/: favicon.ico, favicon-32.png, favicon-96.png, apple-touch-icon.png, icon-192.png, icon-512.png, brand/og-image.png --}}
<link rel="icon" href="{{ asset('favicon-32.png') }}" type="image/png" sizes="32x32">
<link rel="icon" href="{{ asset('favicon-96.png') }}" type="image/png" sizes="96x96">
<link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
<link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">
<meta name="theme-color" content="#1d63e6">
<meta property="og:site_name" content="{{ config('app.name') }}">
<meta property="og:image" content="{{ asset('brand/og-image.png') }}">
