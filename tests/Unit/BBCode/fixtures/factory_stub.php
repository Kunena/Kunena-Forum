<?php

/**
 * Kunena Component
 *
 * A small stand-in for the Factory of Joomla, for a run without Joomla: it only gives the application which the test sets.
 *
 * @package         Kunena.Tests
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 **/

namespace Joomla\CMS;

class Factory
{
    public static $application;

    public static function getApplication()
    {
        return self::$application;
    }
}
