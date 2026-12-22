<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Api
 * @subpackage      Controller
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Api\Controller;

\defined('_JEXEC') or die();

use Joomla\CMS\MVC\Controller\ApiController;
use RuntimeException;

/**
 * The categories of the forum. Read only: the routes of the plugin Web Services - Kunena have the method GET only, and the tasks which change data
 * answer that the method is not allowed.
 *
 * @since   Kunena 8.0
 */
class CategoriesController extends ApiController
{
    use ForumOpenTrait;

    /**
     * @var    string
     * @since  Kunena 8.0
     */
    protected $contentType = 'categories';

    /**
     * @var    string
     * @since  Kunena 8.0
     */
    protected $default_view = 'categories';

    /**
     * The list, with its filter (filter[parent]).
     *
     * @return  static
     *
     * @since   Kunena 8.0
     */
    public function displayList()
    {
        $filter = (array) $this->input->get('filter', [], 'array');

        if (\array_key_exists('parent', $filter)) {
            // An id of a category, or 0 for the sections: another value ("abc", a list) gave the sections, or the children of the category 1, as
            // the answer to the filter. Such a value gives nothing (-1), as in the lists of topics and posts.
            $value = $filter['parent'];
            $this->modelState->set('filter.parent', \is_scalar($value) && ctype_digit((string) $value) ? (int) $value : -1);
        }

        return parent::displayList();
    }

    /**
     * @param   mixed  $id  Not used.
     *
     * @return  void
     *
     * @since   Kunena 8.0
     */
    public function delete($id = null)
    {
        throw new RuntimeException('Method Not Allowed', 405);
    }

    /**
     * @return  void
     *
     * @since   Kunena 8.0
     */
    public function add()
    {
        throw new RuntimeException('Method Not Allowed', 405);
    }

    /**
     * @return  void
     *
     * @since   Kunena 8.0
     */
    public function edit()
    {
        throw new RuntimeException('Method Not Allowed', 405);
    }
}
