<?php

namespace App\Enums\Permissions;

enum VenuePermission: string
{
    case VIEW        = 'venue.view';        // View venue listings
    case CREATE      = 'venue.create';      // Create a new venue
    case UPDATE      = 'venue.update';      // Edit venue details
    case DELETE      = 'venue.delete';      // Deactivate / remove a venue
    case BLOCK_DATES = 'venue.block_dates'; // Add or remove availability blocks
}
