<?php

/**
 * Kunena Component
 *
 * @package        Kunena.Framework
 *
 * @copyright      Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license        https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link           https://www.kunena.org
 **/

namespace Kunena\Forum\Libraries\Date;

\defined('_JEXEC') or die();

use DateTime;
use DateTimeZone;
use Exception;
use Joomla\CMS\Date\Date;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Profiler\KunenaProfiler;

/**
 * Class KunenaDate
 *
 * @since   Kunena 6.0
 */
class KunenaDate extends Date
{
    /**
     * Reads a date which a user typed or chose in a date field of the forum (the search at a date, the birthdate). The field
     * writes the date in the format of the option "Date format for datepicker" (for example dd/mm/yyyy), which the parser of
     * PHP does not know: "23/10/2026" was an error. The format of the option is tried first, then the formats which PHP knows.
     *
     * @param   string  $value   The date of the field.
     * @param   string  $format  The format of the date picker (empty: the option of the forum).
     * @param   bool    $past    A year of two digits is not in the future (a birthdate, a search); false for the end of a poll.
     *
     * @return  string|null  The date as Y-m-d, null for a text which is no date.
     *
     * @since   Kunena 8.0
     */
    public static function fromPicker(string $value, string $format = '', bool $past = true): ?string
    {
        $value = trim($value);

        if ($value === '') {
            return null;
        }

        // The date field of the browser (<input type="date">) always sends yyyy-mm-dd, whatever the user sees: it is read first, and
        // a day which does not exist (2026-02-31) is no date.
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            $date   = DateTime::createFromFormat('!Y-m-d', $value);
            $errors = DateTime::getLastErrors();

            if (!$date || ($errors && ($errors['warning_count'] || $errors['error_count']))) {
                return null;
            }

            // A year typed with two digits (85) comes from the browser as 0085: a member was 1941 years old.
            if ((int) $date->format('Y') < 100) {
                $date = DateTime::createFromFormat('!y-m-d', substr($value, 2)) ?: $date;
                $date = $past ? self::notInTheFuture($date) : $date;
            }

            return (int) $date->format('Y') >= 1000 ? $date->format('Y-m-d') : null;
        }

        if ($format === '') {
            $format = (string) KunenaFactory::getConfig()->datePickerFormat;
        }

        if ($format !== '') {
            $php    = self::pickerToPhp($format);
            $date   = DateTime::createFromFormat('!' . $php, $value);
            $errors = DateTime::getLastErrors();

            if ($date && (!$errors || (!$errors['warning_count'] && !$errors['error_count']))) {
                // A year of two digits which was typed (1/2/85): PHP reads it as the year 85, also where the format has four.
                if ((int) $date->format('Y') < 100) {
                    $date = DateTime::createFromFormat('!' . str_replace('Y', 'y', $php), $value) ?: $date;
                    $date = $past ? self::notInTheFuture($date) : $date;
                }

                // No date of the forum is before the year 1000 (the database has 1000-01-01 for "no date").
                return (int) $date->format('Y') >= 1000 ? $date->format('Y-m-d') : null;
            }
        }

