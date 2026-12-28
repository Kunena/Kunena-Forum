<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Framework
 * @subpackage      User
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Libraries\User;

\defined('_JEXEC') or die();

use DateTimeZone;
use Exception;
use InvalidArgumentException;
use Joomla\CMS\Access\Access;
use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Date\Date;
use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Image\Image;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Session\Session;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\Exception\ExecutionFailureException;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Access\KunenaAccess;
use Kunena\Forum\Libraries\Cache\KunenaLayoutCache;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Date\KunenaDate;
use Kunena\Forum\Libraries\Error\KunenaError;
use Kunena\Forum\Libraries\Event\KunenaSidebarEvent;
use Kunena\Forum\Libraries\Exception\KunenaExceptionAuthorise;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategory;
use Kunena\Forum\Libraries\Html\KunenaParser;
use Kunena\Forum\Libraries\Icons\KunenaIcons;
use Kunena\Forum\Libraries\Layout\KunenaLayout;
use Kunena\Forum\Libraries\Tables\KunenaTable;
use Kunena\Forum\Libraries\Tables\KunenaUsers;
use Kunena\Forum\Libraries\Template\KunenaTemplate;
use stdClass;

/**
 * Class \Kunena\Forum\Libraries\User\KunenaUser
 *
 * @property int    $userid
 * @property int    $status
 * @property string $status_text
 * @property int    $view
 * @property string $signature
 * @property int    $moderator
 * @property int    $banned
 * @property int    $ordering
 * @property int    $posts
 * @property string $avatar
 * @property int    $timestamp
 * @property int    $karma
 * @property int    $group_id
 * @property int    $uhits
 * @property string $personalText
 * @property int    $gender
 * @property object $birthdate
 * @property string $location
 * @property string $websitename
 * @property string $websiteurl
 * @property int    $rank
 * @property int    $hideEmail
 * @property int    $showOnline
 * @property int    $canSubscribe
 * @property int    $userListtime
 * @property int    $thankyou
 * @property string $ip
 * @property string $language
 *                                 From Joomla users table
 * @property string $name
 * @property string $username
 * @property string $email
 * @property int    $blocked
 * @property string $registerDate
 * @property string $lastvisitDate
 * @since   Kunena 6.0
 */
class KunenaUser
{
    /**
     * @var     array|null
     * @since   Kunena 6.0
     */
    protected static mixed $_ranks = null;

    /**
     * @var     integer
     * @since   Kunena 6.0
     */
    public $userid;

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    public mixed $status = null;

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    public mixed $status_text = null;

    /**
     * @var     integer
     * @since   Kunena 6.0
     */
    public mixed $view = null;

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    public mixed $signature = null;

    /**
     * @var     integer
     * @since   Kunena 6.0
     */
    public mixed $moderator = null;

    /**
     * @var     integer
     * @since   Kunena 6.0
     */
    public mixed $banned = null;

    /**
     * @var     integer
     * @since   Kunena 6.0
     */
    public mixed $ordering = null;

    /**
     * @var     integer
     * @since   Kunena 6.0
     */
    public mixed $posts = null;

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    public mixed $avatar = null;

    /**
     * @var     integer
     * @since   Kunena 6.0
     */
    public mixed $timestamp = null;

    /**
     * @var     integer
     * @since   Kunena 6.0
     */
    public mixed $karma = null;

    /**
     * @var     integer
     * @since   Kunena 6.0
     */
    public mixed $group_id = null;

    /**
     * @var     integer
     * @since   Kunena 6.0
     */
    public mixed $uhits = null;

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    public mixed $personalText = null;

    /**
     * @var     integer
     * @since   Kunena 6.0
     */
    public mixed $gender = null;

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    public mixed $birthdate = null;

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    public mixed $location = null;

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    public mixed $websitename = null;

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    public mixed $websiteurl = null;

    /**
     * @var     integer
     * @since   Kunena 6.0
     */
    public mixed $rank = null;

    /**
     * @var     integer
     * @since   Kunena 6.0
     */
    public mixed $hideEmail = null;

    /**
     * @var     integer
     * @since   Kunena 6.0
     */
    public mixed $showOnline = null;

    /**
     * @var     integer
     * @since   Kunena 6.0
     */
    public mixed $canSubscribe = null;

    /**
     * @var     integer
     * @since   Kunena 6.0
     */
    public mixed $userListtime = null;

    /**
     * @var     integer
     * @since   Kunena 6.0
     */
    public mixed $thankyou = null;

    /**
     * From Joomla user table
     * @var     string
     * @since   Kunena 6.0
     */
    public mixed $name = null;

    /**
     * From Joomla user table
     * @var     string
     * @since   Kunena 6.0
     */
    public mixed $username = null;

    /**
     * From Joomla user table
     * @var     string
     * @since   Kunena 6.0
     */
    public mixed $email = null;

    /**
     * From Joomla user table
     * @var     integer
     * @since   Kunena 6.0
     */
    public mixed $blocked = null;

    /**
     * From Joomla user table
     * @var     string
     * @since   Kunena 6.0
     */
    public mixed $registerDate = null;

    /**
     * From Joomla user table
     * @var     string
     * @since   Kunena 6.0
     */
    public mixed $lastvisitDate = null;

    /**
     * @var     string
     * @since   Kunena 6.4
     */
    public mixed $typeAlias = null;

    /**
     * @var     string
     * @since   Kunena 6.4
     */
    public mixed $ip = null;

    /**
     * @var     string
     * @since   Kunena 6.4
     */
    public mixed $socials = null;

    /**
     * @var     string
     * @since   Kunena 7.0
     */
    public mixed $language = null;

    /**
     * @var     integer
     * @since   Kunena 6.0
     */
    public mixed $displayAgeBirthdate = null;

    /**
     * @var     array|null
     * @since   Kunena 6.0
     */
    protected mixed $_allowed = null;

    /**
     * @var     array
     * @since   Kunena 6.0
     */
    protected mixed $_link = [];

    /**
     * @var     mixed
     * @since   Kunena 6.0
     */
    protected mixed $_time = null;

    /**
     * @var     mixed
     * @since   Kunena 6.0
     */
    protected mixed $_pm = null;

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    protected mixed $_email = null;

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    protected mixed $_website = null;

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    protected mixed $_personalText = null;

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    protected mixed $_signature = null;

    /**
     * @var     boolean
     * @since   Kunena 6.0
     */
    protected mixed $_exists = false;

    /**
     * The columns as they were loaded: other requests change them too (a ban, a thank you, a rank).
     *
     * @var     array
     * @since   Kunena 8.0
     */
    protected array $_loaded = [];

    /**
     * @var     DatabaseDriver|null
     * @since   Kunena 6.0
     */
    protected mixed $_db = null;

    /**
     * @var KunenaConfig
     * @since Kunena 6.0
     */
    private ?KunenaConfig $_config = null;

    /**
     * @var CMSApplicationInterface|null
     * @since Kunena 6.0
     */
    private ?CMSApplicationInterface $_app = null;

    /**
     * @param   int  $identifier  identifier
     *
     * @throws  Exception
     * @since   Kunena 6.0
     *
     * @internal
     */
    public function __construct($identifier = 0)
    {
        // Always load the user -- if user does not exist: fill empty data
        if ($identifier !== false) {
            $this->load($identifier);
        }

        if (!isset($identifier)) {
            $this->userid = 0;
        } else {
            $this->userid = $identifier;
        }

        $this->_db     = Factory::getContainer()->get('DatabaseDriver');
        $this->_app    = Factory::getApplication();
        $this->_config = KunenaFactory::getConfig();
    }

    /**
     * @param   string  $name  name
     *
     * @return  integer|string|void
     *
     * @since   Kunena 6.0
     * @deprecated 6.4.2 use directly $this->variable instead calling get() method
     */
    public function __get(string $name)
    {
        switch ($name) {
            case 'id':
            case 'userid':
                return $this->userid;
            case 'status':
                return $this->status;
            case 'status_text':
                return $this->status_text;
            case 'name':
                return $this->name;
            case 'username':
                return $this->username;
            case 'email':
                return $this->email;
            case 'blocked':
                return $this->blocked;
            case 'registerDate':
                return $this->registerDate;
            case 'lastvisitDate':
                return $this->lastvisitDate;
            case 'signature':
                return $this->signature;
            case 'moderator':
                return $this->moderator;
            case 'banned':
                return $this->banned;
            case 'ordering':
                return $this->ordering;
            case 'posts':
                return $this->posts;
            case 'avatar':
                return $this->avatar;
            case 'karma':
                return $this->karma;
            case 'uhits':
                return $this->uhits;
            case 'personalText':
                return $this->personalText;
            case 'gender':
                return $this->gender;
            case 'birthdate':
                return $this->birthdate;
            case 'location':
                return $this->location;
            case 'websitename':
                return $this->websitename;
            case 'websiteurl':
                return $this->websiteurl;
            case 'rank':
                return $this->rank;
            case 'view':
                return $this->view;
            case 'hideEmail':
                return $this->hideEmail;
            case 'showOnline':
                return $this->showOnline;
            case 'canSubscribe':
                return $this->canSubscribe;
            case 'userListtime':
                return $this->userListtime;
            case 'thankyou':
                return $this->thankyou;
            case 'timestamp':
                return $this->timestamp;
            default:
                return;
        }
    }

