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
 * Private message mapping for user.
 *
 * @property int    $user_id
 * @property string $read_at
 * @property string $replied_at
 * @property string $deleted_at
 * @property int    $private_id
 * @since   Kunena 6.0
 */
class KunenaUser extends KunenaDatabaseObject
{
    /**
     * @since   Kunena 8.0
     */
    public mixed $private_id = null;

    /**
     * @since   Kunena 8.0
     */
    public mixed $user_id = null;

    /**
     * @since   Kunena 8.0
     */
    public mixed $read_at = null;

    /**
     * @since   Kunena 8.0
     */
    public mixed $replied_at = null;

    /**
     * @since   Kunena 8.0
     */
    public mixed $deleted_at = null;

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    protected mixed $_table = 'KunenaPrivateUserMap';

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
            'user_id'    => $this->user_id,
            'read_at'    => $this->read_at,
            'replied_at' => $this->replied_at,
            'deleted_at' => $this->deleted_at,
        ];
    }
}
