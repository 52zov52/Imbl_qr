<?php

namespace Tests\Unit;

use App\Support\SafeUrl;
use PHPUnit\Framework\TestCase;

final class EmbedUrlTest extends TestCase
{
    public function test_vk_video_page_is_converted_to_the_embed_widget(): void
    {
        $this->assertSame(
            'https://vk.com/video_ext.php?oid=-12345&id=67890',
            SafeUrl::embedUrl('https://vk.com/video-12345_67890'),
        );
    }

    public function test_vk_video_php_query_is_converted_to_the_embed_widget(): void
    {
        $this->assertSame(
            'https://vk.com/video_ext.php?oid=12345&id=67890',
            SafeUrl::embedUrl('https://www.vk.com/video.php?v=video12345_67890'),
        );
    }

    public function test_vk_embed_widget_keeps_only_valid_identifiers(): void
    {
        $this->assertSame(
            'https://vk.com/video_ext.php?oid=-42&id=7',
            SafeUrl::embedUrl('https://vk.com/video_ext.php?oid=-42&id=7&extra=drop'),
        );
        $this->assertNull(SafeUrl::embedUrl('https://vk.com/video_ext.php?oid=abc&id=7'));
    }

    public function test_rutube_video_page_is_converted_to_the_embed_player(): void
    {
        $this->assertSame(
            'https://rutube.ru/play/embed/1234567890abcdef',
            SafeUrl::embedUrl('https://rutube.ru/video/1234567890abcdef/'),
        );
    }

    public function test_unsupported_embed_links_are_rejected(): void
    {
        $this->assertNull(SafeUrl::embedUrl('https://vk.com/wall-1_2'));
        $this->assertNull(SafeUrl::embedUrl('https://example.com/video/1234567890abcdef'));
    }
}