    /**
     * @return  mixed
     *
     * @since   Kunena 6.0
     */
    public function bannedDate(): bool
    {
        $ban = new Date($this->banned);
        $now = new Date();

        return $ban->toUnix() > $now->toUnix();
    }

    /**
     * @param   mixed  $data    data
     * @param   array  $ignore  ignore
     *
     * @return  void
     *
     * @since   Kunena 6.0
     */
    public function bind($data, array $ignore = []): void
    {
        $data = array_diff_key($data, array_flip($ignore));

        foreach ((array) $data as $property => $value) {
            $this->$property = $value;
        }
    }

    /**
     * Method to check if the email symbol can be displayed depending on configuration and on user type
     *
     * @param $profile
     *
     * @return boolean
     * @throws Exception
     * @since Kunena 5.1.18
     */
    public function canDisplayEmail($profile)
    {
        if (KunenaUserHelper::getMyself()->isModerator()) {
            return true;
        }

        if ($this->_config->showEmail) {
            if ($profile->userid == $this->userid) {
                return true;
            }

            // A user without a Kunena profile (he never logged in since the forum was installed) has no setting: hidden, as the
            // default of the column. "Nothing" counted as 0, and his address was shown to everybody.
            $hide = (int) ($profile->hideEmail ?? 1);

            if ($profile->email) {
                if ($hide === 0 || ($hide === 2 && KunenaUserHelper::getMyself()->exists())) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Check if captcha is allowed for guests users or registered users
     *
     * @return  boolean
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function canDoCaptcha()
    {
        if (!$this->exists() && $this->_config->captcha == 1) {
            return true;
        }

        // Not for a moderator of one category either: isModerator() without a category is true for the global moderators only.
        if ($this->exists() && !$this->isModeratorAnywhere() && $this->_config->captcha >= 0) {
            if ($this->_config->captchaPostLimit > 0 && $this->posts < $this->_config->captchaPostLimit) {
                return true;
            }
        }

        return false;
    }

    /**
     * Check if user can see karma.
     *
     * @return  boolean
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function canSeeKarma(): bool
    {
        if ($this->userid) {
            $me = KunenaUserHelper::getMyself();

            if ($this->_config->showKarma && !$this->_config->readOnly && $me->userid && $me->userid != $this->userid) {
                return true;
            }
        }

        return false;
    }

    /**
     * Check if the user is allowed to have urls and images in message or signature, it's always allowed for moderator and admin
     * Note : since Kunena 6.4.0 it returns true in case of admin and mod else false if the user isn't allowed
     *
     * @return boolean
     * @throws Exception
     * @since Kunena 5.2.0
     */
    public function checkUserAllowedLinksImages()
    {
        // Also a moderator of one category: isModerator() without a category is true for the global moderators only.
        if ($this->isModeratorAnywhere() || $this->isAdmin()) {
            return true;
        }

        // The minimum is the number of posts which a user needs (as for the captcha and the review of new users): with 10 a user of
        // 10 posts was refused, and a minimum of 0 refused the users without a post.
        if ($this->_config->newUsersPreventPostUrlImages && (int) $this->posts < (int) $this->_config->minimalUserPostsAddUrlImage) {
            return false;
        }

        return true;
    }

    /**
     * Method to delete the \Kunena\Forum\Libraries\User\KunenaUser object from the database.
     *
     * @return  boolean  True on success.
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function delete(): bool
    {
        // Delete user table object
        $table = $this->getTable();

        try {
            $result = $table->delete($this->userid);
        } catch (Exception $e) {
            throw new Exception($e->getMessage());
        }

        $access = KunenaAccess::getInstance();
        $access->clearCache();

        return $result;
    }

    /**
     * @param   string  $var  var
     *
     * @return  string
     *
     * Each call keeps the taints of its own text (the name of a website does not reach the address of the link).
     * @psalm-taint-specialize
     *
     * @since   Kunena 6.0
     */
    public function escape(string $var): string
    {
        return htmlspecialchars($var, ENT_COMPAT, 'UTF-8');
    }

    /**
     * @param   null|bool  $exists  exists
     *
     * @return  boolean
     *
     * @since   Kunena 6.0
     */
    public function exists($exists = null): bool
    {
        $return = $this->_exists;

        if ($exists !== null) {
            $this->_exists = $exists;
            $this->_loaded = $exists ? $this->shared() : [];
        }

        return $return;
    }

    /**
     * @return array|null
     *
     * @since   Kunena 6.0
     * @throws Exception
     */
    public function getAllowedCategories(): ?array
    {
        if (!isset($this->_allowed)) {
            $this->_allowed = KunenaAccess::getInstance()->getAllowedCategories($this->userid);
        }

        return $this->_allowed;
    }

    /**
     * @param   string      $class   class
     * @param   string|int  $sizex   sizex
     * @param   int         $sizey   sizey
     * @param   string      $online  online
     *
     * @return  string
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function getAvatarImage($class = '', $sizex = 'thumb', $sizey = 90, $online = ''): string
    {
        $avatars = KunenaFactory::getAvatarIntegration();

        return $avatars->getLink($this, $class, $sizex, $sizey, $online);
    }

    /**
     * @param   string|int  $sizex  sizex
     * @param   int         $sizey  sizey
     *
     * @return  string
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function getAvatarURL($sizex = 'thumb', $sizey = 90): string
    {
        $avatars = KunenaFactory::getAvatarIntegration();

        return $avatars->getURL($this, $sizex, $sizey);
    }

    /**
     * Show email address if current user has permissions to see it.
     *
     * @param   mixed  $profile  profile
     *
     * @return  boolean Cloaked email address or empty string.
     *
     * @throws  Exception
     * @since   Kunena 5.1
     */
    public function getEmail($profile): bool
    {
        $me = KunenaUserHelper::getMyself();

        if ($me->isModerator() || $me->isAdmin()) {
            return true;
        }

        if ($this->_config->showEmail && $profile->email) {
            // No setting (no Kunena profile yet) is hidden, as the default of the column (see canDisplayEmail()).
            $hide = (int) ($profile->hideEmail ?? 1);

            if ($hide === 0) {
                return true;
            }

            if ($hide === 2 && $me->exists()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Get email address if current user has permissions to see it.
     *
     * @return  string  Cloaked email address or empty string.
     *
     * @throws  Exception
     * @since   Kunena 4.0
     */
    public function getEmailLink(): string
    {
        if (!isset($this->_email)) {
            $me = KunenaUserHelper::getMyself();

            $this->_email = '';

            if ($this->email && (($this->_config->showEmail && (!($this->hideEmail ?? 1) || $me->isModerator())) || $me->isAdmin())) {
                $this->_email = HTMLHelper::_('email.cloak', $this->email);
            }
        }

        return $this->_email;
    }

    /**
     * Output gender.
     *
     * @param   bool  $translate  translate
     *
     * @return  string  One of: male, female or unknown.
     *
     * @since   Kunena 4.0
     */
    public function getGender($translate = true): string
    {
        switch ($this->gender) {
            case 1:
                $gender = 'male';
                break;
            case 2:
                $gender = 'female';
                break;
            default:
                $gender = 'unknown';
        }

        return $translate ? Text::_('COM_KUNENA_MYPROFILE_GENDER_' . $gender) : $gender;
    }

    /**
     * Returns the global \Kunena\Forum\Libraries\User\KunenaUser object, only creating it if it doesn't already exist.
     *
     * @param   null|int  $identifier  The user to load - Can be an integer or string - If string, it is converted to ID
     *                                 automatically.
     * @param   bool      $reload      Reload user from database.
     *
     * @return  KunenaUser
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public static function getInstance($identifier = null, $reload = false): KunenaUser
    {
        return KunenaUserHelper::get($identifier, $reload);
    }

    /**
     * Return last visit date.
     *
     * @return  KunenaDate
     *
     * @since   Kunena 6.0
     */
    public function getLastVisitDate(): KunenaDate
    {
        if (!$this->lastvisitDate || $this->lastvisitDate == "1000-01-01 00:00:00") {
            $date = KunenaDate::getInstance($this->registerDate);
        } else {
            $date = KunenaDate::getInstance($this->lastvisitDate);
        }

        return $date;
    }

    /**
     * Is the content of a link an image (an avatar: an <img>, a <picture>, a span around the image (the avatar of the icon set
     * SVG), or the icon of a user without avatar, span.kavatar)? A name in a span (span.profile) is text.
     *
     * @param   string  $content  The HTML of the content of the link.
     *
     * @return  boolean
     *
     * @since   Kunena 8.0
     */
    public static function isImageContent(string $content): bool
    {
        return (bool) preg_match('/^\s*(<img\b|<picture\b|<span\b[^>]*>\s*<img\b|<span\b[^>]*\bclass="[^"]*\bkavatar\b)/i', $content);
    }

    /**
     * @param   null|string  $name        name
     * @param   null|string  $title       title
     * @param   string       $rel         rel
     * @param   string       $task        task
     * @param   string       $class       class
     * @param   int          $catid       catid
     * @param   int          $avatarLink  avatar link
     *
     * @return  string
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function getLink($name = null, $title = null, $rel = 'nofollow', $task = '', $class = null, $catid = 0, $avatarLink = 0): string
    {
        if (!$name) {
            $name = $this->getName();
        }

        $key = "{$name}.{$title}.{$rel}.{$catid}";

        if (empty($this->_link[$key])) {
            if (!$title) {
                $title = Text::sprintf('COM_KUNENA_VIEW_USER_LINK_TITLE', $this->getName());
            }

            $class = !empty($class) ? $class : $this->getType($catid, 'class');

            if (!empty($class)) {
                if ($class == 'btn') {
                } elseif ($class == 'btn btn-outline-primary') {
                } elseif ($class == 'btn pull-right') {
                } elseif ($class == 'btn btn-outline-primary pull-right') {
                } else {
                    $class = $this->getType($catid, 'class');
                }
            }

            if (KunenaTemplate::getInstance()->tooltips()) {
                $class = $class . ' ' . KunenaTemplate::getInstance()->tooltips();
            }

            // A link around an avatar: a box around the whole image (kunena-imagelink), so that its tooltip is above the image. Inline,
            // its box was one line of text inside the image, the tooltip came over the image under the pointer and flickered.
            if (self::isImageContent((string) $name)) {
                $class = trim($class . ' kunena-imagelink');
            }

            if ($this->userid == Factory::getApplication()->getIdentity()->id && $avatarLink) {
                $link = KunenaFactory::getProfile()->getEditProfileURL($this->userid);
            } else {
                $link = $this->getURL(true, $task);
            }

            if (!empty($rel)) {
                $rels = 'rel="' . $rel . '"';
            } else {
                $rels = '';
            }

            if ($rels == 'rel="canonical"') {
                $robots = Factory::getApplication()->get('robots');

                if ($robots == 'noindex, follow' || $robots == 'noindex, nofollow') {
                    $rels = 'rel="nofollow"';
                }
            }

            if (!empty($link)) {
                $this->_link[$key] = "<a class=\"{$class}\" href=\"{$link}\" data-bs-toggle=\"tooltip\" title=\"{$title}\" {$rels}>{$name}</a>";
            } else {
                $this->_link[$key] = "<span class=\"{$class}\">{$name}</span>";
            }
        }

        return $this->_link[$key];
    }

    /**
     * Get users type as a string inside the specified category.
     *
     * @param   string  $name   name
     * @param   string  $title  title
     *
     * @param   string  $class  class
     *
     * @return  string
     *
     * @throws  Exception
     * @internal param int $catid Category id or 0 for global.
     *
     * @since    Kunena 5.1.0
     *
     * @internal param bool $code True if we want to return the code, otherwise return translation key.
     */
    public function getLinkNoStyle($name = null, $title = null, $class = null)
    {
        $optional_username = KunenaFactory::getTemplate()->params->get('optional_username');

        if ($optional_username == 0 || !$this->userid) {
            return false;
        }

        // The username or the real name as HTML, as getName() gives it to getLink(): it went into the link as it was stored.
        if (!$name) {
            if ($optional_username == 1) {
                $name = $this->escape((string) $this->username);
            } elseif ($optional_username == 2) {
                $name = $this->escape((string) $this->name);
            }
        }

        $key = "{$name}.{$title}";

        if (empty($this->_link[$key])) {
            if (!$title) {
                $title = Text::sprintf('COM_KUNENA_VIEW_USER_LINK_TITLE', $this->getName());
            }

            $link = $this->getURL();

            if (!empty($link)) {
                $this->_link[$key] = "<a class=\"{$class}\" href=\"{$link}\" data-bs-toggle=\"tooltip\" title=\"{$title}\">{$name}</a>";
            } else {
                $this->_link[$key] = "<span class=\"{$class}\">{$name}</span>";
            }
        }

        return $this->_link[$key];
    }

    /**
     * @return  string
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function getMessageOrdering(): string
    {
        static $default;

        if (\is_null($default)) {
            $default = KunenaConfig::getInstance()->defaultSort == 'desc' ? 'desc' : 'asc';
        }

        if ($this->exists()) {
            return $this->ordering != '0' ? ($this->ordering == '1' ? 'desc' : 'asc') : $default;
        }

        return $default == 'asc' ? 'asc' : 'desc';
    }

    /**
     * Retrieve the username from integration if it's enabled, it's the integration plugin which give the username
     *
     * @param   string  $visitorname  visitor name
     * @param   bool    $escape       escape
     *
     * @return string
     * @throws Exception
     * @since Kunena 1.6

     * @psalm-taint-escape ($escape is true ? 'html' : null)
     */
    public function getName($visitorname = '', $escape = true): string
    {
        $profile = KunenaFactory::getProfile();

        if (!$profile->enabled) {
            if (!$this->userid && !$this->name) {
                $name = $visitorname;
            } else {
                // The username, the real name or the display name: the configuration, or the choice of the user.
                $name = KunenaUserName::get($this);

                // A user who is deleted has no name: the one which is kept with his post (the feeds and the quotes had none).
                if ($name === '') {
                    $name = (string) $visitorname;
                }
            }

            if ($escape) {
                $name = htmlspecialchars($name, ENT_COMPAT, 'UTF-8');
            }

            return $name;
        }

        // The profile escapes the name only when asked: without $escape it escaped the name as text too (e-mails, popups, JSON).
        return $profile->getProfileName($this, $visitorname, $escape);
    }

    /**
     * Render personal text.
     *
     * @return  string
     *
     * @throws  Exception
     * @since   Kunena 4.0
     */
    public function getPersonalText()
    {
        if (!$this->_config->personal) {
            return false;
        }

        if (!isset($this->_personalText)) {
            $this->_personalText = KunenaParser::parseText((string) $this->personalText);
        }

        return $this->_personalText;
    }

    /**
     * Get the label for URL to private messages
     *
     * @return  string
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function getPrivateMsgLabel(): string
    {
        $private = KunenaFactory::getPrivateMessaging();

        if ($this->isMyself()) {
            $count = $private->getUnreadCount($this->userid);

            if ($count) {
                return Text::sprintf('COM_KUNENA_PMS_INBOX_NEW', $count);
            }

            return Text::_('COM_KUNENA_PMS_INBOX');
        }

        return Text::_('COM_KUNENA_PM_WRITE');
    }

    /**
     * Get link to private messages.
     *
     * @return  string  URL.
     *
     * @throws  Exception
     * @since   Kunena 4.0
     */
    public function getPrivateMsgLink(): string
    {
        if (!isset($this->_pm)) {
            $private = KunenaFactory::getPrivateMessaging();

            if (!$this->userid) {
                $this->_pm = '';
            } elseif ($this->isMyself()) {
                $count     = $private->getUnreadCount($this->userid);
                $this->_pm = $private->getInboxLink(
                    $count
                        ? Text::sprintf('COM_KUNENA_PMS_INBOX_NEW', $count)
                        : Text::_('COM_KUNENA_PMS_INBOX')
                );
            } else {
                $this->_pm = $private->getInboxLink(Text::_('COM_KUNENA_PM_WRITE'));
            }
        }

        return $this->_pm;
    }

    /**
     * Get the URL to private messages
     *
     * @return  string
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function getPrivateMsgURL(): string
    {
        $private = KunenaFactory::getPrivateMessaging();

        return $private->getInboxURL();
    }

    /**
     * @param   int        $catid    Category Id for the rank (user can have different rank in different categories).
     * @param   string     $type     Possible values: 'title' | 'image' | false (for object).
     * @param   bool|null  $special  True if special only, false if post count, otherwise combined.
     *
     * @return  stdClass|string|void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function getRank($catid = 0, $type = null, $special = null)
    {
        if (!$this->_config->showRanking) {
            return;
        }

        // Guests do not have post rank, they only have special rank.
        if ($special === false && !$this->userid) {
            return;
        }

        // First run? Initialize ranks.
        if (self::$_ranks === null) {
            $query = $this->_db->createQuery();
            $query->select('*');
            $query->from($this->_db->quoteName('#__kunena_ranks'));
            $this->_db->setQuery($query);

            try {
                self::$_ranks = $this->_db->loadObjectList('rankId');
            } catch (ExecutionFailureException $e) {
                KunenaError::displayDatabaseError($e);
            }
        }

        $userType = $special !== false ? $this->getType($catid, true) : 'count';

        // The rank of a Joomla user group of the user (it goes before the ranks of the administrators and the moderators, but after
        // a rank which was given to the user himself).
        $groupRankId = !\in_array($userType, ['guest', 'blocked', 'banned', 'count']) && $this->userid ? KunenaRankGroups::getRankIdForUser((int) $this->userid) : 0;

        if (isset(self::$_ranks[$this->rank]) && !\in_array($userType, ['guest', 'blocked', 'banned', 'count'])) {
            // Use rank specified to the user.
            $rank = self::$_ranks[$this->rank];
        } elseif ($groupRankId && isset(self::$_ranks[$groupRankId])) {
            // Use the rank of the group of the user.
            $rank = self::$_ranks[$groupRankId];
        } else {
            // Generate user rank.
            $rank              = new stdClass();
            $rank->rankId      = 0;
            $rank->rankTitle   = Text::_('COM_KUNENA_RANK_USER');
            $rank->rankMin     = 0;
            $rank->rankSpecial = 0;
            $rank->rankImage   = 'rank0.svg';

            switch ($userType) {
                case 'guest':
                    $rank->rankTitle   = Text::_('COM_KUNENA_RANK_VISITOR');
                    $rank->rankSpecial = 1;

                    foreach (self::$_ranks as $cur) {
                        if ($cur->rankSpecial == 1 && strstr($cur->rankImage, 'guest')) {
                            $rank = $cur;
                            break;
                        }
                    }
                    break;

                case 'blocked':
                    $rank->rankTitle   = Text::_('COM_KUNENA_RANK_BLOCKED');
                    $rank->rankSpecial = 1;
                    $rank->rankImage   = 'rankdisabled.svg';

                    foreach (self::$_ranks as $cur) {
                        if ($cur->rankSpecial == 1 && strstr($cur->rankImage, 'disabled')) {
                            $rank = $cur;
                            break;
                        }
                    }
                    break;

                case 'banned':
                    $rank->rankTitle   = Text::_('COM_KUNENA_RANK_BANNED');
                    $rank->rankSpecial = 1;
                    $rank->rankImage   = 'rankbanned.svg';

                    foreach (self::$_ranks as $cur) {
                        if ($cur->rankSpecial == 1 && strstr($cur->rankImage, 'banned')) {
                            $rank = $cur;
                            break;
                        }
                    }
                    break;

                case 'admin':
                case 'localadmin':
                    $rank->rankTitle   = Text::_('COM_KUNENA_RANK_ADMINISTRATOR');
                    $rank->rankSpecial = 1;
                    $rank->rankImage   = 'rankadmin.svg';

                    foreach (self::$_ranks as $cur) {
                        if (!empty($cur->rankImage)) {
                            if ($cur->rankSpecial == 1 && strstr($cur->rankImage, 'admin')) {
                                $rank = $cur;
                                break;
                            }
                        }
                    }
                    break;

                case 'globalmod':
                case 'moderator':
                    $rank->rankTitle   = Text::_('COM_KUNENA_RANK_MODERATOR');
                    $rank->rankSpecial = 1;
                    $rank->rankImage   = 'rankmod.svg';

                    foreach (self::$_ranks as $cur) {
                        if (
                            $cur->rankSpecial == 1
                            && (strstr($cur->rankImage, 'rankmod') || strstr($cur->rankImage, 'moderator'))
                        ) {
                            $rank = $cur;
                            break;
                        }
                    }
                    break;

                case 'user':
                case 'count':
                    foreach (self::$_ranks as $cur) {
                        if ($cur->rankSpecial == 0 && $cur->rankMin <= $this->posts && $cur->rankMin >= $rank->rankMin) {
                            $rank = $cur;
                        }
                    }
                    break;
            }
        }

        if ($special === true && !$rank->rankSpecial) {
            return;
        }

        if ($type == 'id') {
            return (int) $rank->rankId;
        }

        if ($type == 'title') {
            return Text::_($rank->rankTitle);
        }

        if (!$this->_config->rankImages) {
            // On a copy: the rank is the one of the list, which all the users share, and the special ranks are found by their image.
            $rank            = clone $rank;
            $rank->rankImage = null;
        }

        if ($type == 'image') {
            if (!$rank->rankImage) {
                return;
            }

            /**
             *  Rankimages 0 = Text Rank
             *             1 = Rank Image
             *             2 = Usergroup
             *             3 = Both Rank image and Usergroup
             */
            if ($this->_config->rankImages == 0) {
                return false;
            }

            if ($this->_config->rankImages == 1) {
                $url  = KunenaTemplate::getInstance()->getRankPath($rank->rankImage, true);
                $size = self::rankImageSizeAttributes(JPATH_SITE . '/media/kunena/ranks/' . $rank->rankImage);

                return '<img loading=lazy src="' . htmlspecialchars((string) $url, ENT_QUOTES, 'UTF-8') . '"' . $size . ' alt="' . htmlspecialchars(Text::_($rank->rankTitle), ENT_QUOTES, 'UTF-8') . '" />';
            }

            if ($this->_config->rankImages == 2) {
                return '<span class="ranksusergroups">' . self::getUserGroup($this->userid) . '</span>';
            }

            if ($this->_config->rankImages == 3) {
                $url  = KunenaTemplate::getInstance()->getRankPath($rank->rankImage, true);
                $size = self::rankImageSizeAttributes(JPATH_SITE . '/media/kunena/ranks/' . $rank->rankImage);

                return '<img loading=lazy src="' . htmlspecialchars((string) $url, ENT_QUOTES, 'UTF-8') . '"' . $size . ' alt="' . htmlspecialchars(Text::_($rank->rankTitle), ENT_QUOTES, 'UTF-8') . '" /><br>
				<span class="ranksusergroups">' . self::getUserGroup($this->userid) . '</span>';
            }

            if ($this->_config->rankImages == 4) {
                return self::rankCss($rank, $catid);
            }
        }

        return $rank;
    }

    /**
     * The attributes height and width of a rank image, or nothing when its size cannot be read (the image keeps its own size).
     *
     * @param   string  $location  The path of the image.
     *
     * @return  string
     *
     * @since   Kunena 8.0
     */
    private static function rankImageSizeAttributes(string $location): string
    {
        [$width, $height] = self::rankImageSize($location);

        return $width && $height ? ' height="' . $height . '" width="' . $width . '"' : '';
    }

    /**
     * The width and the height of a rank image. An SVG image (the images of Kunena) gives them in its attributes width and
     * height, else in its viewBox: the reader of Joomla (getimagesize) does not read SVG.
     *
     * @param   string  $location  The path of the image.
     *
     * @return  int[]  [width, height], [0, 0] when they cannot be read.
     *
     * @since   Kunena 8.0
     */
    public static function rankImageSize(string $location): array
    {
        if (!is_file($location)) {
            return [0, 0];
        }

        if (strtolower(pathinfo($location, PATHINFO_EXTENSION)) !== 'svg') {
            try {
                $properties = Image::getImageFileProperties($location);

                return [(int) $properties->width, (int) $properties->height];
            } catch (Exception) {
                return [0, 0];
            }
        }

        // The image is read as XML without any network access (no external entity is loaded).
        $svg = @simplexml_load_string((string) file_get_contents($location), null, LIBXML_NONET);

        if (!$svg) {
            return [0, 0];
        }

        $width  = (float) $svg['width'];
        $height = (float) $svg['height'];

        if ((!$width || !$height) && preg_match('/^\s*[-\d.]+[\s,]+[-\d.]+[\s,]+([\d.]+)[\s,]+([\d.]+)\s*$/', (string) $svg['viewBox'], $box)) {
            [$width, $height] = [(float) $box[1], (float) $box[2]];
        }

        return [(int) round($width), (int) round($height)];
    }

    /**
     * Return registration date.
     *
     * @return  KunenaDate
     *
     * @since   Kunena 6.0
     */
    public function getRegisterDate(): KunenaDate
    {
        return KunenaDate::getInstance($this->registerDate);
    }

    /**
     * Render user sidebar.
     *
     * @param   KunenaLayout  $layout  layout
     *
     * @return  mixed
     *
     * @throws Exception
     * @since   Kunena 5.0
     */
    public function getSideProfile(KunenaLayout $layout)
    {
        $view                  = clone $layout;
        $view->config          = $this->_config;
        $view->userkarma_title = $view->userkarma_minus = $view->userkarma_plus = '';

        if ($view->config->showKarma && $this->userid) {
            $view->userkarma_title = Text::_('COM_KUNENA_KARMA') . ': ' . $this->karma;

            if ($this->canSeeKarma()) {
                $topicicontype = KunenaFactory::getTemplate()->params->get('topicicontype');

                if ($topicicontype == 'svg') {
                    $karmaMinusIcon = '<span class="glyphicon-karma glyphicon glyphicon-minus-sign text-danger" data-bs-toggle="tooltip" title="' . Text::_('COM_KUNENA_KARMA_SMITE') . '"></span>';
                    $karmaPlusIcon  = '<span class="glyphicon-karma glyphicon glyphicon-plus-sign text-success" data-bs-toggle="tooltip" title="' . Text::_('COM_KUNENA_KARMA_APPLAUD') . '"></span>';
                } elseif ($topicicontype == 'fa') {
                    $karmaMinusIcon = '<i class="fa fa-minus-circle" data-bs-toggle="tooltip" title="' . Text::_('COM_KUNENA_KARMA_SMITE') . '"></i>';
                    $karmaPlusIcon  = '<i class="fa fa-plus-circle" data-bs-toggle="tooltip" title="' . Text::_('COM_KUNENA_KARMA_APPLAUD') . '"></i>';
                } else {
                    $karmaMinusIcon = '<span class="kicon-profile kicon-profile-minus" data-bs-toggle="tooltip" title="' . Text::_('COM_KUNENA_KARMA_SMITE') . '"></span>';
                    $karmaPlusIcon  = '<span class="kicon-profile kicon-profile-plus" data-bs-toggle="tooltip" title="' . Text::_('COM_KUNENA_KARMA_APPLAUD') . '"></span>';
                }

                $view->userkarma_minus = ' ' . HTMLHelper::_('link', 'index.php?option=com_kunena&view=user&task=karmadown&userid=' . $this->userid . '&' . Session::getFormToken() . '=1', $karmaMinusIcon);
                $view->userkarma_plus  = ' ' . HTMLHelper::_('link', 'index.php?option=com_kunena&view=user&task=karmaup&userid=' . $this->userid . '&' . Session::getFormToken() . '=1', $karmaPlusIcon);
            }
        }

        $view->userkarma = "{$view->userkarma_title} {$view->userkarma_minus} {$view->userkarma_plus}";

        if ($view->config->showUserStats) {
            $view->userrankimage = $this->getRank($layout->category->id, 'image');
            $view->userranktitle = $this->getRank($layout->category->id, 'title');
            $view->userposts     = $this->posts;
            $view->userthankyou  = $this->thankyou;
            $activityIntegration = KunenaFactory::getActivityIntegration();
            $view->userpoints    = $activityIntegration->getUserPoints($this->userid);
            $view->usermedals    = $activityIntegration->getUserMedals($this->userid);
        } else {
            $view->userrankimage = null;
            $view->userranktitle = null;
            $view->userposts     = null;
            $view->userthankyou  = null;
            $view->userpoints    = null;
            $view->usermedals    = null;
        }

        $view->personalText = $this->getPersonalText();

        $params = new Registry();
        $params->set('ksource', 'kunena');
        $params->set('kunena_view', 'topic');
        $params->set('kunena_layout', $layout->getLayout());

        $dispatcher = Factory::getApplication()->getDispatcher();
        PluginHelper::importPlugin('kunena');

        $dispatcher->dispatch('onKunenaSidebar', new KunenaSidebarEvent('onKunenaSidebar', [
            'userid' => $this->userid,
        ]));

        return KunenaFactory::getProfile()->showProfile($view, $params);
    }

    /**
     * Render user signature.
     *
     * @return  string
     *
     * @throws  Exception
     * @since   Kunena 4.0
     */
    public function getSignature()
    {
        if (!$this->_config->signature) {
            return false;
        }

        if (!isset($this->_signature)) {
            $this->_signature = KunenaParser::parseBBCode((string) $this->signature, $this, $this->_config->maxSig);
        }

        return $this->_signature;
    }

    /**
     * Get user socials info for the userprofile
     *
     * @return  KunenaUserSocials
     *
     * @throws  Exception
     * @since   Kunena 6.4.0
     */
    public function getSocialInfoUserProfile()
    {
        // The socials come with the user, no need to ask the database again.
        $socials = KunenaUserSocials::getInstance($this->userid, true, $this->exists() ? (string) $this->socials : null);

        return $socials;
    }

    /**
     * @return  integer
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function getStatus(): int
    {
        return KunenaUserHelper::getStatus($this->userid);
    }

    /**
     * @return  string
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function getStatusText(): string
    {
        return KunenaParser::parseText($this->status_text);
    }

    /**
     * Method to get the user table object.
     *
     * @param   string  $type    The user table name to be used.
     * @param   string  $prefix  The user table prefix to be used.
     *
     * @return  KunenaTable    The user table object.
     *
     * @since   Kunena 6.0
     */
    public function getTable($type = 'Kunena\\Forum\\Libraries\\Tables\\', $prefix = 'KunenaUsers')
    {
        static $tabletype = null;

        // Set a custom table type is defined
        if ($tabletype === null || $type != $tabletype['name'] || $prefix != $tabletype['prefix']) {
            $tabletype['name']   = $type;
            $tabletype['prefix'] = $prefix;
        }

        // Create the user table object
        $db          = Factory::getContainer()->get(DatabaseInterface::class);
        $tableObject = new KunenaUsers($db);

        return $tableObject;
    }

    /**
     * Return local time for the user.
     *
     * @return  KunenaDate  User time instance.
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function getTime(): KunenaDate
    {
        if (!isset($this->_time)) {
            // In the time zone of the site first: an unknown zone of the member (an offset of an old Joomla, like "5.5") ended his profile page with an
            // error for everybody, as Joomla's date refuses it too.
            $timezone    = Factory::getApplication()->get('offset', null);
            $this->_time = new KunenaDate('now', $timezone);

            if ($this->userid) {
                $timezone = KunenaUserHelper::getTimezone((int) $this->userid, $timezone);
            }

            try {
                $offset = new DateTimeZone($timezone);
                $this->_time->setTimezone($offset);
            } catch (Exception) {
                // An unknown time zone (a zone removed from PHP, a typo in the profile): the time stays in the zone of the site.
                Log::add(\sprintf('Kunena: unknown time zone "%s" of the user %d', $timezone, $this->userid), Log::WARNING, 'kunena');
            }
        }

        return $this->_time;
    }

    /**
     * @param   null|string  $layout  layout
     *
     * @return  string
     *
     * @since   Kunena 6.0
     */
    public function getTopicLayout($layout = null)
    {
        if ($layout == 'default') {
            $layout = null;
        }

        if (!$layout) {
            $layout = $this->_app->getUserState('com_kunena.topicLayout');
        }

        if (!$layout) {
            $layout = $this->view;
        }

        switch ($layout) {
            case 'flat':
            case 'threaded':
            case 'indented':
                break;
            default:
                $layout = $this->_config->topicLayout;
        }

        return $layout;
    }

    /**
     * Get users type as a string inside the specified category.
     *
     * @param   int   $catid  Category id or 0 for global.
     * @param   bool  $code   True if we want to return the code, otherwise return translation key.
     *
     * @return  string
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function getType($catid = 0, $code = false): string
    {
        static $types = [
            'admin'      => 'COM_KUNENA_VIEW_ADMIN',
            'localadmin' => 'COM_KUNENA_VIEW_ADMIN',
            'globalmod'  => 'COM_KUNENA_VIEW_GLOBAL_MODERATOR',
            'moderator'  => 'COM_KUNENA_VIEW_MODERATOR',
            'user'       => 'COM_KUNENA_VIEW_USER',
            'guest'      => 'COM_KUNENA_VIEW_VISITOR',
            'banned'     => 'COM_KUNENA_VIEW_BANNED',
            'blocked'    => 'COM_KUNENA_VIEW_BLOCKED',
        ];

        $catid               = (int) $catid;
        $adminCategories     = KunenaAccess::getInstance()->getAdminStatus($this);
        $moderatedCategories = KunenaAccess::getInstance()->getModeratorStatus($this);

        if ($this->userid == 0) {
            $type = 'guest';
        } elseif ($this->isBlocked() && !$this->isBanned()) {
            $type = 'blocked';
        } elseif ($this->isBanned()) {
            $type = 'banned';
        } elseif (!empty($adminCategories[0])) {
            $type = 'admin';
        } elseif (!empty($adminCategories[$catid])) {
            $type = 'localadmin';
        } elseif (!empty($moderatedCategories[0])) {
            $type = 'globalmod';
        } elseif (!empty($moderatedCategories[$catid])) {
            $type = 'moderator';
        } elseif (!$catid && !empty($moderatedCategories)) {
            $type = 'moderator';
        } else {
            $type = 'user';
        }
        if ($code === 'class') {
            $userClasses = KunenaFactory::getTemplate()->getUserClasses();

            return isset($userClasses[$type]) ? $userClasses[$type] : $userClasses[0] . $type;
        }

        return $code ? $type : $types[$type];
    }

    /**
     * @param   bool         $xhtml  xhtml
     * @param   string|null  $task   task
     *
     * @return  boolean|void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function getURL($xhtml = true, $task = '')
    {
        // Note: We want to link also existing users who have never visited Kunena before.
        if (!$this->userid || !$this->registerDate) {
            return false;
        }

        $me = KunenaUserHelper::getMyself();

        if (!$this->_config->pubProfile && !$me->exists()) {
            return false;
        }

        return KunenaFactory::getProfile()->getProfileURL($this->userid, $task, $xhtml);
    }

    /**
     * @param   integer  $userid  userid
     *
     * @return string
     *
     * @since   Kunena 6.0
     */
    public function getUserGroup(int $userid): string
    {
        $groups = array_values(array_filter(array_map('intval', Access::getGroupsByUser($userid, false))));

        if (!$groups) {
            return '<br/>';
        }

        // Every group of the user, in the order of the tree: the ids were joined ("2,8") and made a number (2), so a member of
        // Registered and of Super Users (or of a group of the site, VIP) was shown as Registered only.
        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->createQuery()
            ->select($db->quoteName('title'))
            ->from($db->quoteName('#__usergroups'))
            ->whereIn($db->quoteName('id'), $groups)
            ->order($db->quoteName('lft'));

        $titles = array_map(
            static fn ($title): string => htmlspecialchars((string) $title, ENT_QUOTES, 'UTF-8'),
            (array) $db->setQuery($query)->loadColumn()
        );

        return implode('<br/>', $titles) . '<br/>';
    }

    /**
     * Get website link from the user.
     *
     * @return  string  Link to the website.
     *
     * @since   Kunena 4.0
     */
    public function getWebsiteLink(): string
    {
        if (!isset($this->_website) && $this->websiteurl) {
            $this->_website = '';

            $url = $this->getWebsiteURL();

            $name = $this->getWebsiteName();

            $this->_website = '<a href="' . $this->escape($url) . '" target="_blank" rel="noopener noreferrer">' . $this->escape($name) . '</a>';
        }

        return (string) $this->_website;
    }

    /**
     * Get website name from the user.
     *
     * @return  string  Name to the website or the URL if the name isn't set.
     *
     * @since   Kunena 4.0
     */
    public function getWebsiteName()
    {
        if (!empty($this->websitename)) {
            return trim($this->websitename);
        }

        return $this->websiteurl;
    }

    /**
     * Get website URL from the user.
     *
     * @return  string  URL to the website.
     *
     * An address of http, https, ftp or ftps: a text without one of them gets http:// (javascript:x is http://javascript:x), for
     * the taint analysis of Psalm.
     * @noinspection PhpUndefinedClassInspection The taint kinds of Psalm 7 (url_*), which PhpStorm reads as classes.
     * @psalm-taint-escape url_scheme
     *
     * @since   Kunena 4.0
     */
    public function getWebsiteURL()
    {
        $url = $this->websiteurl;

        if (!empty($url) && !preg_match("~^(?:f|ht)tps?://~i", $this->websiteurl)) {
            $url = 'http://' . $url;
        }

        return $url;
    }

    /**
     * Checks if user has administrator permissions in the category.
     *
     * If no category is given or it doesn't exist, check will be done against global administrator permissions.
     *
     * @param   KunenaCategory|null  $category  category
     *
     * @return  boolean
     *
     * @throws Exception
     * @since   Kunena 6.0
     */
    public function isAdmin(?KunenaCategory $category = null): bool
    {
        return KunenaAccess::getInstance()->isAdmin($this, $category && $category->exists() ? $category->id : null);
    }

    /**
     * Returns true if user is authorised to do the action.
     *
     * @param   string           $action  action
     * @param   KunenaUser|null  $user    user
     *
     * @return  boolean
     *
     * @throws Exception
     * @since   Kunena 4.0
     */
    public function isAuthorised($action = 'read', ?KunenaUser $user = null): bool
    {
        return !$this->tryAuthorise($action, $user, false);
    }

    /**
     * Return if the user is banned, there are two cases banned for life (9999-12-31 23:59:59) and banned for a short
     * time with a date in near future
     *
     * @return  boolean
     *
     * @since   Kunena 6.0
     */
    public function isBanned()
    {
        // No ban: the column has the null date of the database by default. Only an empty value counted as no ban, so a user who
        // is blocked in Joomla (waiting for his activation, or blocked by an administrator) was banned too: the backend list
        // showed him banned and its switch sent "unban", which had no ban to lift, and his type was never "blocked".
        if (!$this->banned || $this->banned === '1000-01-01 00:00:00') {
            return false;
        }

        // The end of the ban decides, not the block of Joomla: the column keeps the end of the last ban, so a user whom an
        // administrator blocked after his ban ended was banned again (the same effects as above).
        if ($this->banned == '9999-12-31 23:59:59') {
            return true;
        }

        $expiration = new Date($this->banned);
        $now        = new Date();

        return $expiration->toUnix() > $now->toUnix();
    }

    /**
     * @return  boolean
     *
     * @since   Kunena 6.0
     */
    public function isBlocked(): bool
    {
        if ($this->blocked) {
            return true;
        }

        return false;
    }

    /**
     * Checks if user has moderator permissions in the category.
     *
     * If no category is given or it doesn't exist, check will be done against global moderator permissions.
     *
     * @param   KunenaCategory|null  $category  category
     *
     * @return  boolean
     *
     * @throws Exception
     * @since   Kunena 6.0
     */
    public function isModerator(?KunenaCategory $category = null): bool
    {
        return KunenaAccess::getInstance()->isModerator($this, $category && $category->exists() ? $category->id : null);
    }

    /**
     * Is the user an admin or a moderator of the forum or of any of its categories (isModerator() without a category is true only
     * for the admins and the moderators of the whole forum).
     *
     * @return  boolean
     *
     * @throws Exception
     * @since   Kunena 8.0
     */
    public function isModeratorAnywhere(): bool
    {
        $access = KunenaAccess::getInstance();

        return $this->isModerator() || (bool) $access->getModeratorStatus($this) || (bool) $access->getAdminStatus($this);
    }

    /**
     * Is the user me?
     *
     * @return  boolean
     *
     * @since   Kunena 6.0
     */
    public function isMyself(): bool
    {
        return KunenaUserHelper::getMyself()->userid == $this->userid;
    }

    /**
     * The choice of the user for "Display Age Or Birthdate": 0 the age, 1 the birthdate (also when it is not loaded), 2 the
     * birthday (day and month), 3 hidden. Any other number is hidden too.
     *
     * @return  integer
     *
     * @since   Kunena 8.0
     */
    private function getBirthdateChoice(): int
    {
        $choice = (int) ($this->displayAgeBirthdate ?? 1);

        return \in_array($choice, [0, 1, 2], true) ? $choice : 3;
    }

    /**
     * The choice for "Display Age Or Birthdate" of a new profile: the option of the configuration, the birthday (2) when it is not
     * one of the four choices.
     *
     * @return  integer
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    public static function getDefaultBirthdateChoice(): int
    {
        $choice = (string) (KunenaFactory::getConfig()->defaultDisplayAgeBirthdate ?? '');

        return \in_array($choice, ['0', '1', '2', '3'], true) ? (int) $choice : 2;
    }

    /**
     * Is there a birthdate, birthday or age to show? The same for every visitor, the user himself included.
     *
     * @return  boolean
     *
     * @since   Kunena 7.1
     */
    public function hasBirthdate(): bool
    {
        if (!$this->birthdate || (string) $this->birthdate === '1000-01-01') {
            return false;
        }

        return match ($this->getBirthdateChoice()) {
            0       => $this->getAge() !== null,
            3       => false,
            default => true,
        };
    }

    /**
     * The age, the birthdate or the birthday as the user chose to show it (HTML, empty when there is nothing to show).
     *
     * @return  string
     *
     * @throws  Exception
     * @since   Kunena 7.1
     */
    public function getBirthdateDisplay(): string
    {
        if (!$this->hasBirthdate()) {
            return '';
        }

        // The birthday does not go through toKunena(), which shows "Unknown" for a year before 1902.
        return match ($this->getBirthdateChoice()) {
            0       => (string) $this->getAge(),
            2       => KunenaDate::getInstance($this->birthdate)->format(Text::_('COM_KUNENA_LIB_DATE_DAY_MONTH_FMT')),
            default => KunenaDate::getInstance($this->birthdate)->toSpan('date', 'ago', 'utc'),
        };
    }

    /**
     * The label of getBirthdateDisplay().
     *
     * @return  string
     *
     * @since   Kunena 7.1
     */
    public function getBirthdateLabel(): string
    {
        return Text::_($this->getBirthdateChoice() === 0 ? 'COM_KUNENA_AGE' : 'COM_KUNENA_MYPROFILE_BIRTHDATE');
    }

    /**
     * The age of the user in years, from his birthdate (null without a birthdate).
     *
     * @param   integer|null  $now  The time (now when null).
     *
     * @return  integer|null
     *
     * @since   Kunena 8.0
     */
    public function getAge(?int $now = null): ?int
    {
        if (!$this->birthdate || (string) $this->birthdate === '1000-01-01') {
            return null;
        }

        $birthdate = date_create_immutable((string) $this->birthdate, new DateTimeZone('UTC'));

        if (!$birthdate) {
            return null;
        }

        $age = $birthdate->diff(date_create_immutable('@' . ($now ?? time())));

        // A birthdate after today is no age (the difference counted it as one).
        return $age->invert ? null : $age->y;
    }

    /**
     * Method to load a \Kunena\Forum\Libraries\User\KunenaUser object by userid.
     *
     * @param   mixed  $id  The user id of the user to load.
     *
     * @return  boolean True on success
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function load($id): bool
    {
        // Create the user table object
        $table = $this->getTable();

        if ($table) {
            // Load the KunenaTableUser object based on the user id
            if ($id > 0) {
                $this->_exists = $table->load($id);
            }

            // Assuming all is well at this point lets bind the data
            $this->bind($table->getProperties());

            // Set showOnline and the choice for the birthdate if user doesn't exist (if we will save the user)
            if (!$this->_exists) {
                $this->showOnline          = 1;
                $this->displayAgeBirthdate = self::getDefaultBirthdateChoice();
            }

            $this->_loaded = $this->_exists ? $this->shared() : [];

            return $this->_exists;
        }

        return false;
    }

    /**
     * The values of the columns. Other requests change them too: a moderator, or the readers of the posts of the user.
     *
     * @return  array
     *
     * @since   Kunena 8.0
     */
    private function shared(): array
    {
        return [
            'status'              => $this->status,
            'status_text'         => $this->status_text,
            'view'                => $this->view,
            'signature'           => $this->signature,
            'moderator'           => $this->moderator,
            'banned'              => $this->banned,
            'ordering'            => $this->ordering,
            'posts'               => $this->posts,
            'avatar'              => $this->avatar,
            'timestamp'           => $this->timestamp,
            'karma'               => $this->karma,
            'group_id'            => $this->group_id,
            'uhits'               => $this->uhits,
            'personalText'        => $this->personalText,
            'gender'              => $this->gender,
            'birthdate'           => $this->birthdate,
            'location'            => $this->location,
            'websitename'         => $this->websitename,
            'websiteurl'          => $this->websiteurl,
            'rank'                => $this->rank,
            'hideEmail'           => $this->hideEmail,
            'showOnline'          => $this->showOnline,
            'displayAgeBirthdate' => $this->displayAgeBirthdate,
            'canSubscribe'        => $this->canSubscribe,
            'userListtime'        => $this->userListtime,
            'thankyou'            => $this->thankyou,
            'ip'                  => $this->ip,
            'language'            => $this->language,
        ];
    }

    /**
     * Add to a number of the user (posts, karma), to the one which is in the database now: of two changes at the same time one was lost.
     *
     * @param   string  $field  posts or karma.
     * @param   int     $delta  What is added.
     *
     * @return  boolean
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    public function addTo(string $field, int $delta): bool
    {
        if (!\in_array($field, ['posts', 'karma'], true)) {
            throw new InvalidArgumentException($field);
        }

        if (!$this->_exists) {
            $this->$field = (int) $this->$field + $delta;

            return $this->save();
        }

        $db    = Factory::getContainer()->get(DatabaseInterface::class);
        $where = $db->quoteName('userid') . ' = ' . (int) $this->userid;
        $db->setQuery(
            $db->createQuery()
                ->update($db->quoteName('#__kunena_users'))
                ->set($db->quoteName($field) . ' = COALESCE(' . $db->quoteName($field) . ', 0) + (' . $delta . ')')
                ->where($where)
        )->execute();

        $this->$field          = (int) $db->setQuery($db->createQuery()->select($db->quoteName($field))->from($db->quoteName('#__kunena_users'))->where($where))->loadResult();
        $this->_loaded[$field] = $this->$field;

        KunenaAccess::getInstance()->clearCache();
        KunenaLayoutCache::clear();

        return true;
    }

    /**
     * @param   string  $name  name
     *
     * @return string
     *
     * @throws Exception
     * @since   Kunena 6.0
     */
    public function profileIcon(string $name): string
    {
        switch ($name) {
            case 'gender':
                switch ($this->gender) {
                    case 1:
                        $gender = 'male';
                        break;
                    case 2:
                        $gender = 'female';
                        break;
                    default:
                        $gender = 'unknown';
                }

                $title = Text::sprintf('COM_KUNENA_MYPROFILE_GENDER_GENDER', Text::_('COM_KUNENA_MYPROFILE_GENDER_' . $gender));

                return '<span class="kicon-profile kicon-profile-gender-' . $gender . '" data-bs-toggle="tooltip" data-placement="right" title="' . $title . '">' . KunenaIcons::$gender() . '</span>';
            case 'birthdate':
                if (!$this->hasBirthdate()) {
                    return '';
                }

                // What he chose to show: the display of the full date is HTML, the title has its text only.
                $title = match ($this->getBirthdateChoice()) {
                    0       => Text::sprintf('COM_KUNENA_MYPROFILE_AGE_AGE', $this->getBirthdateDisplay()),
                    1       => Text::sprintf('COM_KUNENA_MYPROFILE_BIRTHDATE_BIRTHDATE', KunenaDate::getInstance($this->birthdate)->toKunena('date', 'utc')),
                    default => Text::sprintf('COM_KUNENA_MYPROFILE_BIRTHDATE_BIRTHDATE', $this->getBirthdateDisplay()),
                };

                return '<span data-bs-toggle="tooltip" data-placement="right" title="' . $this->escape($title) . '" >' . KunenaIcons::birthdate() . '</span>';

            case 'location':
                if ($this->location) {
                    return '<span data-bs-toggle="tooltip" data-placement="right" title="' . $this->escape($this->location) . '">' . KunenaIcons::location() . '</span>';
                }
                break;
            case 'website':
                $url = (string) $this->getWebsiteURL();

                if (!$this->websitename) {
                    $websitename = $this->websiteurl;
                } else {
                    $websitename = $this->websitename;
                }

                if ($this->websiteurl) {
                    return '<a href="' . $this->escape($url) . '" target="_blank" rel="noopener noreferrer"><span data-bs-toggle="tooltip" data-placement="right" title="' . $this->escape($websitename) . '">' . KunenaIcons::globe() . '</span></a>';
                }
                break;
            case 'private':
                // Not to a user who is gone (deleted in Joomla): his posts keep his id, and the button opened a message to nobody.
                if (!$this->exists()) {
                    return false;
                }

                $pms = KunenaFactory::getPrivateMessaging();

                if (empty($pms->showIcon($this->userid))) {
                    return false;
                }

                return '<span data-bs-toggle="tooltip" data-placement="right" title="' . Text::_('COM_KUNENA_VIEW_PMS') . '" >' . $pms->showIcon($this->userid) . '</span>';
            case 'email':
                if (empty($this->email)) {
                    return '';
                }

                // Escaped in the href too, as in the title: an address of an integration or an import is not checked by Joomla.
                return '<a href="mailto:' . $this->escape($this->email) . '" data-bs-toggle="tooltip" data-placement="right" title="' . $this->escape($this->email) . '">' . KunenaIcons::email() . '</a>';
            case 'profile':
                if (!$this->userid) {
                    return false;
                }

                return $this->getLink('<span class="profile" data-bs-toggle="tooltip" title="' . Text::_('COM_KUNENA_VIEW_PROFILE') . '"></span>');
        }

        // Unknown icon, or nothing to show (for example an empty location): the method returns a string.
        return '';
    }

    /**
     * Get users type as a string inside the specified category.
     *
     * @param   object   $rank   Rank
     * @param   integer  $catid  Catid
     *
     * @return string
     *
     * @throws Exception
     * @since   Kunena 6.0
     */
    public function rankCss(object $rank, int $catid): string
    {
        $ktemplate     = KunenaFactory::getTemplate();
        $topicicontype = $ktemplate->params->get('topicicontype');

        $stylesecond = '';
        $stylethird  = '';
        $stylefourth = '';
        $stylelast   = '';

        if ($rank->rankTitle == 'COM_KUNENA_SAMPLEDATA_RANK1') {
            $stylesecond = 'style="color:#e8f7ff;"';
            $stylethird  = 'style="color:#e8f7ff;"';
            $stylefourth = 'style="color:#e8f7ff;"';
            $stylelast   = 'style="color:#e8f7ff;"';
        } elseif ($rank->rankTitle == 'COM_KUNENA_SAMPLEDATA_RANK2') {
            $stylethird  = 'style="color:#e8f7ff;"';
            $stylefourth = 'style="color:#e8f7ff;"';
            $stylelast   = 'style="color:#e8f7ff;"';
        } elseif ($rank->rankTitle == 'COM_KUNENA_SAMPLEDATA_RANK3') {
            $stylefourth = 'style="color:#e8f7ff;"';
            $stylelast   = 'style="color:#e8f7ff;"';
        } elseif ($rank->rankTitle == 'COM_KUNENA_SAMPLEDATA_RANK4') {
            $stylelast = 'style="color:#e8f7ff;"';
        }
        // Nothing to do here

        return KunenaLayout::factory('Widget/Ranks')
            ->set('type', $this->getType($catid, true))
            ->set('topicicontype', $topicicontype)
            ->set('rank', $rank)
            ->set('stylesecond', $stylesecond)
            ->set('stylethird', $stylethird)
            ->set('stylefourth', $stylefourth)
            ->set('stylelast', $stylelast);
    }

    /**
     * Method to save the \Kunena\Forum\Libraries\User\KunenaUser object to the database.
     *
     * @param   boolean  $updateOnly  Save the object only if not a new user.
     *
     * @return  boolean True on success.
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function save($updateOnly = false): bool
    {
        // Create the user table object
        $table  = $this->getTable();

        $properties = ['userid' => $this->userid] + $this->shared();

        // The texts of the profile fit their columns: with a strict database one long text (a place, the name of a website) was
        // an error and nothing of the profile was saved. A website address which does not fit is no address (a part of it
        // would be a wrong link).
        foreach (['location' => 50, 'websitename' => 50, 'status_text' => 191, 'avatar' => 191] as $field => $length) {
            if (\is_string($properties[$field]) && mb_strlen($properties[$field]) > $length) {
                $properties[$field] = mb_substr($properties[$field], 0, $length);
            }
        }

        if (\is_string($properties['websiteurl']) && mb_strlen($properties['websiteurl']) > 50) {
            $properties['websiteurl'] = '';
        }

        // TINYTEXT: 255 bytes.
        if (\is_string($properties['personalText']) && \strlen($properties['personalText']) > 255) {
            $properties['personalText'] = mb_strcut($properties['personalText'], 0, 255, 'UTF-8');
        }

        // A user who was not loaded by load() has no choice yet: the first save stores the one of the configuration.
        if (!$this->_exists && $properties['displayAgeBirthdate'] === null) {
            $properties['displayAgeBirthdate'] = self::getDefaultBirthdateChoice();
        }

        // What this request did not change stays as it is in the database (null: the column is left out). The ban which a moderator gave while
        // the user sent a post was taken back by the save of his number of posts.
        if ($this->_exists) {
            foreach ($this->_loaded as $field => $value) {
                if ($properties[$field] === $value) {
                    $properties[$field] = null;
                }
            }
        }

        $table->bind($properties);
        $table->exists($this->_exists);

        // Check and store the object.
        try {
            $table->check();
        } catch (Exception $e) {
            throw new Exception($e->getMessage());
        }

        // Are we creating a new user
        $isnew = !$this->_exists;

        // If we aren't allowed to create new users return
        if (!$this->userid || ($isnew && $updateOnly)) {
            return true;
        }

        // A row of the forum is for a user of Joomla: a save for a number which is no user (a request of the backend with such a
        // number) must not leave a row behind.
        if ($isnew) {
            $db    = Factory::getContainer()->get(DatabaseInterface::class);
            $query = $db->createQuery()
                ->select($db->quoteName('id'))
                ->from($db->quoteName('#__users'))
                ->where($db->quoteName('id') . ' = ' . (int) $this->userid);
            $db->setQuery($query);

            if (!$db->loadResult()) {
                return false;
            }
        }

        // Store the user data in the database
        try {
            $result = $table->store();
        } catch (Exception $e) {
            throw new Exception($e->getMessage());
        }

        $access = KunenaAccess::getInstance();
        $access->clearCache();

        // The copies of the widgets show users (the latest member, who is online): emptied as by the save of the other objects of
        // the forum (KunenaDatabaseObject), else a new name stayed in them until their time ended.
        if ($result) {
            KunenaLayoutCache::clear();
            $this->_loaded = $isnew ? [] : $this->shared();
        }

        // Set the id for the \Kunena\Forum\Libraries\User\KunenaUser object in case we created a new user.
        if ($result && $isnew) {
            $this->load($table->userid);

            // Self::$_instances [$table->id] = $this;
        }

        return $result;
    }

    /**
     * @param   string  $layout  layout
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function setTopicLayout($layout = 'default'): void
    {
        if ($layout != 'default') {
            $layout = $this->getTopicLayout($layout);
        }

        $this->_app->setUserState('com_kunena.topicLayout', $layout);

        if ($this->userid && $this->view != $layout) {
            $this->view = $layout;
            $this->save(true);
        }
    }

    /**
     * Throws an exception if user isn't authorised to do the action.
     *
     * @param   string           $action  action
     * @param   KunenaUser|null  $user    user
     * @param   bool             $throw   throw
     *
     * @return  KunenaExceptionAuthorise|boolean
     *
     * @throws Exception
     * @since   Kunena 4.0
     */
    public function tryAuthorise($action = 'read', ?KunenaUser $user = null, $throw = true)
    {
        // Special case to ignore authorisation.
        if ($action == 'none') {
            return false;
        }

        // Load user if not given.
        if ($user === null) {
            $user = KunenaUserHelper::getMyself();
        }

        $config    = KunenaConfig::getInstance();
        $exception = null;

        switch ($action) {
            case 'read':
                if (!$user->exists() && !$config->pubProfile) {
                    $exception = new KunenaExceptionAuthorise(Text::_('COM_KUNENA_PROFILEPAGE_NOT_ALLOWED_FOR_GUESTS'), 403);
                } elseif (!isset($this->registerDate)) {
                    // A user who does not exist (any more) was "not available for guests", to a member too.
                    $exception = new KunenaExceptionAuthorise(Text::_('COM_KUNENA_USER_UNKNOWN'), 404);
                }
                break;
            case 'edit':
                if (!isset($this->registerDate) || (!$this->isMyself() && !$user->isAdmin() && !$user->isModerator())) {
                    $exception = new KunenaExceptionAuthorise(Text::sprintf('COM_KUNENA_VIEW_USER_EDIT_AUTH_FAILED', $this->getName()), $user->exists() ? 403 : 401);
                }

                // Only an administrator changes the profile of an administrator or of another moderator (the rule of the bans): a moderator
                // saved the signature, the avatar and the settings of the other moderators.
                if ($user->isModerator() && ($this->isAdmin() || ($this->isModeratorAnywhere() && !$this->isMyself())) && !$user->isAdmin()) {
                    $exception = new KunenaExceptionAuthorise(Text::sprintf('COM_KUNENA_VIEW_USER_EDIT_AUTH_FAILED', $this->getName()), $user->exists() ? 403 : 401);
                }

                $banned = $user->isBanned();

                if ($banned) {
                    $banned = KunenaBan::getInstanceByUserid($user->userid, true);

                    if (!$banned->isLifetime()) {
                        $exception = new KunenaExceptionAuthorise(Text::sprintf('COM_KUNENA_POST_ERROR_USER_BANNED_NOACCESS_EXPIRY', KunenaDate::getInstance($banned->expiration)->toKunena()), 403);
                    } else {
                        $exception = new KunenaExceptionAuthorise(Text::_('COM_KUNENA_POST_ERROR_USER_BANNED_NOACCESS'), 403);
                    }
                }
                break;
            case 'ban':
                $banInfo = KunenaBan::getInstanceByUserid($this->userid, true);

                try {
                    $banInfo->canBan();
                } catch (Exception $e) {
                    $exception = new KunenaExceptionAuthorise($e->getMessage(), $user->exists() ? 403 : 401);
                }
                break;
            default:
                throw new InvalidArgumentException(Text::sprintf('COM_KUNENA_LIB_AUTHORISE_INVALID_ACTION', $action), 500);
        }

        // Throw or return the exception.
        if ($throw && $exception) {
            throw $exception;
        }

        return $exception;
    }
}
