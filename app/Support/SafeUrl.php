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
        $path = trim($parts['path'] ?? '', '/');

        if (str_contains($host, 'youtu')) {
            $id = $host === 'youtu.be'
                ? $path
                : (string) ($query['v'] ?? '');
            if (! preg_match('/^[A-Za-z0-9_-]{6,20}$/', $id)) {
                return null;
            }

            return 'https://www.youtube-nocookie.com/embed/'.rawurlencode($id);
        }

        if (str_contains($host, 'vimeo.com')) {
            if (! preg_match('/^\d{4,12}$/', $path)) {
                return null;
            }

            return 'https://player.vimeo.com/video/'.$path;
        }

        if (str_contains($host, 'rutube.ru')) {
            if (! str_starts_with($path, 'video/')) {
                return null;
            }
            $id = substr($path, 6);
            if (! preg_match('/^[A-Za-z0-9_-]{6,40}$/', $id)) {
                return null;
            }

            return 'https://rutube.ru/play/embed/'.rawurlencode($id);
        }

        return null;
    }
}
