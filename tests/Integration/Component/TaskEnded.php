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

namespace Kunena\Tests\Integration\Component;

use Error;

/**
 * A task has ended the request (the close() of the application, or jexit()). It is an Error: a task which catches its exceptions
 * does not catch this one.
 */
class TaskEnded extends Error
{
}
