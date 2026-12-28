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

use AllowDynamicProperties;
use Exception;
use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\Database\Exception\ExecutionFailureException;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Cache\KunenaCacheHelper;
use Kunena\Forum\Libraries\Error\KunenaError;
use stdClass;

/**
 * Class KunenaUserSocials
 *
 * @property string $x_social
 * @property string $facebook
 * @property string $myspace
 * @property string $linkedin
 * @property string $linkedin_company
 * @property string $digg
 * @property string $github
 * @property string $microsoft
 * @property string $blogspot
 * @property string $flickr
 * @property string $instagram
 * @property string $qqsocial
 * @property string $qzone
 * @property string $weibo
 * @property string $wechat
 * @property string $vk
 * @property string $telegram
 * @property string $apple
 * @property string $vimeo
 * @property string $whatsapp
 * @property string $youtube
 * @property string $ok
 * @property string $pinterest
 * @property string $reddit
 * @property string $bluesky_app
 * @property string $threads
 * @property string $signal
 *
 * @since   Kunena 6.4
 */
#[AllowDynamicProperties]
class KunenaUserSocials
{
    /**
     * The providers which are shut down: they are not in the default list any more.
     *
     * @since   Kunena 8.0
     */
    public const array RETIRED = ['skype', 'yim', 'google'];

    /**
     * @var    string  x_social
     * @since  Kunena 6.4.0
     */
    public mixed $x_social = '';

    /**
     * @var    string  Facebook
     * @since  Kunena 6.4.0
     */
    public mixed $facebook = '';

    /**
     * @var    string  Myspace
     * @since  Kunena 6.4.0
     */
    public mixed $myspace = '';

    /**
     * @var    string  Linkedin
     * @since  Kunena 6.4.0
     */
    public mixed $linkedin = '';

    /**
     * @var    string Linkedin_company
     * @since  Kunena 6.4.0
     */
    public mixed $linkedin_company = '';

    /**
     * @var    string    Digg
     * @since  Kunena 6.4.0
     */
    public mixed $digg = '';

    /**
     * @var    string  Github
     * @since  Kunena 6.4.0
     */
    public mixed $github = '';

    /**
     * @var    string  Microsoft
     * @since  Kunena 6.4.0
     */
    public mixed $microsoft = '';

    /**
     * @var    string  Blogspot
     * @since  Kunena 6.4.0
     */
    public mixed $blogspot = '';

    /**
     * @var    string  Flickr
     * @since  Kunena 6.4.0
     */
    public mixed $flickr = '';

    /**
     * @var    string  Instagram
     * @since  Kunena 6.4.0
     */
    public mixed $instagram = '';

    /**
     * @var    string  Qqsocial
     * @since  Kunena 6.4.0
     */
    public mixed $qqsocial = '';

    /**
     * @var    string  Qzone
     * @since  Kunena 6.4.0
     */
    public mixed $qzone = '';

    /**
     * @var    string  Weibo
     * @since  Kunena 6.4.0
     */
    public mixed $weibo = '';

    /**
     * @var    string  Wechat
     * @since  Kunena 6.4.0
     */
    public mixed $wechat = '';

    /**
     * @var    string  Vk
     * @since  Kunena 6.4.0
     */
    public mixed $vk = '';

    /**
     * @var    string  Telegram
     * @since  Kunena 6.4.0
     */
    public mixed $telegram = '';

    /**
     * @var    string  Apple
     * @since  Kunena 6.4.0
     */
    public mixed $apple = '';

    /**
     * @var    string  Vimeo
     * @since  Kunena 6.4.0
     */
    public mixed $vimeo = '';

    /**
     * @var    string  Whatsapp
     * @since  Kunena 6.4.0
     */
    public mixed $whatsapp = '';

    /**
     * @var    string  Youtube
     * @since  Kunena 6.4.0
     */
    public mixed $youtube = '';

    /**
     * @var    string  Ok
     * @since  Kunena 6.4.0
     */
    public mixed $ok = '';

