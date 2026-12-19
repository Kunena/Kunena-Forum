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

namespace Kunena\Forum\Site\Controllers\Topic;

use Kunena\Tests\Integration\Component\TaskEnded;

// The tasks of the attachments write their answer themselves and end the request. PHP takes these functions of their namespace
// before its own (and Joomla's): the request ends with TaskEnded, and the test reads what the task wrote.

function jexit(): never
{
    throw new TaskEnded();
}

function header(string $header, bool $replace = true): void
{
}

/**
 * Nothing to close: the buffer is the one of the test.
 */
function ob_end_clean(): bool
{
    return false;
}
