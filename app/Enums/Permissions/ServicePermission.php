<?php

namespace App\Enums\Permissions;

enum ServicePermission: string
{
    case VIEW   = 'service.view';   // View service listings
    case CREATE = 'service.create'; // Create a new service
    case UPDATE = 'service.update'; // Edit service details
    case DELETE = 'service.delete'; // Deactivate / remove a service
}
