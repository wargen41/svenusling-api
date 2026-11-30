<?php
namespace App\Utils;

class AdminReturnTo
{
    public static function sanitize($returnTo): ?string
    {
        if (
            !is_string($returnTo)
            || $returnTo === ''
            || strlen($returnTo) > 2048
            || $returnTo[0] !== '/'
            || strncmp($returnTo, '//', 2) === 0
            || preg_match('/[\x00-\x1F\x7F\\\\]/', $returnTo)
        ) {
            return null;
        }

        $parts = parse_url($returnTo);
        if (
            $parts === false
            || isset($parts['scheme'])
            || isset($parts['host'])
            || !isset($parts['path'])
            || !preg_match('~^/admin(?:/|$)~', $parts['path'])
            || preg_match('~(?:^|/)\.{1,2}(?:/|$)~', $parts['path'])
        ) {
            return null;
        }

        return $parts['path']
            . (isset($parts['query']) ? '?' . $parts['query'] : '');
    }
}
