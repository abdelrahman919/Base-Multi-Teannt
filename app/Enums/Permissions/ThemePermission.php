<?php

namespace App\Enums\Permissions;

enum ThemePermission: string
{
    case VIEW   = 'theme.view';   // View theme settings
    case UPDATE = 'theme.update'; // Save theme changes (further gated by subscription tier)
}
