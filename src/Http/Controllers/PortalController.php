<?php

declare(strict_types=1);

namespace Magna\Dms\Http\Controllers;

use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Serves the built web portal.
 *
 * The bundle is committed under public/app, so a Magna install runs the portal
 * without Node. Every path under /dms returns the same index.html and Vue Router
 * takes it from there, which is what makes a deep link survive a refresh.
 */
final class PortalController extends Controller
{
    private const ASSET_TYPES = [
        'html' => 'text/html; charset=UTF-8',
        'js' => 'text/javascript',
        'css' => 'text/css',
        'svg' => 'image/svg+xml',
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'webp' => 'image/webp',
        'ico' => 'image/x-icon',
        'woff2' => 'font/woff2',
        'json' => 'application/json',
        'txt' => 'text/plain',
    ];

    public function index(): Response
    {
        $index = $this->publicPath('index.html');

        abort_unless(
            is_file($index),
            HttpResponse::HTTP_NOT_FOUND,
            'The portal has not been built. Run npm run build in resources/app.',
        );

        return response((string) file_get_contents($index))
            ->header('Content-Type', 'text/html; charset=UTF-8')
            // The shell names hashed assets, so it must never be cached.
            ->header('Cache-Control', 'no-store, must-revalidate')
            ->header('Content-Security-Policy', self::contentSecurityPolicy());
    }

    /**
     * What the page may load and who may frame it. Every source is one the bundle
     * uses: Google Fonts, `blob:` for previews (a document is fetched with the
     * bearer token and handed to an <iframe> as an object URL, because an iframe
     * pointed at the API would arrive without it), and inline styles, which Vue
     * needs. Scripts get no such allowance.
     */
    private static function contentSecurityPolicy(): string
    {
        return implode('; ', [
            "default-src 'self'",
            "script-src 'self'",
            "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com",
            "font-src 'self' data: https://fonts.gstatic.com",
            "img-src 'self' data: blob:",
            "media-src 'self' blob:",
            "frame-src 'self' blob:",
            "connect-src 'self'",
            "frame-ancestors 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "object-src 'none'",
        ]);
    }

    /** Anything inside the built bundle: hashed assets and icons. */
    public function asset(string $path): BinaryFileResponse
    {
        $real = realpath($this->publicPath($path));
        $root = realpath($this->publicPath(''));

        // realpath resolves any ".." before this comparison, so nothing outside
        // the bundle directory can be reached; the separator on the root stops a
        // sibling directory whose name merely starts with the bundle's.
        abort_if(
            $real === false || $root === false
                || ($real !== $root && ! str_starts_with($real, $root.DIRECTORY_SEPARATOR)),
            HttpResponse::HTTP_NOT_FOUND,
        );

        $extension = strtolower(pathinfo($real, PATHINFO_EXTENSION));

        abort_unless(array_key_exists($extension, self::ASSET_TYPES), HttpResponse::HTTP_NOT_FOUND);

        return response()->file($real, [
            'Content-Type' => self::ASSET_TYPES[$extension],
            'Cache-Control' => str_starts_with($path, 'assets/')
                ? 'public, max-age=31536000, immutable'
                : 'no-cache',
        ]);
    }

    private function publicPath(string $path): string
    {
        return rtrim(dirname(__DIR__, 3).'/public/app/'.$path, '/');
    }
}
