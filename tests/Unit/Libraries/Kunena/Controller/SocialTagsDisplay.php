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

namespace Kunena\Tests\Unit\Libraries\Kunena\Controller;

use Kunena\Forum\Libraries\Controller\KunenaControllerDisplay;

/**
 * A display controller of the tests: the methods of the head of the page without a request.
 */
class SocialTagsDisplay extends KunenaControllerDisplay
{
    protected function display()
    {
        return null;
    }
}
