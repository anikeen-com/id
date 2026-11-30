<?php

namespace Anikeen\Support;

class Path
{
    /**
     * A request path with its variable segments URL-encoded, e.g.
     * `Path::format('v1/client/products/%s/price', $id)`: an id with `/`, `?` or `#`
     * stays one segment instead of reaching another endpoint.
     */
    public static function format(string $format, string|int|null ...$segments): string
    {
        return sprintf($format, ...array_map(fn (string|int|null $segment): string => rawurlencode((string) $segment), $segments));
    }
}
