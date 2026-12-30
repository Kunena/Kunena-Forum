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

namespace Kunena\Tests\Integration\Component\Site\Controllers;

use Closure;

/**
 * Runs a piece of code as a task: with the user, the rights and the session of a request.
 */
class CategoryChangesCode
{
    public static ?Closure $code = null;

    public static mixed $result = null;

    protected ?string $redirect = null;

    public function go(): void
    {
        self::$result = (self::$code)();
    }
}
