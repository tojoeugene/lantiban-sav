@php($appearance = request()->cookie('appearance'))
<!DOCTYPE html>
<html lang="fr" @class(['dark' => $appearance === 'dark', 'light' => $appearance === 'light'])>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>@yield('message') · {{ config('app.name', 'Lantiban SAV') }}</title>
        <link rel="icon" href="/megaphone.png" type="image/png">
        {{-- Page autonome (sans Vite) aux couleurs de DESIGN.md. --}}
        <style>
            :root {
                --background: #F5F5F2; --foreground: #1A1D21; --card: #FFFFFF;
                --border: #E2E3DF; --muted-foreground: #5B6470;
                --primary: #2F6CA3; --primary-foreground: #FFFFFF;
            }
            html.dark {
                --background: #16191D; --foreground: #E6E8EB; --card: #1E2227;
                --border: #2E343B; --muted-foreground: #9AA3AE;
                --primary: #7FB3E0; --primary-foreground: #0B1A28;
            }
            @media (prefers-color-scheme: dark) {
                html:not(.light) {
                    --background: #16191D; --foreground: #E6E8EB; --card: #1E2227;
                    --border: #2E343B; --muted-foreground: #9AA3AE;
                    --primary: #7FB3E0; --primary-foreground: #0B1A28;
                }
            }
            * { box-sizing: border-box; margin: 0; }
            body {
                min-height: 100vh; display: grid; place-items: center; padding: 24px;
                background: var(--background); color: var(--foreground);
                font: 14px/1.45 system-ui, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            }
            main {
                width: 380px; max-width: 100%; padding: 28px; text-align: center;
                background: var(--card); border: 1px solid var(--border); border-radius: 8px;
            }
            img { width: 40px; height: 40px; object-fit: contain; }
            h1 { margin: 16px 0 20px; font-size: 18px; font-weight: 600; line-height: 1.25; }
            a {
                display: inline-flex; align-items: center; min-height: 36px; padding: 0 16px;
                border-radius: 8px; background: var(--primary); color: var(--primary-foreground);
                font-weight: 500; text-decoration: none;
            }
            a:focus-visible { outline: 3px solid var(--primary); outline-offset: 2px; }
        </style>
    </head>
    <body>
        <main>
            <img src="/megaphone.png" alt="">
            <h1>@yield('message')</h1>
            <a href="/">Retour au tableau de bord</a>
        </main>
    </body>
</html>
