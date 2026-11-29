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

use Throwable;

/**
 * The reason of a refusal of an object of Joomla (a table, a model, a user), thrown as an exception: these objects give false and
 * keep the reason with setError(), which was read with getError() (deprecated since Joomla 3.1.4: "catch thrown Exceptions
 * instead"). The class which uses this trait keeps the last reason, and failWithRefusal() throws it.
 *
 * Joomla itself still reads the reason with getError() (AdminModel::delete(), User::save() for the events of the save): the trait
 * answers it from its own list, not from the field of Joomla ($_errors, deprecated too).
 *
 * @since   Kunena 8.0
 */
trait KunenaRefusalTrait
{
    /**
     * The last reason of a refusal, or null.
     *
     * @var    string|null
     * @since  Kunena 8.0
     */
    private ?string $refusal = null;

    /**
     * Every reason given, in their order (a text or an exception each), for getError().
     *
     * @var    array
     * @since  Kunena 8.0
     */
    private array $refusals = [];

    /**
     * Keeps the reason which the object of Joomla gives for a refusal (it gives false).
     *
     * @param   mixed  $error  The reason (a text or an exception).
     *
     * @return  void
     *
     * @since   Kunena 8.0
     */
    public function setError($error)
    {
        $this->refusals[] = $error;
        $this->refusal    = $error instanceof Throwable ? $error->getMessage() : (string) $error;
    }

    /**
     * A reason given, as getError() of Joomla gives it: Joomla reads it itself.
     *
     * @param   int|null  $i         The number of the reason, or null for the last one.
     * @param   bool      $toString  An exception as its message.
     *
     * @return  mixed  The reason, false when there is none with this number.
     *
     * @since   Kunena 8.0
     */
    public function getError($i = null, $toString = true)
    {
        if ($i === null) {
            $error = $this->refusals ? end($this->refusals) : false;
        } elseif (!\array_key_exists($i, $this->refusals)) {
            return false;
        } else {
            $error = $this->refusals[$i];
        }

        return $error instanceof Throwable && $toString ? $error->getMessage() : $error;
    }

    /**
     * Forgets the reason of an earlier refusal, before a call which may give a new one.
     *
     * @return  void
     *
     * @since   Kunena 8.0
     */
    protected function resetRefusal(): void
    {
        $this->refusal = null;
    }

    /**
     * Throws the reason of the last refusal.
     *
     * @param   string  $fallback  The text when Joomla gave no reason (a plugin which refused, for example).
     *
     * @return  never
     *
     * @throws  KunenaException
     * @since   Kunena 8.0
     */
    protected function failWithRefusal(string $fallback): never
    {
        throw new KunenaException($this->refusal ?: $fallback);
    }
}
