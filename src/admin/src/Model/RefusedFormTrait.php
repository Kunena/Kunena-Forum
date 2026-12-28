<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Administrator
 * @subpackage      Models
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Administrator\Model;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Factory;

/**
 * The values of a form without a Joomla form whose save was refused: the controller keeps them in the session, and the form shows them again.
 *
 * @since  Kunena 8.0
 */
trait RefusedFormTrait
{
    /**
     * @var    object|false|null  The values, false before they are read.
     * @since  Kunena 8.0
     */
    private object|false|null $refused = false;

    /**
     * The values which were refused for this item, once: they are not in the form which is opened later.
     *
     * @param   string  $context  The key of the session.
     * @param   int     $id       The id of the item of the form (0: a new one).
     *
     * @return  object|null
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    protected function getRefused(string $context, int $id): ?object
    {
        if ($this->refused === false) {
            $app           = Factory::getApplication();
            $data          = $app->getUserState($context);
            $this->refused = \is_array($data) && (int) ($data['id'] ?? 0) === $id ? (object) $data : null;
            $app->setUserState($context, null);
        }

        return $this->refused;
    }
}
