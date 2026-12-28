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

namespace Kunena\Forum\Site\Controller\User\item;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\User\User;
use Kunena\Forum\Libraries\Controller\KunenaControllerDisplay;
use Kunena\Forum\Libraries\Exception\KunenaExceptionAuthorise;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Libraries\Seo\KunenaSocialMeta;
use Kunena\Forum\Libraries\Seo\KunenaStructuredData;
use Kunena\Forum\Libraries\User\KunenaBan;
use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Forum\Site\Layout\Widget\WidgetModule;
use Kunena\Forum\Site\Model\UserModel;
use RuntimeException;

/**
 * Class ComponentUserControllerItemDisplay
 *
 * @since   Kunena 4.0
 */
class UserItemDisplay extends KunenaControllerDisplay
{
    /**
     * @var     KunenaUser
     * @since   Kunena 6.0
     */
    public mixed $me = null;

    /**
     * @var     User
     * @since   Kunena 6.0
     */
    public mixed $user = null;

    /**
     * @var     KunenaUser
     * @since   Kunena 6.0
     */
    public mixed $profile = null;

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    public mixed $headerText = null;

    /**
     * @var     object
     * @since   Kunena 6.0
     */
    public mixed $tabs = null;

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    protected mixed $name = 'User/Item';

    public mixed $state = null;

    public mixed $candisplaymail = null;

    public mixed $ktemplate = null;

    public mixed $points = null;

    public mixed $medals = null;

    public mixed $private = null;

    public mixed $avatar = null;

    public mixed $banInfo = null;

    public mixed $socials = null;

