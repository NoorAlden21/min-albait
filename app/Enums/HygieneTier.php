<?php

namespace App\Enums;

enum HygieneTier: string
{
    case None = 'none';
    case DocumentVerified = 'document_verified';
    case Visited = 'visited';
    case TopRated = 'top_rated';
}