    /**
     * @var    string  Pinterest
     * @since  Kunena 6.4.0
     */
    public mixed $pinterest = '';

    /**
     * @var    string  Reddit
     * @since  Kunena 6.4.0
     */
    public mixed $reddit = '';

    /**
     * @var    string  Bluesky_app
     * @since  Kunena 6.4.0
     */
    public mixed $bluesky_app = '';

    /**
     * @var    string  Threads
     * @since  Kunena 6.4.0
     */
    public mixed $threads = '';

    /**
     * @var    string  Signal
     * @since  Kunena 8.0
     */
    public mixed $signal = '';

    protected $userid = 0;

    /**
     * The entries of the user for websites which the admin removed from the list: not shown, but kept in the database.
     *
     * @var    array
     * @since  Kunena 8.0
     */
    private array $unlisted = [];

    /**
     * The providers of the request, null until they are read.
     *
     * @var    object|null
     * @since  Kunena 8.0
     */
    private static ?object $providers = null;

    /**
     * Add the JSON content in column params for the current user if it's empty
     *
     * @return  void
     *
     * @since   Kunena 6.4
     */
    public static function addSocialsParams()
    {
        $user = KunenaUserHelper::getMyself();

        if ($user->userid > 0 && empty($user->socials)) {
            $db    = Factory::getContainer()->get('DatabaseDriver');
            $query = $db->createQuery();

            $fields = [
                $db->quoteName('socials') . ' = ' . $db->quote(json_encode(self::getProviders())),
            ];

            $conditions = [
                $db->quoteName('userid') . ' = ' . $user->userid,
            ];

            $query->update($db->quoteName('#__kunena_users'))->set($fields)->where($conditions);
            $db->setQuery($query);

            try {
                $db->execute();
            } catch (ExecutionFailureException $e) {
                KunenaError::displayDatabaseError($e);
            }
        }
    }

    /**
     * @param   mixed  $properties  properties
     *
     * @return  void
     *
     * @since   Kunena 6.4
     */
    public function bind($properties): void
    {
        $this->setProperties($properties);
    }

    /**
     * Messages per page
     *
     * @return  void
     *
     * @since   Kunena 6.4
     */
    public function check(): void
    {
        // A value keeps the length of the field of the form (maxlength 100), also when the request comes without the form: any
        // length was stored and shown as a link, and the values of all the networks are one text of the database, which a few
        // very long values made too big to be saved.
        foreach (get_object_vars($this) as $social) {
            if (\is_object($social) && \is_string($social->value ?? null) && mb_strlen($social->value) > 100) {
                $social->value = mb_substr($social->value, 0, 100);
            }
        }
    }

    /**
     * The rows of the providers which the admin made (view Socials of the backend), empty when the admin made none.
     *
     * @return  array
     *
     * @since   Kunena 8.0
     */
    public static function getCustomProviderRows(): array
    {
        $rows = ComponentHelper::getParams('com_kunena')->get('socials', []);

        return \is_object($rows) || \is_array($rows) ? array_values(array_map(static fn ($row) => (array) $row, (array) $rows)) : [];
    }