        try {
            return (new DateTime($value))->format('Y-m-d');
        } catch (Exception) {
            return null;
        }
    }

    /**
     * A date whose year was typed with two digits: PHP reads 00 to 69 as this century, also for a birthdate or the period of a search.
     *
     * @param   DateTime  $date  The date.
     *
     * @return  DateTime  The date, or the one a century before when it is still to come.
     *
     * @since   Kunena 8.0
     */
    private static function notInTheFuture(DateTime $date): DateTime
    {
        return $date > new DateTime() ? $date->modify('-100 years') : $date;
    }

    /**
     * Return an instance of KunenaDate object
     *
     * @param   string  $date  String in a format accepted by strtotime(), defaults to "now".
     * @param   mixed   $tz    Time zone to be used for the date. Might be a string or a DateTimeZone object.
     *
     * @return  KunenaDate
     *
     * @since   Kunena 6.0
     */
    public static function getInstance($date = 'now', $tz = null): KunenaDate
    {
        return new self($date, $tz);
    }

    /**
     * The format of the date picker (bootstrap-datepicker: dd/mm/yyyy) as a format of PHP (d/m/Y).
     *
     * @param   string  $format  The format of the date picker.
     *
     * @return  string
     *
     * @since   Kunena 8.0
     */
    protected static function pickerToPhp(string $format): string
    {
        // The longest token first.
        $php    = '';
        $tokens = ['yyyy' => 'Y', 'yy' => 'y', 'MM' => 'F', 'M' => 'M', 'mm' => 'm', 'm' => 'n', 'DD' => 'l', 'D' => 'D', 'dd' => 'd', 'd' => 'j'];

        for ($pos = 0, $length = \strlen($format); $pos < $length;) {
            foreach ($tokens as $token => $replacement) {
                if (substr($format, $pos, \strlen($token)) === $token) {
                    $php .= $replacement;
                    $pos += \strlen($token);
                    continue 2;
                }
            }

            $php .= '\\' . $format[$pos];
            $pos++;
        }

        return $php;
    }

    /**
     * @param   string  $mode    mode
     * @param   bool    $offset  offset
     *
     * @return  string
     *
     * @since   Kunena 6.0
     * @throws  Exception
     */
    public function toKunena($mode = 'datetime_today', $offset = false): string
    {
        if ($this->format('Y') < 1902) {
            return Text::_('COM_KUNENA_LIB_DATETIME_UNKNOWN');
        }

        if (preg_match('/^config_/', $mode) == 1) {
            $option = substr($mode, 7);
            $mode   = KunenaFactory::getConfig()->$option;
        }

        $modearr    = explode('_', $mode);
        $dateformat = strtolower($modearr[0]);
        $time       = false;

        switch ($dateformat) {
            case 'none':
                return '';
            case 'ago':
                return $this->toTimeAgo();
            case 'time':
                $time            = true;
                $usertime_format = Text::_('COM_KUNENA_LIB_TIME_FMT');
                break;
            case 'date':
                $usertime_format = Text::_('COM_KUNENA_LIB_DATE_FMT');
                break;
            case 'datetime':
                $time            = true;
                $usertime_format = Text::_('COM_KUNENA_LIB_DATETIME_FMT');
                break;
            default:
                $usertime_format = $mode;
        }

        if (!$offset) {
            $app = Factory::getApplication();
            $my  = $app->getIdentity();

            if ($my->id) {
                $offset = $my->getParam('timezone', $app->get('offset', 'utc'));
            } else {
                $offset = $app->get('offset', 'utc');
            }
        }

        try {
            $offset = new DateTimeZone($offset);
            $this->setTimezone($offset);
        } catch (Exception) {
            trigger_error('Kunena: Timezone issue!');
        }

        // Today and Yesterday? The days are the days of the time zone of the user, the one of the time which is shown: getdate() gave
        // the days of the server (UTC), and around midnight a post of yesterday was "Today" (and one of today "Yesterday").
        if (end($modearr) == 'today') {
            $now = Factory::getDate('now');

            if ($offset instanceof DateTimeZone) {
                $now->setTimezone($offset);
            }

            $then      = $this->format('Y-m-d', true);
            $today     = $now->format('Y-m-d', true);
            $yesterday = (clone $now)->modify('-1 day')->format('Y-m-d', true);

            if ($then === $today) {
                return trim(Text::sprintf('COM_KUNENA_LIB_DATE_TODAY', $time ? $this->format(Text::_('COM_KUNENA_LIB_TIME_FMT'), true) : ''));
            }

            if ($then === $yesterday) {
                return trim(Text::sprintf('COM_KUNENA_LIB_DATE_YESTERDAY', $time ? $this->format(Text::_('COM_KUNENA_LIB_TIME_FMT'), true) : ''));
            }
        }

        return $this->format($usertime_format, true);
    }

    /**
     * Writes a date (Y-m-d) for a date field in the format of the date picker, so that the field gives back the same date when the
     * form is saved without a change (the value of the field is read with fromPicker()).
     *
     * @param   string  $date    The date as Y-m-d (the value which means "no date" gives an empty text).
     * @param   string  $format  The format of the date picker (empty: the option of the forum).
     *
     * @return  string
     *
     * @since   Kunena 8.0
     */
    public static function toPicker(string $date, string $format = ''): string
    {
        if ($date === '' || str_starts_with($date, '1000-01-01') || str_starts_with($date, '0000-00-00')) {
            return '';
        }

        if ($format === '') {
            $format = (string) KunenaFactory::getConfig()->datePickerFormat;
        }

        $value = DateTime::createFromFormat('!Y-m-d', substr($date, 0, 10));

        if (!$value) {
            return '';
        }

        return $format === '' ? $value->format('Y-m-d') : $value->format(self::pickerToPhp($format));
    }

    /**
     * Writes a date and time of the database (Y-m-d H:i:s) for a date and time field of the browser (<input type="datetime-local">,
     * the dates of an announcement): Y-m-dTH:i.
     *
     * @param   string|null  $datetime  The date and time of the database (the value which means "no date" gives an empty text).
     * @param   string       $timezone  The time zone of the user: the database keeps UTC, the field shows his own time.
     *
     * @return  string
     *
     * @since   Kunena 8.0
     */
    public static function toDateTimeLocal(?string $datetime, string $timezone = 'UTC'): string
    {
        $datetime = trim((string) $datetime);

        if ($datetime === '' || str_starts_with($datetime, '1000-01-01') || str_starts_with($datetime, '0000-00-00')) {
            return '';
        }

        $utc   = new DateTimeZone('UTC');
        $value = DateTime::createFromFormat('!Y-m-d H:i:s', $datetime, $utc) ?: DateTime::createFromFormat('!Y-m-d H:i', $datetime, $utc)
            ?: DateTime::createFromFormat('!Y-m-d', $datetime, $utc);

        return $value ? $value->setTimezone(self::zone($timezone))->format('Y-m-d\TH:i') : '';
    }

    /**
     * Reads the value of a date and time field of the browser (Y-m-dTH:i, with or without seconds) as a date and time of the
     * database (Y-m-d H:i:s). The format of the database itself is read too (a form sent by an older page).
     *
     * @param   string|null  $value     The value of the field.
     * @param   string       $timezone  The time zone of the user, in which he wrote the time: the database keeps UTC. It was read
     *                                  as UTC, so an announcement of a moderator in UTC+1 was published an hour late.
     *
     * @return  string|null  The date and time as Y-m-d H:i:s (UTC), null for an empty field or a text which is no date and time.
     *
     * @since   Kunena 8.0
     */
    public static function fromDateTimeLocal(?string $value, string $timezone = 'UTC'): ?string
    {
        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        foreach (['!Y-m-d\TH:i', '!Y-m-d\TH:i:s', '!Y-m-d H:i:s', '!Y-m-d H:i'] as $format) {
            $date   = DateTime::createFromFormat($format, $value, self::zone($timezone));
            $errors = DateTime::getLastErrors();

            if ($date && (!$errors || (!$errors['warning_count'] && !$errors['error_count']))) {
                // A year typed with two digits (27) comes from the browser as 0027, see fromPicker(): an announcement ended 2000 years ago.
                if ((int) $date->format('Y') < 100) {
                    $short = (string) preg_replace('/^\d+/', $date->format('y'), $value);
                    $date  = DateTime::createFromFormat(str_replace('Y', 'y', $format), $short, self::zone($timezone)) ?: $date;
                }

                $date->setTimezone(new DateTimeZone('UTC'));

                // The last day which the database has ("never") is a day later in UTC for a user in America: the database refused the year 10000.
                return (int) $date->format('Y') > 9999 ? '9999-12-31 23:59:59' : $date->format('Y-m-d H:i:s');
            }
        }

        return null;
    }

    /**
     * A time zone by its name; UTC for an unknown one.
     *
     * @param   string  $timezone  The name of the time zone.
     *
     * @return  DateTimeZone
     *
     * @since   Kunena 8.0
     */
    protected static function zone(string $timezone): DateTimeZone
    {
        try {
            return new DateTimeZone($timezone !== '' ? $timezone : 'UTC');
        } catch (Exception) {
            return new DateTimeZone('UTC');
        }
    }

    /**
     * @param   string  $mode    mode
     * @param   string  $title   title
     * @param   bool    $offset  offset
     * @param   string  $class   class
     *
     * @return  string
     *
     * @since   Kunena 6.0
     * @throws  Exception
     */
    public function toSpan($mode = 'datetime_today', $title = 'ago', $offset = false, $class = ''): string
    {
        return '<span class="kdate ' . $class . '" data-bs-toggle="tooltip" title="' . $this->toKunena($title, $offset) . '">' . $this->toKunena($mode, $offset) . '</span>';
    }

    /**
     * @return  string
     *
     * @since   Kunena 6.0
     */
    public function toTimeAgo(): string
    {
        KunenaProfiler::enabled() ? KunenaProfiler::instance()->start('function ' . __CLASS__ . '::' . __FUNCTION__ . '()') : null;
        $chunks = [
            'y' => [Text::_('COM_KUNENA_DATE_YEAR'), Text::_('COM_KUNENA_DATE_YEARS')],
            'm' => [Text::_('COM_KUNENA_DATE_MONTH'), Text::_('COM_KUNENA_DATE_MONTHS')],
            'w' => [Text::_('COM_KUNENA_DATE_WEEK'), Text::_('COM_KUNENA_DATE_WEEKS')],
            'd' => [Text::_('COM_KUNENA_DATE_DAY'), Text::_('COM_KUNENA_DATE_DAYS')],
            'h' => [Text::_('COM_KUNENA_DATE_HOUR'), Text::_('COM_KUNENA_DATE_HOURS')],
            'i' => [Text::_('COM_KUNENA_DATE_MINUTE'), Text::_('COM_KUNENA_DATE_MINUTES')], ];

        // We only want to output two chunks of time here, eg: "x years, xx months" or "x days, xx hours"
        $tick   = 0;
        $output = '';
        $diff   = $this->diff(new Date());

        foreach ($diff as $name => $count) {
            if ($name == 'd') {
                // Days are special case as we want to break it into weeks and days.
                $weeks = (int) ($count / 7);

                if ($weeks) {
                    $count %= 7;
                    $output .= ($weeks == 1) ? " 1 {$chunks['w'][0]}" : " {$weeks} {$chunks['w'][1]}";

                    if (2 == ++$tick) {
                        break;
                    }
                }
            }

            if (!$count || !isset($chunks[$name])) {
                continue;
            }

            $output .= ($count == 1) ? " 1 {$chunks[$name][0]}" : " {$count} {$chunks[$name][1]}";

            if (2 == ++$tick) {
                break;
            }
        }

        if (!$output) {
            $output .= Text::_('COM_KUNENA_LIB_TIME_NOW');
        } else {
            // A time which is still to come (a scheduled reply, the start of an announcement) is "in ...": it was "... ago" too.
            $output = Text::sprintf($diff->invert ? 'COM_KUNENA_LIB_TIME_IN' : 'COM_KUNENA_LIB_TIME_AGO', trim($output));
        }

        KunenaProfiler::enabled() ? KunenaProfiler::instance()->stop('function ' . __CLASS__ . '::' . __FUNCTION__ . '()') : null;

        return $output;
    }

    /**
     * @return  string
     *
     * @since   Kunena 6.0
     */
    public function toTimezone(): string
    {
        $minutes = (int) round($this->getOffsetFromGMT(true) * 60);

        return \sprintf('%s%d:%02d', $minutes < 0 ? '-' : '+', intdiv(abs($minutes), 60), abs($minutes) % 60);
    }
}
