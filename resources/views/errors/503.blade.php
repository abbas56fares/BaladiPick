<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>BaladiPick is being updated</title>
    <style>
        /*
         * This page is served while the application is down for maintenance, so
         * the built stylesheet may not be available. Everything it needs is
         * inline, in the project's own palette.
         */
        body {
            margin: 0;
            min-height: 100vh;
            display: grid;
            place-items: center;
            padding: 1.5rem;
            background: #f4f5f1;
            color: #14241b;
            font-family: Archivo, ui-sans-serif, system-ui, -apple-system, 'Segoe UI', sans-serif;
            -webkit-font-smoothing: antialiased;
        }
        .card {
            max-width: 32rem;
            background: #fff;
            border: 1px solid #dce3db;
            border-radius: 12px;
            padding: 2rem;
        }
        .mark {
            display: inline-grid;
            place-items: center;
            width: 2.25rem;
            height: 2.25rem;
            border-radius: 8px;
            background: #f2c14e;
            color: #10261c;
            font-weight: 800;
            font-size: 0.8125rem;
        }
        h1 { font-size: 1.6rem; font-weight: 800; letter-spacing: -0.03em; margin: 1.25rem 0 0.5rem; }
        p { color: #4e6356; line-height: 1.55; margin: 0 0 0.75rem; }
        .hint { color: #7f9387; font-size: 0.8125rem; margin: 0; }
    </style>
</head>
<body>
    <div class="card">
        <span class="mark">BP</span>
        <h1>BaladiPick is being updated</h1>
        <p>The app is down for a few minutes while a change goes out. Orders already in progress are not affected —
            nothing is lost.</p>
        <p class="hint">Reload this page shortly. If it is still down in ten minutes, something went wrong with the
            update rather than with your connection.</p>
    </div>
</body>
</html>