    /**
     * Default JSON structure of the socials column
     *
     * @return  string
     *
     * @since   Kunena 7.1
     */
    public static function getDefaultSocialsJson(): string
    {
        return <<<'JSON'
{
    "x_social": {
        "value": "",
        "url": "https://x.com/##VALUE##",
        "title": "COM_KUNENA_MYPROFILE_X_SOCIAL",
        "nourl": 0,
        "fa": "fa-brands fa-x-twitter"
    },
    "facebook": {
        "value": "",
        "url": "https://www.facebook.com/##VALUE##",
        "title": "COM_KUNENA_MYPROFILE_FACEBOOK",
        "nourl": 0,
        "fa": "fa-brands fa-facebook"
    },
    "myspace": {
        "value": "",
        "url": "https://www.myspace.com/##VALUE##",
        "title": "COM_KUNENA_MYPROFILE_MYSPACE",
        "nourl": 0,
        "fa": "fa-solid fa-square-share-nodes"
    },
    "linkedin": {
        "value": "",
        "url": "https://www.linkedin.com/in/##VALUE##",
        "title": "COM_KUNENA_MYPROFILE_LINKEDIN",
        "nourl": 0,
        "fa": "fa-brands fa-linkedin"
    },
    "linkedin_company": {
        "value": "",
        "url": "https://www.linkedin.com/company/##VALUE##",
        "title": "COM_KUNENA_MYPROFILE_LINKEDIN_COMPANY",
        "nourl": 0,
        "fa": "fa-brands fa-linkedin"
    },
    "digg": {
        "value": "",
        "url": "https://www.digg.com/users/##VALUE##",
        "title": "COM_KUNENA_MYPROFILE_DIGG",
        "nourl": 0,
        "fa": "fa-brands fa-digg"
    },
    "github": {
        "value": "",
        "url": "https://www.github.com/##VALUE##",
        "title": "COM_KUNENA_MYPROFILE_GITHUB",
        "nourl": 0,
        "fa": "fa-brands fa-github"
    },
    "microsoft": {
        "value": "",
        "url": "##VALUE##",
        "title": "COM_KUNENA_MYPROFILE_MICROSOFT",
        "nourl": 1,
        "fa": "fa-brands fa-microsoft"
    },
    "blogspot": {
        "value": "",
        "url": "https://##VALUE##.blogspot.com/",
        "title": "COM_KUNENA_MYPROFILE_BLOGSPOT",
        "nourl": 0,
        "fa": "fa-solid fa-square-share-nodes"
    },
    "flickr": {
        "value": "",
        "url": "https://www.flickr.com/##VALUE##",
        "title": "COM_KUNENA_MYPROFILE_FLICKR",
        "nourl": 0,
        "fa": "fa-brands fa-flickr"
    },
    "instagram": {
        "value": "",
        "url": "https://www.instagram.com/##VALUE##/",
        "title": "COM_KUNENA_MYPROFILE_INSTAGRAM",
        "nourl": 0,
        "fa": "fa-brands fa-instagram"
    },
    "qqsocial": {
        "value": "",
        "url": "##VALUE##",
        "title": "COM_KUNENA_MYPROFILE_QQSOCIAL",
        "nourl": 1,
        "fa": "fa-solid fa-square-share-nodes"
    },
    "qzone": {
        "value": "",
        "url": "https://user.qzone.qq.com/##VALUE##",
        "title": "COM_KUNENA_MYPROFILE_QZONE",
        "nourl": 0,
        "fa": "fa-solid fa-square-share-nodes"
    },
    "weibo": {
        "value": "",
        "url": "https://weibo.com/##VALUE##",
        "title": "COM_KUNENA_MYPROFILE_WEIBO",
        "nourl": 0,
        "fa": "fa-brands fa-weibo"
    },
    "wechat": {
        "value": "",
        "url": "##VALUE##",
        "title": "COM_KUNENA_MYPROFILE_WECHAT",
        "nourl": 1,
        "fa": "fa-solid fa-square-share-nodes"
    },
    "vk": {
        "value": "",
        "url": "https://vk.com/##VALUE##",
        "title": "COM_KUNENA_MYPROFILE_VK",
        "nourl": 0,
        "fa": "fa-brands fa-vk"
    },
    "telegram": {
        "value": "",
        "url": "https://t.me/##VALUE##",
        "title": "COM_KUNENA_MYPROFILE_TELEGRAM",
        "nourl": 0,
        "fa": "fa-brands fa-telegram"
    },
    "apple": {
        "value": "",
        "url": "##VALUE##",
        "title": "COM_KUNENA_MYPROFILE_APPLE",
        "nourl": 1,
        "fa": "fa-brands fa-apple"
    },
    "vimeo": {
        "value": "",
        "url": "https://vimeo.com/##VALUE##",
        "title": "COM_KUNENA_MYPROFILE_VIMEO",
        "nourl": 0,
        "fa": "fa-brands fa-vimeo"
    },
    "whatsapp": {
        "value": "",
        "url": "https://wa.me/##VALUE##",
        "title": "COM_KUNENA_MYPROFILE_WHATSAPP",
        "nourl": 0,
        "fa": "fa-brands fa-whatsapp"
    },
    "youtube": {
        "value": "",
        "url": "https://www.youtube.com/##VALUE##",
        "title": "COM_KUNENA_MYPROFILE_YOUTUBE",
        "nourl": 0,
        "fa": "fa-brands fa-youtube"
    },
    "ok": {
        "value": "",
        "url": "https://ok.ru/##VALUE##",
        "title": "COM_KUNENA_MYPROFILE_OK",
        "nourl": 0,
        "fa": "fa-solid fa-square-share-nodes"
    },
    "pinterest": {
        "value": "",
        "url": "https://pinterest.com/##VALUE##",
        "title": "COM_KUNENA_MYPROFILE_PINTEREST",
        "nourl": 0,
        "fa": "fa-brands fa-pinterest"
    },
    "reddit": {
        "value": "",
        "url": "https://www.reddit.com/user/##VALUE##",
        "title": "COM_KUNENA_MYPROFILE_REDDIT",
        "nourl": 0,
        "fa": "fa-brands fa-reddit"
    },
    "bluesky_app": {
        "value": "",
        "url": "https://bsky.app/profile/##VALUE##",
        "title": "COM_KUNENA_MYPROFILE_BLUESKY_APP",
        "nourl": 0,
        "fa": "fa-brands fa-bluesky"
    },
    "threads": {
        "value": "",
        "url": "https://www.threads.net/@##VALUE##",
        "title": "COM_KUNENA_MYPROFILE_THREADS",
        "nourl": 0,
        "fa": "fa-brands fa-threads"
    },
    "signal": {
        "value": "",
        "url": "##VALUE##",
        "title": "COM_KUNENA_MYPROFILE_SIGNAL",
        "nourl": 1,
        "fa": "fa-brands fa-signal-messenger"
    }
}
JSON;
    }

