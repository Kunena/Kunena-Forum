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

namespace Kunena\Tests\Integration;

use Kunena\Forum\Libraries\Log\KunenaLog;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\TestCase;

/**
 * Base integration test case for common behaviour across the integration tests of Kunena: a test which implements
 * DBTestInterface gets its database (or is skipped when there is none).
 */
abstract class IntegrationTestCase extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if ($this instanceof DBTestInterface) {
            try {
                DBTestHelper::setupTest($this);
            } catch (DBUnavailableException $e) {
                $this->markTestSkipped($e->getMessage());
            }
        }
    }

    /**
     * The log of Kunena is written when PHP ends: the entries of a test went into the database of the site whose Joomla the tests use
     * (KUNENA_TEST_JOOMLA), because the container of that site is back by then.
     */
    #[After]
    protected function dropLogEntries(): void
    {
        if (class_exists(KunenaLog::class, false)) {
            KunenaLog::clear();
        }
    }
}
