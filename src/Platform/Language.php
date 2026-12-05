<?php

declare(strict_types=1);

namespace iswilson\CanadaPost\Platform;

/**
 * Languages supported by Canada Post platforms.
 */
enum Language: string
{
    case English = 'en-CA';
    case French = 'fr-CA';
}
