<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>DocuMind AI — Intelligent Document Search</title>

    @include('partials.head-icons')

    <script>
        (function () {
            let preference = 'light';

            try {
                preference =
                    localStorage.getItem('documind-theme')
                    || 'light';
            } catch {}

            if (!['light', 'dark', 'system'].includes(preference)) {
                preference = 'light';
            }

            const theme = preference === 'system'
                ? (
                    window.matchMedia(
                        '(prefers-color-scheme: dark)'
                    ).matches
                        ? 'dark'
                        : 'light'
                )
                : preference;

            document.documentElement.dataset.theme = theme;
            document.documentElement.style.colorScheme = theme;
        })();
    </script>

    <style>
        html[data-theme="dark"] {
            background: #09090B;
            color: #FAFAFA;
        }
    </style>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body>
    <div id="app"></div>
</body>
</html>
