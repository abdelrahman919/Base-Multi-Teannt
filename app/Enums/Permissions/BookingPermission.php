<?php

namespace App\Enums\Permissions;

enum BookingPermission: string
{
    case VIEW_ANY        = 'booking.view_any';       // View all bookings in the tenant
    case VIEW_OWN        = 'booking.view_own';       // View only bookings linked to own role/service
    case UPDATE          = 'booking.update';         // Edit notes, guest count, etc.
    case CANCEL          = 'booking.cancel';         // Cancel a booking
    case OVERRIDE_STATUS = 'booking.override_status'; // Force-set booking status (admin only)
    case EXPORT          = 'booking.export';         // Export bookings to CSV/Excel
}