    /**
     * Email set for the configuration
     *
     * @return  string
     *
     * @throws  Exception
     * @since   Kunena 6.4
     */
    public function getEmail(): string
    {
        $email = $this->email ?? '';

        return !empty($email) ? $email : Factory::getApplication()->get('mailfrom', '');
    }

    /**
     * @param   mixed        $userid    The user.
     * @param   boolean      $useCache  Use the cache.
     * @param   string|null  $json      The socials of the user as the Kunena user already has them (loaded in its own
     *                                  query): no query is needed then. Null reads them from the database.
     *
     * @return  KunenaUserSocials|mixed
     *
     * @throws  Exception
     * @since   Kunena 6.4
     */
    public static function getInstance($userid = 0, $useCache = true, ?string $json = null): ?KunenaUserSocials
    {
        static $instances = [];

        $userid = (int) $userid;

        if ($useCache && isset($instances[$userid])) {
            return $instances[$userid];
        }

        $instance = null;

        if ($useCache) {
            // Cache per user: a single shared entry would hand one user's socials to another
            $options = ['defaultgroup' => 'com_kunena'];
            $cache   = Factory::getContainer()
                ->get(CacheControllerFactoryInterface::class)
                ->createCacheController('output', $options);
            $cacheId = 'usersocials_' . $userid;
            $cached  = $cache->get($cacheId, 'com_kunena');

            if ($cached instanceof KunenaUserSocials && $cached->userid === $userid) {
                $instance = $cached;
                $instance->normalize();
            }
        }

        if (!$instance) {
            $instance         = new KunenaUserSocials();
            $instance->userid = $userid;
            $instance->load($json);

            if ($useCache) {
                $cache->store($instance, $cacheId, 'com_kunena');
            }
        }

        if ($useCache) {
            $instances[$userid] = $instance;
        }

        return $instance;
    }

