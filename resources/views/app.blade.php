<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="color-scheme" content="light">

        {{-- Light mode saja (docs/05-ui-spec.md §1.1); latar awal mengikuti token --background. --}}
        <style>
            html {
                background-color: #f5f7fa;
                color-scheme: light;
            }
        </style>

        @php
            $gtmConfig = $page['props']['gtm'] ?? null;
            $gtmContainerId = is_array($gtmConfig)
                && ($gtmConfig['enabled'] ?? false) === true
                && is_string($gtmConfig['container_id'] ?? null)
                && preg_match('/^GTM-[A-Z0-9]{7}$/', $gtmConfig['container_id']) === 1
                ? $gtmConfig['container_id']
                : null;

            $metaPixelConfig = $page['props']['metaPixel'] ?? null;
            $metaPixelId = is_array($metaPixelConfig)
                && ($metaPixelConfig['enabled'] ?? false) === true
                && is_string($metaPixelConfig['pixel_id'] ?? null)
                && preg_match('/^[0-9]{10,20}$/', $metaPixelConfig['pixel_id']) === 1
                ? $metaPixelConfig['pixel_id']
                : null;
        @endphp

        @if ($gtmContainerId !== null)
            <!-- Google Tag Manager -->
            <script>(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src='https://www.googletagmanager.com/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);})(window,document,'script','dataLayer',@json($gtmContainerId));</script>
            <!-- End Google Tag Manager -->
        @endif

        @if ($metaPixelId !== null)
            <!-- Meta Pixel Code -->
            <script>
                !function(f,b,e,v,n,t,s)
                {if(f.fbq)return;n=f.fbq=function(){n.callMethod?
                n.callMethod.apply(n,arguments):n.queue.push(arguments)};
                if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';
                n.queue=[];t=b.createElement(e);t.async=!0;
                t.src=v;s=b.getElementsByTagName(e)[0];
                s.parentNode.insertBefore(t,s)}(window, document,'script',
                'https://connect.facebook.net/en_US/fbevents.js');
                fbq('init', @json($metaPixelId));
            </script>
            <!-- End Meta Pixel Code -->
        @endif

        <link rel="icon" href="/favicon.ico" sizes="any">
        <link rel="icon" href="/favicon.svg" type="image/svg+xml">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">

        @fonts

        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/app.tsx', "resources/js/pages/{$page['component']}.tsx"])
        <x-inertia::head>
            <title>{{ config('app.name', 'Form Builder Almira') }}</title>
        </x-inertia::head>
    </head>
    <body class="font-sans antialiased">
        @if ($gtmContainerId !== null)
            <!-- Google Tag Manager (noscript) -->
            <noscript><iframe src="https://www.googletagmanager.com/ns.html?id={{ $gtmContainerId }}" height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>
            <!-- End Google Tag Manager (noscript) -->
        @endif
        @if ($metaPixelId !== null)
            @if (($metaPixelConfig['page_view'] ?? false) === true)
                <!-- Meta Pixel (noscript PageView) -->
                <noscript><img height="1" width="1" style="display:none" src="https://www.facebook.com/tr?id={{ $metaPixelId }}&ev=PageView&noscript=1" alt="" /></noscript>
                <!-- End Meta Pixel (noscript PageView) -->
            @endif
        @endif
        <x-inertia::app />
    </body>
</html>
