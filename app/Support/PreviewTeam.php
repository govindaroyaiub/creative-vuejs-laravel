<?php

namespace App\Support;

use App\Models\Client;
use App\Models\User;
use App\Models\newPreview;

/**
 * Who counts as "the team" on a preview: Planet Nine staff, or users listed in
 * the preview's team_members. The team can resolve comments; clients (guests
 * and client accounts) can comment, approve and report issues.
 */
class PreviewTeam
{
    public static function has(?User $user, newPreview $preview): bool
    {
        if (! $user) {
            return false;
        }

        if ($user->client_id && Client::whereKey($user->client_id)->where('name', 'Planet Nine')->exists()) {
            return true;
        }

        return in_array($user->id, array_map('intval', (array) ($preview->team_members ?? [])), true);
    }
}
