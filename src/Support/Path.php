<?php

namespace Anikeen\Support;

class Path
{
    /**
     * A request path with its variable segments URL-encoded, e.g.
     * `Path::format('v1/client/products/%s/price', $id)`: an id with `/`, `?` or `#`
     * stays one segment instead of reaching another endpoint. `.` and `..` are encoded
     * too (`%2E`), so the base-URI resolution can't treat them as dot segments.
     */
    public static function format(string $format, string|int|null ...$segments): string
    {
        return sprintf($format, ...array_map(self::segment(...), $segments));
    }

    private static function segment(string|int|null $segment): string
    {
        $segment = (string) $segment;

        return $segment === '.' || $segment === '..'
            ? str_repeat('%2E', strlen($segment))
            : rawurlencode($segment);
    }
}
