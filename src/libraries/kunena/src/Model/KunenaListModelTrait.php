<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Framework
 * @subpackage      Model
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Libraries\Model;

\defined('_JEXEC') or die();

use RuntimeException;

/**
 * The items and the total of a list model of Joomla, with the errors of the database thrown: ListModel catches them and keeps them
 * with setError(), which the views read with getErrors() (deprecated since Joomla 3.1.4: "catch thrown Exceptions instead"). The
 * view gets the exception, and Joomla shows its page of the error as before.
 *
 * @since   Kunena 8.0
 */
trait KunenaListModelTrait
{
    /**
     * The items of the page of the list.
     *
     * @return  array
     *
     * @throws  RuntimeException  An error of the database.
     * @since   Kunena 8.0
     */
    public function getItems()
    {
        $store = $this->getStoreId();

        if (!isset($this->cache[$store])) {
            $this->cache[$store] = $this->_getList($this->_getListQuery(), $this->getStart(), $this->getState('list.limit'));
        }

        return $this->cache[$store];
    }

    /**
     * The number of the items of the list.
     *
     * @return  integer
     *
     * @throws  RuntimeException  An error of the database.
     * @since   Kunena 8.0
     */
    public function getTotal()
    {
        $store = $this->getStoreId('getTotal');

        if (!isset($this->cache[$store])) {
            $this->cache[$store] = (int) $this->_getListCount($this->_getListQuery());
        }

        return $this->cache[$store];
    }
}
