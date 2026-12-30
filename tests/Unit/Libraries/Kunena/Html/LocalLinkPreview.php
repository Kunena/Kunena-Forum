<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Tests
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Tests\Unit\Libraries\Kunena\Html;

use Kunena\Forum\Libraries\Html\KunenaLinkPreview;

/**
 * The link preview with the address of the test server as a public address (the server of the test is on this computer).
 */
class LocalLinkPreview extends KunenaLinkPreview
{
    protected static function isPublicAddress(string $ip): bool
    {
        return true;
    }
}
