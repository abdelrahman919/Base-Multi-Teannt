<?php

namespace App\Enums\Permissions;

enum RolePermission: string
{
    case VIEW   = 'role.view';   // View role list and their permissions
    case CREATE = 'role.create'; // Create a custom role
    case UPDATE = 'role.update'; // Edit a role's permissions
    case DELETE = 'role.delete'; // Delete a custom role
    case ASSIGN = 'role.assign'; // Assign a role to a staff member
}
