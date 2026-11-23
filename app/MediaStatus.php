<?php

namespace App;

enum MediaStatus: string
{
    case Uploading = 'uploading';
    case Processing = 'processing';
    case Ready = 'ready';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Uploading => 'Загружается',
            self::Processing => 'Обрабатывается',
            self::Ready => 'Готово',
            self::Failed => 'Ошибка',
        };
    }
}
