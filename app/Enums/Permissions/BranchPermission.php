<?php

namespace App\Enums\Permissions;

enum BranchPermission: string
{
    case VIEW   = 'branch.view';   // View branch list
    case CREATE = 'branch.create'; // Create a new branch (tier-gated by max_branches)
    case UPDATE = 'branch.update'; // Edit branch details
    case DELETE = 'branch.delete'; // Deactivate a branch
}
