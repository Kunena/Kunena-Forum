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

namespace Kunena\Forum\Site\Controller\Announcement\Item;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Language\Text;
use Kunena\Forum\Libraries\Controller\KunenaControllerDisplay;
use Kunena\Forum\Libraries\Forum\Announcement\KunenaAnnouncement;
use Kunena\Forum\Libraries\Forum\Announcement\KunenaAnnouncementHelper;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use RuntimeException;

/**
 * Class ComponentAnnouncementControllerItemDisplay
 *
 * @since   Kunena 4.0
 */
class AnnouncementItemDisplay extends KunenaControllerDisplay
{
    /**
     * @var     KunenaAnnouncement
     * @since   Kunena 6.0
     */
    public mixed $announcement = null;

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    protected mixed $name = 'Announcement/Item';

    /**
     * Prepare announcement display.
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    protected function before(): void
    {
        parent::before();

        $id = $this->input->getInt('id', null);

        $this->announcement = KunenaAnnouncementHelper::get($id);
        $this->announcement->tryAuthorise();

        $Itemid = $this->input->getInt('Itemid');

        if (!$Itemid && $this->config->sefRedirect) {
            try {
                $itemid = KunenaRoute::fixMissingItemID();

                $params = [
                    'option' => 'com_kunena',
                    'view'   => 'announcement',
                    'layout' => 'default',
                    'id'     => $id,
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
            $params_title       = static::getMenuItemTitle($menu_item, ['view' => 'announcement', 'layout' => ['', 'default'], 'id' => (int) $this->announcement->id]);
            $params_description = $params->get('menu-meta_description');

            if (!empty($params_title)) {
                $this->setTitle($params_title);
            } else {
                $this->setTitle($this->announcement->title);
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