    /**
     * Load user profile.
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    protected function before()
    {
        parent::before();

        // The Joomla content plugins of the modules of the summary of the profile (the system plugin of Kunena chooses the targets).
        WidgetModule::prepareWith('kunena_summary', 'profile_summary');

        // If profile integration is disabled, this view doesn't exist.
        $integration = KunenaFactory::getProfile();

        if (!$integration->enabled) {
            throw new KunenaExceptionAuthorise(Text::_('COM_KUNENA_PROFILE_DISABLED'), 404);
        }

        $userid = $this->input->getInt('userid');

        $model = new UserModel([]);
        $model->initialize($this->getOptions(), $this->getOptions()->get('embedded', false));
        $this->state = $model->getState();

        $this->me      = KunenaUserHelper::getMyself();
        // Load the viewed user with the loader for several users (the same query as for the users of a topic or a list,
        // it brings the timezone along): the single user load is what the logged in user was loaded with already.
        if ($userid > 0) {
            KunenaUserHelper::loadUsers([$userid]);
        }

        $this->profile = KunenaUserHelper::get($userid);

        // The layouts only need the id of the user, which the Kunena user has too: loading the same user as a Joomla user
        // would take two more queries (the user and its groups). Need to pass directly the userid to the loadUserById() to
        // set 0 when userid is not set else it fails.
        $this->user    = $userid > 0 ? $this->profile : KunenaUserHelper::getJoomlaUser($this->input->getInt('userid', 0));
        $this->profile->tryAuthorise('read');
        $this->candisplaymail = $this->me->canDisplayEmail($this->profile);
        $this->ktemplate      = KunenaFactory::getTemplate();

        $activityIntegration = KunenaFactory::getActivityIntegration();
        $this->points        = $activityIntegration->getUserPoints($this->profile->userid);
        $this->medals        = $activityIntegration->getUserMedals($this->profile->userid);
        $this->private       = KunenaFactory::getPrivateMessaging();
        $this->socials       = $this->profile->getSocialInfoUserProfile();

        $this->avatar  = $this->profile->getAvatarImage(KunenaFactory::getTemplate()->params->get('avatarType'), 'post');
        $this->banInfo = $this->config->showBannedReason
            ? KunenaBan::getInstanceByUserid($this->profile->userid)
            : null;

        $Itemid = $this->input->getInt('Itemid');
        $format = $this->input->getCmd('format');

        if (!$Itemid && $format != 'feed' && $this->config->sefRedirect) {
            try {
                if ($this->config->profileId) {
                    $itemid = $this->config->profileId;
                } else {
                    // With the member: the menu item "Profile" is the one of the visitor himself.
                    $menu      = $this->app->getMenu();
                    $getid     = $menu->getItem(KunenaRoute::getItemID("index.php?option=com_kunena&view=user&userid={$userid}"));
                    $itemid    = $getid?->id;
                }

                if (!$itemid) {
                    $itemid = KunenaRoute::fixMissingItemID();
                }

                $params = [
                    'option' => 'com_kunena',
                    'view'   => 'user',
                    'Itemid' => $itemid,
                ];

                if ($userid) {
                    $params['userid'] = $userid;
                }

                // Without a menu item of the forum which the visitor may see (their access, their language) there is no Itemid: no
                // redirect, it went to the same address again, until the browser gave up.
                if (!empty($params['Itemid'])) {
                    $this->redirectToMenuItem($params);
                }
            } catch (Exception $e) {
                throw new RuntimeException('Failed to create controller: ' . $e->getMessage());
            }
        }

        // Update profile hits: after the redirect, which counted the visit twice (the address of the redirect and its page).
        if (!$this->profile->exists()) {
            $this->profile->uhits++;
            $this->profile->save();
        } elseif (!$this->profile->isMyself()) {
            // Only the counter changes: no need to store the whole profile and to clear the access cache.
            $this->profile->uhits++;

            $db    = Factory::getContainer()->get('DatabaseDriver');
            $query = $db->createQuery()
                ->update($db->quoteName('#__kunena_users'))
                ->set($db->quoteName('uhits') . ' = ' . $db->quoteName('uhits') . ' + 1')
                ->where($db->quoteName('userid') . ' = ' . (int) $this->profile->userid);
            $db->setQuery($query)->execute();
        }

        // The name as text: the breadcrumb escapes it ("Tom & Jerry" was "Tom &amp; Jerry").
        $this->headerText = Text::sprintf('COM_KUNENA_VIEW_USER_DEFAULT', $this->profile->getName('', false));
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
        // The name as text: the title and the meta tags are escaped by Joomla (the HTML name showed as "Tom &amp; Jerry").
        $name = $this->profile->getName('', false);

        $menu_item = $this->app->getMenu()->getActive();
        // The robots of the site: the profiles of a site which is closed for the search engines said "index, follow".
        $this->setMetaData('robots', $this->app->get('robots') ?: 'index, follow');

        // The title, the description and the tags of Open Graph also without an active menu item (a link without an Itemid): the page
        // had none of them then. The settings of the menu item replace the defaults when there is one.
        $params             = $menu_item ? $menu_item->getParams() : null;
        $ownProfile         = (int) $this->profile->userid === (int) KunenaUserHelper::getMyself()->userid;
        $params_title       = static::getMenuItemTitle($menu_item, [
            'view'   => 'user',
            'layout' => ['', 'default'],
            // The menu item "Profile" without a user is the profile of the visitor.
            'userid' => $ownProfile ? ['', '0', (string) $this->profile->userid] : (string) $this->profile->userid,
        ]);
        $params_description = $params ? $params->get('menu-meta_description') : '';

        if (!empty($params_title)) {
            $title = $params_title;
        } else {
            $title = Text::sprintf('COM_KUNENA_VIEW_USER_DEFAULT', $name);
        }

        $this->setTitle($title);
        $this->setSocialMetaData($this->getSocialMetaData($name, $title));

        // The address of the links of the forum: the one with the old name after a rename, or any other word behind the id, was an original of its own.
        $address = (string) $this->profile->getURL();
        $doc     = $this->app->getDocument();

        if ($address !== '' && $doc instanceof HtmlDocument) {
            $this->setCanonicalLink($doc, KunenaSocialMeta::canonicalUrl($address));
        }

        // The structured data is for the search engines, which read the forum as a guest: nothing of a profile which a guest may
        // not see, and the date of the registration where the profile shows it to everybody.
        if ($this->isVisibleToGuests()) {
            $this->setStructuredData(KunenaStructuredData::profilePage($this->profile, [
                'url'      => (string) $this->profile->getURL(false),
                'image'    => $this->uploadedAvatar(),
                'joinDate' => (bool) $this->config->userlistJoinDate,
            ]));
        }

        if (!empty($params_description)) {
            $this->setDescription($params_description);
        } else {
            $description = Text::sprintf(
                'COM_KUNENA_META_PROFILE',
                $name,
                $this->config->boardTitle,
                $name,
                $this->config->boardTitle
            );
            $this->setDescription($description);
        }

        $params_robots = $params ? $params->get('robots') : '';

        if (!empty($params_robots)) {
            $this->setMetaData('robots', $params_robots);
        }

        // A profile without a post is a thin page (a name and a date), one for each user who registered.
        if ((int) $this->profile->posts < 1) {
            $this->keepOutOfIndex();
        }
    }

    /**
     * Whether a guest may see the profile: the profiles are public, and the user is a user of the site (not a guest profile).
     *
     * @return  boolean
     *
     * @since   Kunena 8.0
     */
    protected function isVisibleToGuests(): bool
    {
        return $this->config->pubProfile && (int) $this->profile->userid > 0 && $this->profile->exists() && !$this->profile->isBlocked();
    }

