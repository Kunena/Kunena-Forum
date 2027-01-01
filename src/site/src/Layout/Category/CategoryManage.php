<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Site
 * @subpackage      Layout.Category.Manage
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Site\Layout\Category;

\defined('_JEXEC') or die;

use Kunena\Forum\Libraries\Layout\KunenaLayout;
use Kunena\Forum\Libraries\Pagination\KunenaPagination;

/**
 * KunenaLayoutCategoryManage
 *
 * @since  Kunena 5.1
 */
class CategoryManage extends KunenaLayout
{
    /**
     * @var     integer
     * @since   Kunena 6.0
     */
    public mixed $total = null;

    /**
     * @var     object
     * @since   Kunena 6.0
     */
    public mixed $state = null;

    /**
     * @var     object
     * @since   Kunena 6.0
     */
    public mixed $topics = null;

    /**
     * @var     object
     * @since   Kunena 6.0
     */
    public mixed $lists = null;

    /**
     * @var     object
     * @since   Kunena 7.1
     */
    public mixed $moderators = null;

    /**
     * @var     object[]  The translations of the category, by language code.
     * @since   Kunena 8.0
     */
    public array $translations = [];

    /**
     * Method to return a KunenaPagination object
     *
     * @param   integer  $maxpages  Maximum that are allowed for pagination
     *
     * @return  KunenaPagination
     *
     * @since   Kunena 5.1
     */
    public function getPaginationObject($maxpages)
    {
        $pagination = new KunenaPagination($this->total, $this->state->get('list.start'), $this->state->get('list.limit'));
        $pagination->setDisplayedPages($maxpages);

        return $pagination;
    }
}