    /**
     * @param   string  $name  Name of the plugin
     *
     * @return  Registry
     *
     * @internal
     *
     * @since   Kunena 6.4
     */
    public function getPlugin(string $name): Registry
    {
        return isset($this->plugins[$name]) ? $this->plugins[$name] : new Registry();
    }

    /**
     * The address of the value of a user on a website: the value in the place of ##VALUE##. A value can be the address which the user
     * copied from the website: what follows the part of the address of the website before ##VALUE## is the value
     * (https://www.linkedin.com/in/joe is joe). Only the path of the address was taken, which doubled the part of the address in it
     * (https://www.linkedin.com/in/in/joe) or lost the name in the host (https://.blogspot.com/).
     *
     * @param   string  $template  The address of the website, with ##VALUE##.
     * @param   string  $value     The value of the user.
     *
     * @return  string
     *
     * @since   Kunena 8.0
     */
    public static function href(string $template, string $value): string
    {
        $value = trim($value);
        $at    = strpos($template, '##VALUE##');

        if ($value === '' || $at === false) {
            return $template;
        }

        $host   = static fn (string $address): string => (string) preg_replace('#^(?:https?:)?//(?:www\.)?#i', '', $address);
        $before = $host(substr($template, 0, $at));
        $after  = rtrim(substr($template, $at + 9), '/');

        // The website of the link, and what is before the value in its address: www.linkedin.com/in/ gives linkedin.com and in/.
        [$site, $path] = array_pad(explode('/', $before, 2), 2, '');

        // The address as the user copied or typed it, with or without https:// (x.com/joe was put behind the website as it is:
        // https://x.com/x.com/joe), also the one of a country or of the mobile website (nl.linkedin.com, m.facebook.com).
        $address = rtrim($host($value), '/');
        $address = (string) preg_replace('#^www\.#i', '', $address);

        // The other addresses of a website, with or without https:// (twitter.com/joe gave https://x.com/twitter.com/joe), and the short one of
        // a user of Reddit (reddit.com/u/joe).
        foreach (['twitter.com' => 'x.com', 'threads.com' => 'threads.net', 'telegram.me' => 't.me', 'fb.com' => 'facebook.com'] as $other => $name) {
            if ($site === $name) {
                $address = (string) preg_replace('#^(?:(?:m|mobile)\.)?' . preg_quote($other, '#') . '/#i', $name . '/', $address);
            }
        }

        if ($site === 'reddit.com' && $path === 'user/') {
            $address = (string) preg_replace('#^((?:[a-z0-9-]+\.)*reddit\.com)/u/#i', '$1/user/', $address);
        }

        if ($site !== '' && preg_match('#^(?:[a-z0-9-]+\.)*' . preg_quote($site, '#') . '/(.+)$#is', $address, $found)) {
            $value = $path !== '' && stripos($found[1], $path) === 0 ? substr($found[1], \strlen($path)) : $found[1];
        } elseif ($site === '' && $after !== '' && str_ends_with(strtolower($address), strtolower($after))) {
            // https://joe.blogspot.com/ for https://##VALUE##.blogspot.com/.
            $value = substr($address, 0, -\strlen($after));
        } elseif (preg_match('#^https?://#i', $value)) {
            // Another address of the website (x.com for twitter.com): its path.
            $value = (string) parse_url($value, PHP_URL_PATH);
        }

        $value = trim($value, '/');

        // An address with the @ before the value (Threads): the @ of the value is not doubled.
        if (str_ends_with(substr($template, 0, $at), '@')) {
            $value = ltrim($value, '@');
        }

        // A value in the host of the address (https://##VALUE##.blogspot.com/) is a name of the host only: letters, digits and -.
        // The profile chose the website of the link (evil.example/x?.blogspot.com is a link to evil.example).
        if (preg_match('#^(?:[a-z][a-z0-9+.-]*:)?//[^/?\#]*$#i', substr($template, 0, $at))) {
            $value = (string) preg_replace('/[^a-z0-9-]/i', '', $value);
        }

        return str_replace('##VALUE##', $value, $template);
    }

