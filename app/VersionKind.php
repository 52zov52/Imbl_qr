<?php

namespace App;

enum VersionKind: string
{
    case Auto = 'auto';
    case Manual = 'manual';
    case Publish = 'publish';
    case Restore = 'restore';

    public function label(): string
    {
        return match ($this) {
            self::Auto => 'Автосохранение',
            self::Manual => 'Сохранить версию',
            self::Publish => 'Публикация',
            self::Restore => 'Восстановление',
        };
    }
}
