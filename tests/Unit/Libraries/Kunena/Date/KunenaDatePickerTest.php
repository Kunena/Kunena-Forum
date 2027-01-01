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

namespace Kunena\Tests\Unit\Libraries\Kunena\Date;

use Kunena\Forum\Libraries\Date\KunenaDate;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The dates of the date fields of the forum (search at a date, birthdate): written in the format of the date picker and read
 * back from it. With the format given, no option of the forum is read.
 */
final class KunenaDatePickerTest extends UnitTestCase
{
    public static function written(): array
    {
        return [
            'day first'                  => ['2026-10-23', 'dd/mm/yyyy', '23/10/2026'],
            'month first'                => ['2026-10-23', 'mm/dd/yyyy', '10/23/2026'],
            'year first with dashes'     => ['2026-10-23', 'yyyy-mm-dd', '2026-10-23'],
            'no leading zeros'           => ['2026-03-05', 'd.m.yyyy', '5.3.2026'],
            'two digit year'             => ['2026-03-05', 'dd/mm/yy', '05/03/26'],
            'a date with a time'         => ['2026-03-05 12:30:00', 'dd/mm/yyyy', '05/03/2026'],
            'the empty date of the base' => ['1000-01-01', 'dd/mm/yyyy', ''],
            'the zero date'              => ['0000-00-00 00:00:00', 'dd/mm/yyyy', ''],
            'no date'                    => ['', 'dd/mm/yyyy', ''],
            'not a date'                 => ['someday', 'dd/mm/yyyy', ''],
        ];
    }

    #[DataProvider('written')]
    public function testToPicker(string $date, string $format, string $expected): void
    {
        $this->assertSame($expected, KunenaDate::toPicker($date, $format));
    }

    public static function read(): array
    {
        return [
            'day first'                          => ['23/10/2026', 'dd/mm/yyyy', '2026-10-23'],
            'month first'                        => ['10/23/2026', 'mm/dd/yyyy', '2026-10-23'],
            'no leading zeros'                   => ['5.3.2026', 'd.m.yyyy', '2026-03-05'],
            'spaces around'                      => ['  23/10/2026 ', 'dd/mm/yyyy', '2026-10-23'],
            'a date PHP knows in another format' => ['2026-10-23', 'dd/mm/yyyy', '2026-10-23'],
            'day and month swapped: read by PHP' => ['10/23/2026', 'dd/mm/yyyy', '2026-10-23'],
            'the 31st of February'               => ['31/02/2026', 'dd/mm/yyyy', null],
            // The date field of the browser sends yyyy-mm-dd, which is read first: also when the format of the forum would read it
            // the other way round.
            'the date field of the browser'      => ['2026-03-05', 'yyyy-dd-mm', '2026-03-05'],
            'a day of the browser which is none' => ['2026-02-31', 'dd/mm/yyyy', null],
            // A year of two digits, typed: it was the year 85 (0085-02-01).
            'a year of two digits'               => ['1/2/85', 'dd/mm/yyyy', '1985-02-01'],
            'a year of two digits, this century' => ['01/02/26', 'dd/mm/yyyy', '2026-02-01'],
            'a year of three digits'             => ['01/02/985', 'dd/mm/yyyy', null],
            'not a date'                         => ['someday', 'dd/mm/yyyy', null],
            'empty'                              => ['', 'dd/mm/yyyy', null],
        ];
    }

    #[DataProvider('read')]
    public function testFromPicker(string $value, string $format, ?string $expected): void
    {
        $this->assertSame($expected, KunenaDate::fromPicker($value, $format));
    }

    public static function dateTimes(): array
    {
        return [
            'a date and time'     => ['2026-11-17 21:30:00', '2026-11-17T21:30'],
            'without seconds'     => ['2026-11-17 21:30', '2026-11-17T21:30'],
            'a date only'         => ['2026-11-17', '2026-11-17T00:00'],
            'the empty date'      => ['1000-01-01 00:00:00', ''],
            'the zero date'       => ['0000-00-00 00:00:00', ''],
            'nothing'             => [null, ''],
            'not a date and time' => ['someday', ''],
        ];
    }

    /**
     * The dates of an announcement in the date and time field of the browser (<input type="datetime-local">).
     */
    #[DataProvider('dateTimes')]
    public function testToDateTimeLocal(?string $datetime, string $expected): void
    {
        $this->assertSame($expected, KunenaDate::toDateTimeLocal($datetime));
    }

    public static function dateTimeFields(): array
    {
        return [
            'the field of the browser'    => ['2026-11-17T21:30', '2026-11-17 21:30:00'],
            'with seconds'                => ['2026-11-17T21:30:15', '2026-11-17 21:30:15'],
            'the format of the database'  => ['2026-11-17 21:30:00', '2026-11-17 21:30:00'],
            'spaces around'               => [' 2026-11-17T21:30 ', '2026-11-17 21:30:00'],
            'a time which does not exist' => ['2026-11-17T25:61', null],
            'a day which does not exist'  => ['2026-02-31T10:00', null],
            'not a date and time'         => ['someday', null],
            'empty'                       => ['', null],
            'nothing'                     => [null, null],
        ];
    }

