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

namespace Kunena\Tests\Unit\Component\Site\Controller;

use Kunena\Forum\Site\Controllers\TopicController;
use Kunena\Tests\Unit\UnitTestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * A poll without an end keeps it when its topic is edited. Its end is stored as 1000-01-01, and the poll dialog of CKEditor sends
 * that date back: it was the end of that day, so any edit of the topic closed the poll ("poll expired").
 */
final class TopicPollEndDateTest extends UnitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->requireJoomla();
    }

    private function endDate(string $value, string ...$stored): ?string
    {
        $controller = (new ReflectionClass(TopicController::class))->newInstanceWithoutConstructor();

        return (new ReflectionMethod(TopicController::class, 'pollEndDate'))->invoke($controller, $value, ...$stored);
    }

    public function testTheDateOfNoEndIsNoEnd(): void
    {
        $this->assertNull($this->endDate('1000-01-01'));
        $this->assertNull($this->endDate('1000-01-01 00:00:00'));

        // A real day is the end of that day.
        $this->assertSame('2030-05-01 23:59:59', $this->endDate('2030-05-01'));
    }

    /**
     * The dialog sends the day only: the poll of an author in New York (the end of 10 March there) was open until the end of 11 March
     * in Berlin after a moderator there corrected its title, also when it had ended already.
     */
    public function testTheEndWhichWasNotChangedKeepsItsTime(): void
    {
        $this->assertSame('2027-03-11 04:59:59', $this->endDate('2027-03-11', '2027-03-11 04:59:59'));

        // Another day is the end of that day, and so is the first end of a poll without one.
        $this->assertSame('2027-03-12 23:59:59', $this->endDate('2027-03-12', '2027-03-11 04:59:59'));
        $this->assertSame('2027-03-11 23:59:59', $this->endDate('2027-03-11', '1000-01-01 00:00:00'));
        $this->assertSame('2027-03-11 23:59:59', $this->endDate('2027-03-11', ''));
    }

    /**
     * "Never" as the last day which a date field takes: in New York it ends in the year 10000 (UTC), which the database refuses.
     */
    public function testTheLastDayOfAllStaysInTheDatabase(): void
    {
        $this->assertSame('9999-12-31 00:00:00', $this->endDate('9999-12-31'));
        $this->assertSame('9998-12-31 23:59:59', $this->endDate('9998-12-31'));
    }

    /**
     * A year typed with two digits comes from the browser as 0027: the poll had no end. It is no date of the past, as a birthdate is.
     */
    public function testAYearOfTwoDigitsIsOneOfThisCentury(): void
    {
        $this->assertSame('2067-12-31 23:59:59', $this->endDate('0067-12-31'));
    }
}
