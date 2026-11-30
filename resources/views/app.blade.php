<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}"  @class(['dark' => ($appearance ?? 'system') == 'dark'])>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        {{-- Inline script to detect system dark mode preference and custom primary color, applying them immediately --}}
        <script>
            (function() {
                const appearance = '{{ $appearance ?? "system" }}';

                if (appearance === 'system') {
                    const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;

                    if (prefersDark) {
                        document.documentElement.classList.add('dark');
                    }
                } else if (appearance === 'dark') {
                    document.documentElement.classList.add('dark');
                }

                // Apply custom primary color from cookie or localStorage
                let customColor = '{{ $primaryColor ?? "" }}';
                if (!customColor) {
                    try {
                        customColor = localStorage.getItem('custom_primary_color') || '';
                    } catch (e) {}
                }
                if (customColor && customColor.startsWith('#')) {
                    document.documentElement.style.setProperty('--primary', customColor);
                    document.documentElement.style.setProperty('--ring', customColor);
                    document.documentElement.style.setProperty('--sidebar-primary', customColor);
                    document.documentElement.style.setProperty('--color-primary', customColor);
                    document.documentElement.style.setProperty('--color-ring', customColor);
                    
                    const hex = customColor.replace('#', '');
                    const r = parseInt(hex.substring(0, 2), 16) || 0;
                    const g = parseInt(hex.substring(2, 4), 16) || 0;
                    const b = parseInt(hex.substring(4, 6), 16) || 0;
                    const yiq = (r * 299 + g * 587 + b * 114) / 1000;
                    const fg = yiq >= 150 ? '#0a0a0a' : '#ffffff';
                    document.documentElement.style.setProperty('--primary-foreground', fg);
                    document.documentElement.style.setProperty('--sidebar-primary-foreground', fg);
                    document.documentElement.style.setProperty('--color-primary-foreground', fg);
                }
            })();
        </script>

        {{-- Inline style to set the HTML background color based on our theme in app.css --}}
        <style>
            html {
                background-color: oklch(1 0 0);
            }

            html.dark {
                background-color: oklch(0.145 0 0);
            }
        </style>

        <link rel="icon" href="/favicon.ico" sizes="any">
        <link rel="icon" href="/favicon.svg" type="image/svg+xml">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">

        @fonts

        @vite(['resources/css/app.css', 'resources/js/app.ts', "resources/js/pages/{$page['component']}.vue"])
        <x-inertia::head>
            <title>{{ config('app.name', 'Laravel') }}</title>
        </x-inertia::head>
    </head>
    <body class="font-sans antialiased">
        <x-inertia::app />
    </body>
</html>
