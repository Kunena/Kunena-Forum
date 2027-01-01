<?php

/**
 * Kunena Component
 *
 * @package       Kunena.Framework
 * @subpackage    Private
 *
 * @copyright     Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license       https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link          https://www.kunena.org
 **/

namespace Kunena\Forum\Libraries\KunenaPrivate\Message;

\defined('_JEXEC') or die();

use Kunena\Forum\Libraries\Database\KunenaDatabaseObject;

/**
 * Private message mapping to forum message.
 *
 * @property int $message_id
 * @property int $private_id
 * @since   Kunena 6.0
 */
class KunenaPost extends KunenaDatabaseObject
{
    /**
     * @since   Kunena 8.0
     */
    public mixed $private_id = null;

    /**
     * @since   Kunena 8.0
     */
    public mixed $message_id = null;

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    protected mixed $_table = 'KunenaPrivatePostMap';

    /**
     * Get the table relevant properties. Override for your specific Object
     *
     * @return array    Assocative array with the propertie values of table
     *
     * @since   Kunena 6.4
     */
    protected function getTableProperties(): array
    {
        return [
            'private_id' => $this->private_id,
            'message_id' => $this->message_id,
        ];
    }
}
