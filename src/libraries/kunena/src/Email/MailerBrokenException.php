<?php

/**
 * Kunena Component
 *
 * @package       Kunena.Framework
 * @subpackage    Email
 *
 * @copyright     Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license       https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link          https://www.kunena.org
 **/

namespace Kunena\Forum\Libraries\Email;

\defined('_JEXEC') or die();

use ErrorException;

/**
 * @since   Kunena 5.1.15
 */
class MailerBrokenException extends ErrorException
{
    /**
     * @return  string
     *
     * @since   Kunena 5.1.15
     */
    public function errorMessage(): string
    {
        return "{$this->code} - {$this->message}\n at: {$this->file}:{$this->line}";
    }
}
