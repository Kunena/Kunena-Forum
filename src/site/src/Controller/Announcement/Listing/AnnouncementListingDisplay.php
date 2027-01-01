<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Site
 * @subpackage      Controller.Announcement
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Site\Controller\Announcement\Listing;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Language\Text;
use Kunena\Forum\Libraries\Controller\KunenaControllerDisplay;
use Kunena\Forum\Libraries\Forum\Announcement\KunenaAnnouncement;
use Kunena\Forum\Libraries\Forum\Announcement\KunenaAnnouncementHelper;
use Kunena\Forum\Libraries\Pagination\KunenaPagination;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use RuntimeException;

/**
 * @since   Kunena 4.0
 */
class AnnouncementListingDisplay extends KunenaControllerDisplay
{
    /**
     * @var     KunenaAnnouncement[]
     * @since   Kunena 6.0
     */
    public mixed $announcements = null;

    /**
     * @var     KunenaPagination
     * @since   Kunena 6.0
     */
    public mixed $pagination = null;

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    protected mixed $name = 'Announcement/Listing';

    /**
     * Prepare announcement list display.
     *
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    protected function before(): void
    {
        parent::before();

        $limit = $this->input->getInt('limit', 0);

        $Itemid = $this->input->getInt('Itemid');

        if (!$Itemid && $this->config->sefRedirect) {
            try {
                $itemid = KunenaRoute::fixMissingItemID();

                $params = [
                    'option' => 'com_kunena',
                    'view'   => 'announcement',
                    'layout' => 'listing',
                    'Itemid' => $itemid,
                ];

                // Without a menu item of the forum which the visitor may see (their access, their language) there is no Itemid: no
                // redirect, it went to the same address again, until the browser gave up.
                if (!empty($params['Itemid'])) {
                    $this->redirectToMenuItem($params);
                }
            } catch (Exception $e) {
                throw new RuntimeException('Failed to create controller: ' . $e->getMessage(), previous: $e);
            }
        }

        // Ten announcements on a page, the others on the next pages.
        if ($limit < 1 || $limit > 100) {
            $limit = 10;
        }

        $limitstart = $this->input->getInt('limitstart', 0);

        if ($limitstart < 0) {
            $limitstart = 0;
        }

        $moderator           = KunenaUserHelper::getMyself()->isModerator();
        $this->pagination    = new KunenaPagination(KunenaAnnouncementHelper::getCount(!$moderator), $limitstart, $limit);
        $this->announcements = KunenaAnnouncementHelper::getAnnouncements(
            $this->pagination->limitstart,
            $this->pagination->limit,
            !$moderator,
        );
    }

    /**
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    protected function prepareDocument(): void
    {
        $this->setRobots();

        $menu_item = $this->app->getMenu()->getActive();

        if ($menu_item) {
            $params             = $menu_item->getParams();
            $params_title       = static::getMenuItemTitle($menu_item, ['view' => 'announcement', 'layout' => ['list', 'listing']]);
            $params_description = $params->get('menu-meta_description');

            if (!empty($params_title)) {
                $title = $params_title;
                $this->setTitle($title);
            } else {
                $this->setTitle(Text::_('COM_KUNENA_ANN_ANNOUNCEMENTS'));
            }

            if (!empty($params_description)) {
                $description = $params->get('menu-meta_description');
                $this->setDescription($description);
            } else {
                $this->setDescription(Text::_('COM_KUNENA_ANN_ANNOUNCEMENTS'));
            }
        }
    }
}
