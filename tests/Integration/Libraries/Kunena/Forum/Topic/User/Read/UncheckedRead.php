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

namespace Kunena\Tests\Integration\Libraries\Kunena\Forum\Topic\User\Read;

use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use Kunena\Forum\Libraries\Forum\Topic\User\Read\KunenaRead;
use Kunena\Forum\Libraries\Tables\KunenaUserRead;

/**
 * The mark of the test: its user and its topic are not checked (the helpers of the users and topics need a whole site).
 */
class UncheckedRead extends KunenaRead
{
    public function getTable($type = 'Kunena\\Forum\\Libraries\\Tables\\', $prefix = 'KunenaUserRead'): KunenaUserRead
    {
        return new class (Factory::getContainer()->get(DatabaseInterface::class)) extends KunenaUserRead {
            public function check(): bool
            {
                return true;
            }
        };
    }

    public function load($topic_id = null, $user = null): bool
    {
        return true;
    }
}
