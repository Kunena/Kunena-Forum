<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Site
 * @subpackage      Controller.Search
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Site\Controller\Search\Results;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Language\Text;
use Kunena\Forum\Libraries\Access\KunenaAccess;
use Kunena\Forum\Libraries\Controller\KunenaControllerDisplay;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Pagination\KunenaPagination;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Forum\Site\Model\SearchModel;

/**
 * Class ComponentSearchControllerResultsDisplay
 *
 * @since   Kunena 4.0
 */
class SearchResultsDisplay extends KunenaControllerDisplay
{
    /**
     * @var     SearchModel
     * @since   Kunena 6.0
     */
    public mixed $model = null;

    /**
     * @var     integer
     * @since   Kunena 6.0
     */
    public mixed $total = null;

    /**
     * @var     array
     * @since   Kunena 6.0
     */
    public mixed $data = [];

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    protected mixed $name = 'Search/Results';

    public mixed $state = null;

    public mixed $message_ordering = null;

    public mixed $searchwords = null;

    public mixed $isModerator = null;

    public mixed $results = null;

    public mixed $error = null;

    public mixed $ktemplate = null;

    /**
     * Prepare search results display.
     *
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    protected function before(): void
    {
        parent::before();

        $this->model = new SearchModel();
        $this->model->initialize($this->getOptions(), $this->getOptions()->get('embedded', false));
        $this->state = $this->model->getState();

        $me                     = KunenaUserHelper::getMyself();
        $this->message_ordering = $me->getMessageOrdering();

        $this->searchwords = $this->model->getSearchWords();
        $this->isModerator = ($me->isAdmin() || KunenaAccess::getInstance()->getModeratorStatus());

        $this->results = [];
        $this->total   = $this->model->getTotal();
        $this->results = $this->model->getResults();

        $doc = $this->app->getDocument();
        $doc->setMetaData('robots', 'follow, noindex');

        foreach ($doc->_links as $key => $value) {
            if (\is_array($value)) {
                if (\array_key_exists('relation', $value)) {
                    if ($value['relation'] == 'canonical') {
                        $canonicalUrl               = KunenaRoute::_('index.php?option=com_kunena&view=search');
                        $doc->_links[$canonicalUrl] = $value;
                        unset($doc->_links[$key]);
                        break;
                    }
                }
            }
        }

        $this->pagination = new KunenaPagination(
            $this->total,
            $this->state->get('list.start'),
            $this->state->get('list.limit'),
        );

        // The words as they are: the links to the next pages searched "R" for "R&D".
        foreach (['query', 'searchuser'] as $name) {
            $value = $name === 'query' ? $this->state->get('searchwords') : $this->state->get('query.searchuser');

            if (\is_string($value) && $value !== '') {
                $this->pagination->setAdditionalUrlParam($name, $value);
            }
        }

        // The day of the search: the current address does not keep a value with a hyphen, and page 2 searched the last year.
        if ((string) $this->state->get('query.searchatdate') !== '') {
            $this->pagination->setAdditionalUrlParam('searchatdate', (string) $this->state->get('query.searchatdate'));
        }

        // The topic in which is searched: its name has a character which the current address does not keep, and page 2 searched the whole forum.
        if ((int) $this->state->get('query.topic_id') > 0) {
            $this->pagination->setAdditionalUrlParam('topic_id', (string) (int) $this->state->get('query.topic_id'));
        }

        $this->ktemplate    = KunenaFactory::getTemplate();
    }

    /**
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    protected function prepareDocument(): void
    {
        $menu_item = $this->app->getMenu()->getActive();

        if ($menu_item) {
            $params             = $menu_item->getParams();
            $params_title       = static::getMenuItemTitle($menu_item, ['view' => 'search', 'layout' => ['', 'default']]);
            $params_description = $params->get('menu-meta_description');

            if (!empty($params_title)) {
                $title = $params_title;
                $this->setTitle($title);
            } else {
                $this->setTitle(Text::_('COM_KUNENA_SEARCH_ADVSEARCH'));
            }

            if (!empty($params_description)) {
                $description = $params->get('menu-meta_description');
                $this->setDescription($description);
            } else {
                $description = Text::_('COM_KUNENA_SEARCH_ADVSEARCH') . ': ' . $this->config->boardTitle;
                $this->setDescription($description);
            }
        }
    }
}
