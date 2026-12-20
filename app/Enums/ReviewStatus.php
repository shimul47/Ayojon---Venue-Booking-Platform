<?php

namespace App\Enums;

enum ReviewStatus: string
{
    case Visible = 'visible';
    case Removed = 'removed'; // hidden by an admin and not counted in the venue's rating
}
