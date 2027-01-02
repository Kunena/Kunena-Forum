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

namespace Kunena\Forum\Site\Controller\Announcement\Edit;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Language\Text;
use Kunena\Forum\Libraries\Controller\KunenaControllerDisplay;
use Kunena\Forum\Libraries\Forum\Announcement\KunenaAnnouncement;
use Kunena\Forum\Libraries\Forum\Announcement\KunenaAnnouncementHelper;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use RuntimeException;

/**
 * Class ComponentAnnouncementControllerEditDisplay
 *
 * @since   Kunena 4.0
 */
class AnnouncementEditDisplay extends KunenaControllerDisplay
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
    protected mixed $name = 'Announcement/Edit';

    /**
     * Prepare announcement form display.
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    protected function before(): bool
    {
        parent::before();

        $id                 = $this->input->getInt('id', null);
        $this->announcement = KunenaAnnouncementHelper::get($id);

        if (!$this->announcement) {
            throw new RuntimeException('Failed to load announcement');
        }

        $this->announcement->tryAuthorise($id ? 'edit' : 'create');

        $Itemid = $this->input->getInt('Itemid');

        if (!$Itemid && $this->config->sefRedirect) {
            try {
                $itemid = KunenaRoute::fixMissingItemID();

                $params = [
                    'option' => 'com_kunena',
                    'view'   => 'announcement',
                    'layout' => $id ? 'edit' : 'create',
                    'Itemid' => $itemid,
                ];

                if ($id) {
                    $params['id'] = $id;
                }

                // Without a menu item of the forum which the visitor may see (their access, their language) there is no Itemid: no
                // redirect, it went to the same address again, until the browser gave up.
                if (!empty($params['Itemid'])) {
                    $this->redirectToMenuItem($params);
                }
            } catch (Exception $e) {
                throw new RuntimeException('Failed to create controller: ' . $e->getMessage(), previous: $e);
            }
        }

        // What was typed in a form which was refused: the text was lost.
        $refused = $this->app->getUserState('com_kunena.announcement.refused');

        if (\is_array($refused) && (int) $refused['id'] === (int) $id) {
            $this->app->setUserState('com_kunena.announcement.refused', null);
            $this->announcement->bind($refused['fields']);
        }

        return true;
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
            $params_title       = $params->get('page_title');
            $params_description = $params->get('menu-meta_description');

            if (!empty($params_title)) {
                $title = $params->get('page_title');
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
