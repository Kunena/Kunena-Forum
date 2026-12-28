<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Framework
 * @subpackage      Exception
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Libraries\Exception;

\defined('_JEXEC') or die();

/**
 * Data which a form or a model refuses, with each reason: thrown instead of the errors of the objects of Joomla (setError() and
 * getErrors(), deprecated since Joomla 3.1.4: "catch thrown Exceptions instead").
 *
 * @since   Kunena 8.0
 */
class KunenaValidationException extends KunenaException
{
    /**
     * The reasons, each a text to show.
     *
     * @var    string[]
     * @since  Kunena 8.0
     */
    private readonly array $messages;

    /**
     * @param   string[]  $messages  The reasons (at least one).
     *
     * @since   Kunena 8.0
     */
    public function __construct(array $messages)
    {
        $this->messages = array_values(array_filter(array_map(strval(...), $messages), static fn (string $message): bool => $message !== ''));

        parent::__construct(implode("\n", $this->messages));
    }

    /**
     * The reasons, each a text to show.
     *
     * @return  string[]
     *
     * @since   Kunena 8.0
     */
    public function getMessages(): array
    {
        return $this->messages;
    }
}
