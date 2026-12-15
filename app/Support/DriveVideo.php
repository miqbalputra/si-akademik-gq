<?php

namespace App\Support;

final class DriveVideo
{
    public static function normalize(string $url): ?string
    {
        if (! preg_match('~^https://drive\.google\.com/(?:file/(?:u/\d+/)?d/([\w-]{10,256})(?:/(?:view|preview))?/?|open)(?:\?([^#\s]*))?(?:#\S*)?$~D', trim($url), $match)) {
            return null;
        }

        parse_str($match[2] ?? '', $params);
        $id = ($match[1] ?? '') !== '' ? $match[1] : ($params['id'] ?? null);
        $key = $params['resourcekey'] ?? '';
        if (! is_string($id) || ! preg_match('/^[\w-]{10,256}$/D', $id)
            || ! is_string($key) || ! preg_match('/^[\w-]{0,256}$/D', $key)) {
            return null;
        }

        return "https://drive.google.com/file/d/{$id}/view".($key === '' ? '' : '?resourcekey='.$key);
    }
}
