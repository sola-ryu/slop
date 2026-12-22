<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SLOP</title>
    <style>
        body {
            font-family: system-ui, -apple-system, sans-serif;
            max-width: 640px;
            margin: 4rem auto;
            padding: 0 1.5rem;
            line-height: 1.6;
            color: #1a1a1a;
            background: #fafafa;
        }
        h1 { font-size: 2.5rem; margin-bottom: 0.25rem; }
        .tagline { color: #666; font-size: 1.1rem; margin-bottom: 2rem; }
        code { background: #eee; padding: 0.15em 0.4em; border-radius: 4px; font-size: 0.9em; }
        a { color: #0066cc; }
        .footer { margin-top: 3rem; font-size: 0.85rem; color: #888; }
    </style>
</head>
<body>
    <?= $content ?>
    <p class="footer">Built with pure PHP. No bloat. Just slop.</p>
</body>
</html>