    /**
     * The avatar which the user gave in the forum (uploaded or chosen in its gallery), as an absolute address, or '': Google takes
     * no default image for a profile.
     *
     * @return  string
     *
     * @since   Kunena 8.0
     */
    protected function uploadedAvatar(): string
    {
        $avatar = trim((string) $this->profile->avatar);

        // The avatars of the forum itself: another integration (Gravatar, Community Builder...) shows its own avatar.
        $integration = KunenaFactory::getAvatarIntegration();

        if (!str_ends_with($integration::class, '\\KunenaAvatarKunena')) {
            return '';
        }

        if (
            $avatar === '' || \in_array('..', explode('/', str_replace('\\', '/', $avatar)), true)
            || !is_file(JPATH_SITE . '/media/kunena/avatars/' . $avatar)
        ) {
            return '';
        }

        return Uri::root() . 'media/kunena/avatars/' . implode('/', array_map('rawurlencode', explode('/', $avatar)));
    }

    /**
     * The values of the Open Graph and X card tags of the profile (KunenaSocialMeta::tags()). A profile which a guest may not see
     * gets its title and its address only.
     *
     * @param   string  $name   The name of the user, as text.
     * @param   string  $title  The title of the page.
     *
     * @return  array
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    protected function getSocialMetaData(string $name, string $title): array
    {
        $page = [
            'type'     => 'profile',
            'url'      => KunenaSocialMeta::pageUrl(),
            'title'    => $name,
            'siteName' => (string) ($this->app->get('sitename') ?: $this->config->boardTitle),
        ];

        if (!$this->isVisibleToGuests()) {
            return $page;
        }

        $image = $this->uploadedAvatar();

        if ($image === '') {
            // The avatar of another integration (Gravatar, Community Builder...), else the image of the forum.
            if ($this->profile->avatar != null) {
                $image = (string) $this->profile->getAvatarURL('Profile', '200');
            } elseif (is_file(JPATH_SITE . '/' . $this->config->emailHeader)) {
                $image = Uri::base() . $this->config->emailHeader;
            }
        }

        [$width, $height] = KunenaSocialMeta::imageSize($image);

        return $page + [
            'description' => $title,
            'image'       => $image,
            'imageWidth'  => $width,
            'imageHeight' => $height,
            'username'    => $name,
            'gender'      => $this->profile->getGender(false),
        ];
    }
}
