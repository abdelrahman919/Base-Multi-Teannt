<?php

namespace App\Enums\Permissions;

enum StaffPermission: string
{
    case VIEW        = 'staff.view';        // View staff member list
    case INVITE      = 'staff.invite';      // Invite new staff by email
    case UPDATE_ROLE = 'staff.update_role'; // Change a staff member's role
    case REMOVE      = 'staff.remove';      // Remove a staff member
}