    /**
     * The providers (social websites): the ones of the admin when there are, else the default ones. Each provider has an empty
     * value, the address (##VALUE## is the value of the user), the title (a language key or a text), nourl, the icon and
     * enabled (0 when the admin switched the provider off: it is hidden, the values of the users are kept).
     *
     * @return  object  The providers by key.
     *
     * @since   Kunena 8.0
     */
    public static function getProviders(): object
    {
        if (self::$providers !== null) {
            return unserialize(serialize(self::$providers), ['allowed_classes' => [stdClass::class]]);
        }

        $rows = self::getCustomProviderRows();

        if (!$rows) {
            $providers = json_decode(self::getDefaultSocialsJson());

            foreach ($providers as $provider) {
                $provider->enabled = 1;
            }
        } else {
            $providers = new stdClass();

            foreach ($rows as $row) {
                $key = (string) ($row['key'] ?? '');

                if (!preg_match('/^[a-z0-9_]{1,30}$/', $key) || $key === 'userid') {
                    continue;
                }

                $providers->$key = (object) [
                    'value'   => '',
                    'url'     => (string) ($row['url'] ?? '##VALUE##'),
                    'title'   => (string) ($row['title'] ?? $key),
                    'nourl'   => (int) !empty($row['nourl']),
                    'fa'      => (string) ($row['fa'] ?? ''),
                    'enabled' => (int) (!\array_key_exists('enabled', $row) || !empty($row['enabled'])),
                ];
            }
        }

        self::$providers = $providers;

        // A copy: the callers put the value of the user in the objects.
        return unserialize(serialize($providers), ['allowed_classes' => [stdClass::class]]);
    }

    /**
     * Did the admin make the list of the providers.
     *
     * @return  bool
     *
     * @since   Kunena 8.0
     */
    public static function hasCustomProviders(): bool
    {
        return (bool) self::getCustomProviderRows();
    }

    /**
     * Is the provider of the entry enabled: an entry without the flag is.
     *
     * @param   string  $key  The key of the provider.
     *
     * @return  bool
     *
     * @since   Kunena 8.0
     */
    public function isEnabled(string $key): bool
    {
        $entry = $this->$key ?? null;

        return !\is_object($entry) || !isset($entry->enabled) || !empty($entry->enabled);
    }

    /**
     * Load the socials values from database table.
     *
     * @param   string|null  $json  The socials as JSON when they are known already, null to read them from the database.
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.4
     */
    public function load(?string $json = null): void
    {
        if ($json !== null) {
            // The Kunena user has the socials already.
            $socials = ['socials' => $json];
        } else {
            $db    = Factory::getContainer()->get('DatabaseDriver');
            $query = $db->createQuery();
            $query->select('socials')
                ->from($db->quoteName('#__kunena_users'))
                ->where($db->quoteName('userid') . '=' . $this->userid);
            $db->setQuery($query);

            $socials = null;

            try {
                $socials = $db->loadAssoc();
            } catch (ExecutionFailureException $e) {
                KunenaError::displayDatabaseError($e);
            }
        }

        if (!empty($socials['socials'])) {
            $userid = $this->userid;
            $params = json_decode($socials['socials']);
            $this->bind($params);

            // The stored JSON contains a userid too, never let it override the requested one
            $this->userid = $userid;
        }

        $this->normalize();

        // Perform custom validation of config data before we let anybody access it.
        $this->check();
    }

