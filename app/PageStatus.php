<?php

namespace App;

enum PageStatus: string
{
    case Draft = 'draft';
    case Published = 'published';
    case Unpublished = 'unpublished';
    case Deactivated = 'deactivated';
    case Archived = 'archived';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Черновик',
            self::Published => 'Опубликована',
            self::Unpublished => 'Снята с публикации',
            self::Deactivated => 'Деактивирована',
            self::Archived => 'Архивирована',
        };
    }

    public function isPubliclyVisible(): bool
    {
        return $this === self::Published;
    }
}
