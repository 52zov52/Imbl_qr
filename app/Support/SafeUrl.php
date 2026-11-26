<?php

namespace App\Support;

final class SafeUrl
{
    private const EMBED_HOSTS = [
        'www.youtube.com', 'youtube.com', 'youtube-nocookie.com', 'www.youtube-nocookie.com',
        'youtu.be', 'vimeo.com', 'www.vimeo.com', 'player.vimeo.com',
        'rutube.ru', 'www.rutube.ru', 'vk.com', 'www.vk.com',
    ];

    public static function sanitize(?string $url): ?string
    {
        if ($url === null) {
            return null;
        }

        $url = trim($url);
        if ($url === '' || mb_strlen($url) > 2048) {
            return null;
        }

        if (str_starts_with($url, '//')) {
            return null;
        }

        if (str_starts_with($url, '/') && ! str_starts_with($url, '/\\')) {
            return $url;
        }

        $parts = parse_url($url);
        if ($parts === false || ! isset($parts['scheme'])) {
            return null;
        }

        $scheme = strtolower($parts['scheme']);
        if (! in_array($scheme, ['http', 'https', 'mailto', 'tel'], true)) {
            return null;
        }

        if (in_array($scheme, ['mailto', 'tel'], true)) {
            return preg_replace('/[^\w\+@\.\-\?\=\&\#\(\)\s:]/u', '', $url);
        }

        $host = strtolower($parts['host'] ?? '');
        if ($host === '' || str_contains($host, ' ')) {
            return null;
        }

        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return null;
        }

        if (str_ends_with($host, '.local') || str_ends_with($host, '.internal')) {
            return null;
        }

        return $url;
    }

    public static function isEmbedHost(string $url): bool
    {
        $parts = parse_url($url);
        $host = strtolower($parts['host'] ?? '');

        return in_array($host, self::EMBED_HOSTS, true);
    }

    public static function embedUrl(string $url): ?string
    {
        $url = self::sanitize($url);
        if ($url === null || ! self::isEmbedHost($url)) {
            return null;
        }

        $parts = parse_url($url);
        $host = strtolower($parts['host'] ?? '');
        parse_str($parts['query'] ?? '', $query);
        $segments = array_values(array_filter(
            explode('/', trim($parts['path'] ?? '', '/')),
            static fn (string $segment): bool => $segment !== '',
        ));

        if (str_contains($host, 'youtu')) {
            $id = match (true) {
                $host === 'youtu.be' => $segments[0] ?? '',
                ($segments[0] ?? '') === 'embed' || ($segments[0] ?? '') === 'shorts' => $segments[1] ?? '',
                ($segments[1] ?? '') === 'embed' => $segments[2] ?? '',
                default => (string) ($query['v'] ?? ''),
            };
            if (! preg_match('/^[A-Za-z0-9_-]{6,20}$/', $id)) {
                return null;
            }

            return 'https://www.youtube-nocookie.com/embed/'.rawurlencode($id);
        }

        if (str_contains($host, 'vimeo.com')) {
            $id = ($segments[0] ?? '') === 'video' ? ($segments[1] ?? '') : ($segments[0] ?? '');
            if (! preg_match('/^\d{4,12}$/', $id)) {
                return null;
            }

            return 'https://player.vimeo.com/video/'.$id;
        }

        if (str_contains($host, 'rutube.ru')) {
            $id = match (true) {
                ($segments[0] ?? '') === 'video' => $segments[1] ?? '',
                ($segments[1] ?? '') === 'embed' && ($segments[0] ?? '') === 'play' => $segments[2] ?? '',
                default => '',
            };
            if (! preg_match('/^[A-Za-z0-9_-]{6,40}$/', $id)) {
                return null;
            }

            return 'https://rutube.ru/play/embed/'.rawurlencode($id);
        }

        if (in_array($host, ['vk.com', 'www.vk.com'], true)) {
            $queryValue = static fn (mixed $value): string => is_string($value) ? $value : '';
            $oid = null;
            $id = null;
            $first = $segments[0] ?? '';

            if ($first === 'video_ext.php') {
                $oid = $queryValue($query['oid'] ?? null);
                $id = $queryValue($query['id'] ?? null);
            } elseif ($first === 'video.php') {
                $video = $queryValue($query['v'] ?? null);
                if (preg_match('/^video(-?\d+)_(\d+)$/', $video, $matches) === 1) {
                    $oid = $matches[1];
                    $id = $matches[2];
                }
            } elseif (preg_match('/^video(-?\d+)_(\d+)$/', $first, $matches) === 1) {
                $oid = $matches[1];
                $id = $matches[2];
            }

            if (! is_string($oid)
                || ! is_string($id)
                || preg_match('/^-?\d{1,12}$/', $oid) !== 1
                || preg_match('/^\d{1,12}$/', $id) !== 1) {
                return null;
            }

            return 'https://vk.com/video_ext.php?oid='.rawurlencode($oid).'&id='.rawurlencode($id);
        }

        return null;
    }
}
