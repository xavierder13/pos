<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The error page a browser gets for a client error (404 at /, /api, an unknown
 * path; 405; 429…). Deliberately neutral: the status and one sentence, no links,
 * no product name, no framework fingerprint. API clients (the SPA sends
 * Accept: application/json; curl sends any) keep getting JSON: see bootstrap/app.php.
 */
class ErrorPage
{
    private const TITLES = [
        404 => ['Page not found', 'The page you are looking for does not exist.'],
        405 => ['Method not allowed', 'This address does not accept that kind of request.'],
        419 => ['Page expired', 'Please go back and try again.'],
        429 => ['Too many requests', 'Please wait a moment and try again.'],
    ];

    public static function wanted(Request $request): bool
    {
        return $request->prefers(['application/json', 'text/html']) === 'text/html';
    }

    /** @param  array<string, string>  $headers */
    public static function response(int $status, array $headers = []): Response
    {
        [$title, $text] = self::TITLES[$status] ?? ['Something went wrong', 'The request could not be completed.'];

        return response(self::html($status, $title, $text), $status, $headers + [
            'Content-Type' => 'text/html; charset=utf-8',
            'Cache-Control' => 'no-store',
            'X-Robots-Tag' => 'noindex',
        ]);
    }

    private static function html(int $status, string $title, string $text): string
    {
        $title = e($title);
        $text = e($text);

        return <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>{$status} · {$title}</title>
<style>
  * { box-sizing: border-box; }
  html, body { height: 100%; margin: 0; }
  body { display: flex; align-items: center; justify-content: center; padding: 24px;
         background: #e9e4e0; color: #172a39; text-align: center;
         font: 16px/1.5 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; }
  .code { margin: 0; color: #172a39; font-size: clamp(72px, 18vw, 128px); font-weight: 800; line-height: 1;
          letter-spacing: -.04em; }
  .bar { width: 48px; height: 4px; margin: 20px auto; border-radius: 2px; background: #fc563c; }
  h1 { margin: 0 0 6px; font-size: 22px; }
  p { margin: 0; color: #6e7575; }
</style>
</head>
<body>
<main>
  <p class="code" aria-hidden="true">{$status}</p>
  <div class="bar"></div>
  <h1>{$title}</h1>
  <p>{$text}</p>
</main>
</body>
</html>
HTML;
    }
}
