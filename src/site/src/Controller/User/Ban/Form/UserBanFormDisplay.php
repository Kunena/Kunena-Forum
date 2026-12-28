<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Site
 * @subpackage      Controller.User
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Site\Controller\User\Ban\Form;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Language\Text;
use Kunena\Forum\Libraries\Controller\KunenaControllerDisplay;
use Kunena\Forum\Libraries\Date\KunenaDate;
use Kunena\Forum\Libraries\User\KunenaBan;
use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Forum\Libraries\User\KunenaUserHelper;

/**
 * Class ComponentUserControllerBanFormDisplay
 *
 * @since   Kunena 4.0
 */
class UserBanFormDisplay extends KunenaControllerDisplay
{
    /**
     * @var     KunenaUser
     * @since   Kunena 6.0
     */
    public mixed $profile = null;

    /**
     * @var     KunenaBan
     * @since   Kunena 6.0
     */
    public mixed $banInfo = null;

    /**
     * The end of the ban in the time zone of the moderator, as the form sends it back. Empty for a new ban.
     *
     * @var     string
     * @since   Kunena 8.0
     */
    public mixed $expiration = '';

    /**
     * The values of the form: level, end, public, private and comment. Those of the ban, or as they were typed for one which was refused.
     *
     * @var     array
     * @since   Kunena 8.0
     */
    public mixed $fields = [];

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    public mixed $headerText = null;

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    protected mixed $name = 'User/Ban/Form';

    /**
     * Prepare ban form.
     *
     * @return  void
     *
     * @since   Kunena 6.0
     */
    protected function before()
    {
        parent::before();

        $userid = $this->input->getInt('userid');

        $this->profile = KunenaUserHelper::get($userid);
        $this->profile->tryAuthorise('ban');

        $this->banInfo    = KunenaBan::getInstanceByUserid($userid, true);
        $this->expiration = (string) $this->banInfo->expiration;

        // A ban for life (9999) has no time zone: in one behind UTC its end was in the year 10000.
        if ($this->expiration !== '' && !str_starts_with($this->expiration, '9999-')) {
            $timezone         = (string) $this->app->getIdentity()->getParam('timezone', $this->app->get('offset', 'UTC'));
            $this->expiration = str_replace('T', ' ', KunenaDate::toDateTimeLocal($this->expiration, $timezone)) . substr($this->expiration, -3);
        }

        $this->fields = [
            'level'   => (int) $this->banInfo->blocked,
            'end'     => $this->expiration,
            'public'  => (string) $this->banInfo->reason_public,
            'private' => (string) $this->banInfo->reason_private,
            'comment' => '',
        ];

        // Once, and only in the form of the same user.
        $refused = $this->app->getUserState('com_kunena.ban.refused');

        if (\is_array($refused) && (int) $refused['userid'] === (int) $userid) {
            $this->app->setUserState('com_kunena.ban.refused', null);
            $this->fields = $refused['fields'];
        }

        $this->headerText = $this->banInfo->exists() ? Text::_('COM_KUNENA_BAN_EDIT') : Text::_('COM_KUNENA_BAN_NEW');
    }

    /**
     * Prepare document.
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    protected function prepareDocument()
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
                $this->setTitle($this->headerText);
            }

            if (!empty($params_description)) {
                $description = $params->get('menu-meta_description');
                $this->setDescription($description);
            } else {
                $this->setDescription($this->headerText);
            }
        }
    }
}