    #[DataProvider('dateTimeFields')]
    public function testFromDateTimeLocal(?string $value, ?string $expected): void
    {
        $this->assertSame($expected, KunenaDate::fromDateTimeLocal($value));
    }

    /**
     * The field shows and sends the time of the user; the database keeps UTC. The time of the field was read as UTC: an announcement
     * which a moderator in UTC+1 set for 10:00 was published at 11:00 of his clock, and the form showed it at 9:00.
     */
    public function testTheFieldIsInTheTimeZoneOfTheUser(): void
    {
        // Amsterdam is UTC+1 in November.
        $this->assertSame('2026-11-17 09:30:00', KunenaDate::fromDateTimeLocal('2026-11-17T10:30', 'Europe/Amsterdam'));
        $this->assertSame('2026-11-17T10:30', KunenaDate::toDateTimeLocal('2026-11-17 09:30:00', 'Europe/Amsterdam'));
        // Without a time zone, or an unknown one: UTC.
        $this->assertSame('2026-11-17 10:30:00', KunenaDate::fromDateTimeLocal('2026-11-17T10:30'));
        $this->assertSame('2026-11-17 10:30:00', KunenaDate::fromDateTimeLocal('2026-11-17T10:30', 'Mars/Olympus_Mons'));
    }

    public function testADateAndTimeComesBackTheSame(): void
    {
        $this->assertSame('2026-11-17 21:30:00', KunenaDate::fromDateTimeLocal(KunenaDate::toDateTimeLocal('2026-11-17 21:30:00')));
    }

    public static function formats(): array
    {
        return [['dd/mm/yyyy'], ['mm/dd/yyyy'], ['yyyy-mm-dd'], ['d.m.yyyy'], ['dd M yyyy'], ['D, dd MM yyyy']];
    }

    /**
     * A date written for the field is read back the same: a form saved without a change keeps its date.
     */
    #[DataProvider('formats')]
    public function testRoundTrip(string $format): void
    {
        foreach (['2026-01-01', '2026-02-28', '2024-02-29', '2026-12-31', '1999-07-04'] as $date) {
            $this->assertSame($date, KunenaDate::fromPicker(KunenaDate::toPicker($date, $format), $format), "{$date} in {$format}");
        }
    }
    /**
     * The date field of the browser sends a year of two digits as 0085: the birthdate was in the year 85, and the profile said 1941 years.
     */
    public function testAYearOfTwoDigitsInTheFieldOfTheBrowser(): void
    {
        $this->requireJoomla();

        $this->assertSame('1985-02-03', KunenaDate::fromPicker('0085-02-03', 'dd/mm/yyyy'));
        $this->assertSame('2004-02-29', KunenaDate::fromPicker('0004-02-29', 'dd/mm/yyyy'));
        $this->assertNull(KunenaDate::fromPicker('0850-02-03', 'dd/mm/yyyy'));
        $this->assertSame('1000-01-01', KunenaDate::fromPicker('1000-01-01', 'dd/mm/yyyy'));
    }
    /**
     * PHP reads the years 00 to 69 as this century: who was born in 1945 and typed 45 had no birthdate any more, because it was in the year 2045.
     */
    public function testAYearOfTwoDigitsIsNotInTheFuture(): void
    {
        $this->requireJoomla();

        $this->assertSame('1945-03-01', KunenaDate::fromPicker('0045-03-01', 'dd/mm/yyyy'));
        $this->assertSame('1945-03-01', KunenaDate::fromPicker('1/3/45', 'dd/mm/yyyy'));
        $this->assertSame('2004-03-01', KunenaDate::fromPicker('1/3/04', 'dd/mm/yyyy'));
    }

    /**
     * A year typed with two digits, which the browser sends as 0027: the announcement was saved with an end in the year 27 and nobody saw it.
     */
    public function testADateAndTimeWithAYearOfTwoDigits(): void
    {
        $this->assertSame('2027-01-31 15:00:00', KunenaDate::fromDateTimeLocal('0027-01-31T10:00', 'America/New_York'));
        $this->assertSame('2027-01-31 10:00:30', KunenaDate::fromDateTimeLocal('0027-01-31T10:00:30'));
        $this->assertSame('2005-06-01 00:00:00', KunenaDate::fromDateTimeLocal('0005-06-01 00:00:00'));
    }

    /**
     * The last day of the database, typed west of UTC: it was the year 10000 there, which the database refuses.
     */
    public function testTheLastDayOfTheDatabaseInAnotherTimeZone(): void
    {
        $this->assertSame('9999-12-31 23:59:59', KunenaDate::fromDateTimeLocal('9999-12-31T23:59', 'America/New_York'));
        $this->assertSame('9999-12-31 22:59:00', KunenaDate::fromDateTimeLocal('9999-12-31T23:59', 'Europe/Amsterdam'));
    }
}
