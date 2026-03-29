<?php

namespace App\Enums\Permissions;

enum ReportPermission: string
{
    case VIEW   = 'report.view';   // View reports and analytics
    case EXPORT = 'report.export'; // Export reports to CSV/Excel (tier-gated)
}
