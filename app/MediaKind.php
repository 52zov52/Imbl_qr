<?php

namespace App;

enum MediaKind: string
{
    case Image = 'image';
    case Video = 'video';
    case Audio = 'audio';
    case Document = 'document';

    public function label(): string
    {
        return match ($this) {
            self::Image => 'Изображение',
            self::Video => 'Видео',
            self::Audio => 'Аудио',
            self::Document => 'Документ',
        };
    }
}
