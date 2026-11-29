<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Framework
 * @subpackage      User
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Libraries\User;

\defined('_JEXEC') or die();

use Joomla\CMS\User\User;
use Kunena\Forum\Libraries\Exception\KunenaException;
use Kunena\Forum\Libraries\Exception\KunenaRefusalTrait;

/**
 * The account of a user of Joomla, which says a refusal with an exception: User gives false and keeps the reason with setError()
 * (an e-mail address of another account, a taken username, an empty name), which was read with getError() (deprecated since
 * Joomla 3.1.4: "catch thrown Exceptions instead").
 *
 * @since   Kunena 8.0
 */
class KunenaUserAccount extends User
{
    use KunenaRefusalTrait;

    /**
     * Binds the data to the account.
     *
     * @param   array   $data      The data (User::bind() may change it: an empty password of a new account).
     * @param   string  $fallback  The text when Joomla gave no reason (it showed its own message).
     *
     * @return  void
     *
     * @throws  KunenaException  The account refused the data, with its reason.
     * @since   Kunena 8.0
     */
    public function bindOrFail(array &$data, string $fallback): void
    {
        $this->resetRefusal();

        if (!$this->bind($data)) {
            $this->failWithRefusal($fallback);
        }
    }

    /**
     * Saves the account.
     *
     * @param   boolean  $updateOnly  Save an existing account only.
     * @param   string   $fallback    The text when Joomla gave no reason (a plugin which refused).
     *
     * @return  void
     *
     * @throws  KunenaException  The account was not saved, with the reason.
     * @since   Kunena 8.0
     */
    public function saveOrFail(bool $updateOnly, string $fallback): void
    {
        $this->resetRefusal();

        if (!$this->save($updateOnly)) {
            $this->failWithRefusal($fallback);
        }
    }
}
