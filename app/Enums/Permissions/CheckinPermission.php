<?php

namespace App\Enums\Permissions;

enum CheckinPermission: string
{
    case PERFORM_SCAN = 'checkin.perform_scan'; // Scan a QR code at event entrance
    case VIEW_LOG     = 'checkin.view_log';     // View the check-in audit log
}
