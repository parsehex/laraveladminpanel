<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * The site is moving to a new address. While the old and new instances share a database, the old one sets
 * APP_MOVED_TO_URL and its signed-in users see a banner linking to the same page at the new address
 * (same database, so the same paths and IDs work there).
 */
class SiteMove
{
    /**
     * The new address without a trailing slash, or null when no move is configured.
     */
    public static function destination(): ?string
    {
        $destination = config('app.moved_to_url');

        return filled($destination) ? rtrim((string) $destination, '/') : null;
    }

    public static function destinationHost(): ?string
    {
        $host = parse_url((string) self::destination(), PHP_URL_HOST);

        return is_string($host) && $host !== '' ? $host : null;
    }

    /**
     * The current page at the new address, or null when no move is configured or this already is the new address.
     */
    public static function urlFor(Request $request): ?string
    {
        $destinationHost = self::destinationHost();

        if ($destinationHost === null || strcasecmp($destinationHost, $request->getHost()) === 0) {
            return null;
        }

        return self::destination().$request->getRequestUri();
    }
}
