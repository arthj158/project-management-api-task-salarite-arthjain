<?php

namespace App\Enums;

enum UserRole: string
{
    case Admin = 'admin';
    case ProjectManager = 'project_manager';
    case Developer = 'developer';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}