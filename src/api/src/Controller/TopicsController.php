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
 * The topics of the forum. Read only: the routes of the plugin Web Services - Kunena have the method GET only, and the tasks which change data
 * answer that the method is not allowed.
 *
 * @since   Kunena 8.0
 */
class TopicsController extends ApiController
{
    use ForumOpenTrait;

    /**
     * @var    string
     * @since  Kunena 8.0
     */
    protected $contentType = 'topics';

    /**
     * @var    string
     * @since  Kunena 8.0
     */
    protected $default_view = 'topics';

    /**
     * The list, with its filter (filter[category]).
     *
     * @return  static
     *
     * @since   Kunena 8.0
     */
    public function displayList()
    {
        $filter = (array) $this->input->get('filter', [], 'array');

        if (\array_key_exists('category', $filter)) {
            // An id of a category only: a value which is none ("abc", 0, -3, a list) gave the id 0 or 1, and the list of the whole
            // forum (or of the category 1) came back as the answer to the filter. Such a value gives nothing (-1).
            $value = $filter['category'];
            $id    = \is_scalar($value) && ctype_digit((string) $value) ? (int) $value : 0;
            $this->modelState->set('filter.category', $id > 0 ? $id : -1);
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
