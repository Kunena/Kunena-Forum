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

declare(strict_types=1);

namespace Kunena\Tests\Unit\Libraries\Kunena\Exception;

use Kunena\Forum\Libraries\Exception\KunenaValidationException;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * Refused data is an exception with each of its reasons (instead of setError() and getErrors() of Joomla, deprecated).
 */
final class KunenaValidationExceptionTest extends UnitTestCase
{
    public function testTheReasonsAreKeptAndTheMessageHasThemAll(): void
    {
        $this->requireJoomla();

        $e = new KunenaValidationException(['The title is missing', '', 'The colour is invalid']);

        $this->assertSame(['The title is missing', 'The colour is invalid'], $e->getMessages(), 'An empty reason is no reason.');
        $this->assertSame("The title is missing\nThe colour is invalid", $e->getMessage());
    }
}