    /**
     * Make sure every social entry is an object, even if the stored JSON is empty, lacks newer
     * networks, holds legacy plain string values or contains leftover keys.
     *
     * @return  void
     *
     * @since   Kunena 7.1
     */
    protected function normalize(): void
    {
        $defaults = self::getProviders();

        // When the admin made the list of providers, only these providers are shown: the other values are left out. The
        // providers which are shut down (Skype, Yahoo Messenger, Google+) are never shown, also not with the values of the users.
        $custom = self::hasCustomProviders();

        // A website which is in the list again has the value of the user again.
        foreach ($this->unlisted as $key => $value) {
            if (isset($defaults->$key)) {
                $this->$key = $value;
                unset($this->unlisted[$key]);
            }
        }

        foreach (get_object_vars($this) as $key => $value) {
            if ($key === 'unlisted') {
                continue;
            }

            // Kept for the save: it wrote only what is shown, so the next save of the profile lost the values of a removed website, which
            // the page Socials says are kept.
            if ($custom && !isset($defaults->$key) && \is_object($value) && !\in_array($key, self::RETIRED, true)) {
                $this->unlisted[$key] = $value;
            }

            if ($key !== 'userid' && !isset($defaults->$key) && ($custom || !\is_object($value) || \in_array($key, self::RETIRED, true))) {
                unset($this->$key);
            }
        }

        foreach ($defaults as $key => $default) {
            if (!\is_object($this->$key ?? null)) {
                $default->value = \is_string($this->$key ?? null) ? $this->$key : '';
                $this->$key     = $default;
            } else {
                // The address, the title, the icon and enabled come from the list of the providers, the value is the one of the user.
                $this->$key->url     = $default->url;
                $this->$key->title   = $default->title;
                $this->$key->nourl   = $default->nourl;
                $this->$key->fa      = $default->fa;
                $this->$key->enabled = $default->enabled;
            }
        }
    }

    /**
     * @return  void
     *
     * @since   Kunena 6.4
     */
    public function reset(): void
    {
        $instance = new KunenaUserSocials();
        $this->bind(get_object_vars($instance));
    }

    /**
     * Empty the values of all the websites, also of those which are not in the list any more.
     *
     * @return  void
     *
     * @since   Kunena 8.0
     */
    public function clearValues(): void
    {
        $this->unlisted = [];

        foreach (get_object_vars($this) as $social) {
            if (isset($social->value)) {
                $social->value = '';
            }
        }
    }

    /**
     * @return  boolean  False when the database refused it (the error is shown).
     *
     * @throws  Exception
     * @since   Kunena 6.4
     */
    public function save(): bool
    {
        $db = Factory::getContainer()->get('DatabaseDriver');

        // Perform custom validation of config data before we write it.
        $this->check();

        // Get current configuration
        $params = get_object_vars($this);
        unset($params['id'], $params['unlisted']);
        $params += $this->unlisted;

        $fields = [
            $db->quoteName('socials') . ' = ' . $db->quote(json_encode($params)),
        ];

        $conditions = [
            $db->quoteName('userid') . ' = ' . $this->userid,
        ];

        $query = $db->createQuery()
            ->update($db->quoteName('#__kunena_users'))->set($fields)->where($conditions);

        $db->setQuery($query);
        $saved = true;

        try {
            $db->execute();
        } catch (ExecutionFailureException $e) {
            $saved = false;
            KunenaError::displayDatabaseError($e);
        }

        // Clear cache.
        KunenaCacheHelper::clear();

        return $saved;
    }

    /**
     * Modifies existing property of the class object
     *
     * @param   string  $property  The name of the property.
     * @param   mixed   $value     The value of the property to set.
     *
     * @return  bool  true on success
     *
     * @since   Kunena 6.4
     */
    public function set($property, $value): bool
    {
        $this->$property = $value;

        return true;
    }

    /**
     * Set the object properties based on a named array/hash.
     *
     * @param   mixed  $properties  Either an associative array or another object.
     *
     * @return  boolean
     *
     * @since   Kunena 6.4
     */
    public function setProperties($properties)
    {
        if (\is_array($properties) || \is_object($properties)) {
            foreach ((array) $properties as $k => $v) {
                // Use the set function which might be overridden.
                $this->set($k, $v);
            }

            return true;
        }

        return false;
    }
}
