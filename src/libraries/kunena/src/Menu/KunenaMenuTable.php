<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Framework
 * @subpackage      Menu
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Libraries\Menu;

\defined('_JEXEC') or die();

use Joomla\CMS\Language\Text;
use Joomla\CMS\Table\Menu;
use Kunena\Forum\Libraries\Exception\KunenaException;
use Kunena\Forum\Libraries\Exception\KunenaRefusalTrait;

/**
 * The table of the menu items of Joomla, which says a refusal with an exception: Menu (and Nested, Table) give false and keep the
 * reason with setError(), which was read with getError() (deprecated since Joomla 3.1.4: "catch thrown Exceptions instead").
 *
 * @since   Kunena 8.0
 */
class KunenaMenuTable extends Menu
{
    use KunenaRefusalTrait;

    /**
     * Binds the data (when given), checks and stores the menu item.
     *
     * @param   array|null  $data  The data to bind, or null to store the item as it is.
     *
     * @return  void
     *
     * @throws  KunenaException  The table refused the item, with its reason.
     * @since   Kunena 8.0
     */
    public function storeOrFail(?array $data = null): void
    {
        $this->resetRefusal();

        if (($data !== null && !$this->bind($data)) || !$this->check() || !$this->store()) {
            $this->failWithRefusal(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'));
        }
    }
}
