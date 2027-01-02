<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Site
 * @subpackage      Controller.Widget
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Site\Controller\Widget\Announcement;

\defined('_JEXEC') or die();

use Exception;
use Kunena\Forum\Libraries\Cache\KunenaLayoutCache;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Controller\KunenaControllerDisplay;
use Kunena\Forum\Libraries\Forum\Announcement\KunenaAnnouncement;
use Kunena\Forum\Libraries\Forum\Announcement\KunenaAnnouncementHelper;
use Kunena\Forum\Libraries\User\KunenaUserHelper;

/**
 * Class ComponentKunenaControllerWidgetAnnouncementDisplay
 *
 * @since   Kunena 4.0
 */
class WidgetAnnouncementDisplay extends KunenaControllerDisplay
{
    /**
     * @var     string
     * @since   Kunena 6.0
     */
    protected mixed $name = 'Widget/Announcement';

    /**
     * @var     KunenaAnnouncement|null
     * @since   Kunena 6.0
     */
    public mixed $announcement = null;

    /**
     * Prepare announcement box display.
     *
     * @return  boolean
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    protected function before(): bool
    {
        parent::before();

        $config = KunenaConfig::getInstance();

        if (!$config->showAnnouncement) {
            return false;
        }

        $view   = $this->input->getWord('view', 'default');
        $layout = $this->input->getWord('layout', 'default');

        // The pages which do not show the announcement need no query for it.
        if (($view == 'topic' && $layout != 'default') || $view == 'user' || $view == 'search' || ($view == 'announcement' && $layout == 'default')) {
            return false;
        }

        $this->announcement = KunenaAnnouncementHelper::getBanner();

        if (!$this->announcement instanceof KunenaAnnouncement || !$this->announcement->isAuthorised('read')) {
            return false;
        }

        return true;
    }

    /**
     * The announcement: the same for all the users of a kind and a time zone, on the pages which show it (view and layout).
     *
     * @since   Kunena 8.0
     */
    protected function getCacheContext(): ?array
    {
        return [
            'user'   => KunenaLayoutCache::userType(KunenaUserHelper::getMyself()),
            'view'   => $this->input->getWord('view', 'default'),
            'layout' => $this->input->getWord('layout', 'default'),
            // Its date is in the time zone of the user: another user got the date of the one who opened the page first.
            'zone' => (string) ($this->app->getIdentity()?->getParam('timezone') ?: $this->app->get('offset', 'UTC')),
        ];
    }
}
