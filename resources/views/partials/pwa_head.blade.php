{{-- Installable app (PWA): manifest, icons and phone status bar --}}
<link rel="manifest" href="/manifest.webmanifest">
<meta name="theme-color" content="#1A2358">
{{-- The app is designed light only: stop phone browsers (Chrome "auto dark", Samsung Internet)
     from repainting it in their own dark colours, which made text hard to read. --}}
<meta name="color-scheme" content="only light">
<meta name="supported-color-schemes" content="light">
<link rel="apple-touch-icon" href="/icons/apple-touch-icon.png">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black">
<meta name="apple-mobile-web-app-title" content="Family Friends">
