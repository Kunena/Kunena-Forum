<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Framework
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Libraries\Config;

\defined('_JEXEC') or die();

use BadMethodCallException;
use Exception;
use Joomla\CMS\Cache\CacheController;
use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Cache\Controller\CallbackController;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseInterface;
use Kunena\Forum\Libraries\Cache\KunenaLayoutCache;
use SimpleXMLElement;

/**
 * Kunena Config class
 *
 * Propertylist generated via KunenaConfig::getIdeProperties()
 *
 * @property string $XConsumerKey                 The X consumer key
 * @property string $XConsumerSecret              The X consumer secret
 * @property string $accessComponent              Direct Component Access
 * @property string $activeMenuItem               Active menu class name
 * @property string $allowAvatarGallery           Use Avatars Gallery
 * @property string $allowAvatarUpload            Allow Avatar Upload
 * @property string $allowChangeSubject           Let users edit the subject
 * @property string $allowFavorites               Allow Favorites
 * @property string $allowSubscriptions           Allow Subscriptions
 * @property string $allowUserEditPoll            Set if you want allow the user to edit the poll when someone has voted
 * @property string $articleDisplay               Choose how to display article by default
 * @property string $askEmail                     Require E-mail
 * @property string $attachEnd                    Number of characters from end for shorten filename
 * @property string $attachStart                  Number of characters from start for shorten filename
 * @property string $attachmentLimit              Limit Attachments
 * @property string $attachmentProtection         Protect Attachments
 * @property string $attachmentUtf8               Enable utf8 characters on attachments
 * @property string $autoEmbedEbay                Auto Embed eBay Items
 * @property string $autoEmbedInstagram           Auto Embed Instagram Items
 * @property string $autoEmbedSoundcloud          Auto Embed Soundcloud items
 * @property int    $autoEmbedSpotify             Auto Embed Spotify items
 * @property int    $autoEmbedDeezer              Auto Embed Deezer items
 * @property int    $autoEmbedBluesky             Auto Embed Bluesky posts
 * @property int    $displayNameField             Field with the nickname (the name which others see)
 * @property int    $linkPreview                  Show a card (title, description, picture) for the links in messages
 * @property int    $linkPreviewMax               Most cards in one message
 * @property string $linkPreviewBlock             Sites (domains) which get no card
 * @property string $ownDomains                   Own domains: their links in messages get no rel="nofollow ..."
 * @property string $autoEmbedYoutube             Auto Embed YouTube Videos
 * @property string $autoLink                     Auto-Link URLs
 * @property string $avatarCrop                   Avatar Cropping
 * @property string $avatarEdit                   Edit avatar by clicking on avatar
 * @property string $avatarOnCategory             Show Avatar on Category Index and Recent Topics
 * @property string $avatarQuality                Avatar Quality (%)
 * @property string $avatarSize                   Max. Avatar File Size (KB)
 * @property string $avatarType                   Default avatar type
 * @property string $avatarTypes                  Allowed avatar types
 * @property string $bbcodeImgSecure              Display Images With Non-standard File Extensions
 * @property string $blueskyappHandleOfApp        BlueSky App ID
 * @property string $blueskyappPasswordOfApp      The BlueSky consumer secret
 * @property string $boardOffline                 Forum Offline
 * @property string $boardTitle                   Forum Title
 * @property string $boxGhostMessage              Check Shadow Topic Box
 * @property string $cache                        Caching
 * @property string $cacheTime                    Cache Time
 * @property string $captcha                      Display Captcha for :
 * @property string $captchaPostLimit             CAPTCHA Challenge for Users
 * @property string $categorySubscriptions        Category Subscriptions
 * @property string $checkMimeTypes               Check MIME Types
 * @property string $datePickerFormat             Date format for datepicker
 * @property string $debug                        Enable Debug Mode
 * @property string $defaultAvatar                Default avatar
 * @property string $defaultAvatarSmall           Default small avatar
 * @property int    $defaultDisplayAgeBirthdate   Display Age Or Birthdate of new users: 0 age, 1 birthdate, 2 birthday, 3 hidden
 * @property string $defaultPage                  The Default Page
 * @property string $defaultSort                  Message Ordering
 * @property string $disableRe                    Disable Re: on subject
 * @property string $displayFilenameAttachment    Display attachment filename
 * @property string $ebayAffiliateId              eBay Affiliate ID
 * @property string $ebayApiKey                   eBay AppID key
 * @property string $ebayCertId                   eBay Cert ID (Client Secret)
 * @property string $ebayLanguage                 eBay Widget Language Code
 * @property string $editMarkup                   Show Edited Mark Up
 * @property string $email                        Forum E-mail Address
 * @property string $emailHeader                  Email Header Image
 * @property string $emailHeaderSizeX             Header Width
 * @property string $emailHeaderSizeY             Header Height
 * @property int    $emailBatchSize               Max mails sent per scheduled task run
 * @property string $emailSenderName              Sender name for mail
 * @property string $emailVisibleAddress          Visible E-mail Recipient
 * @property string $enableForumJump              Enable Category Jump
 * @property string $enableRss                    Enable RSS Feeds
 * @property string $fallbackEnglish              Use English On Missing Strings
 * @property string $fileSize                     Maximum File Size (KB)
 * @property string $fileTypes                    Allowed File Types
 * @property string $fileUpload                   Allow File Uploads
 * @property string $floodProtection              Flood Protection
 * @property string $googleMapApiKey              Google maps API key to get better stats usage of google API
 * @property string $mapProvider                  The maps of the [map] bbcode: auto, google or osm (OpenStreetMap)
 * @property string $geocoderUrl                  The address of the search service (Nominatim) which turns an address into coordinates
 * @property string $hideIp                       Hide IP Addresses From Moderators
 * @property string $highlightCode                Enable Code Highlighting
 * @property string $historyLimit                 History Limit
 * @property string $holdGuestPosts               Moderate Guests
 * @property string $holdNewUsersPosts            Moderate New Users
 * @property string $homeId                       Home ID
 * @property string $imageHeight                  Maximum Image Height (px)
 * @property string $imageMimeTypes               Legal MIME Types
 * @property string $imageQuality                 Image Quality for JPG Resizing (%)
 * @property string $imageSize                    Maximum Image File Size (KB)
 * @property string $imageTypes                   Allowed Image Types
 * @property string $imageUpload                  Allow Image Uploads
 * @property string $imageWidth                   Maximum Image Width (px)
 * @property string $indexId                      Index ID
 * @property string $ipTracking                   IP Address Tracking
 * @property array  $latestCategory               Category List in Recent Topics
 * @property string $latestCategoryIn             Category Filter in Recent Topics
 * @property string $lightbox                     Enable Lightbox for Images
 * @property string $listCatShowModerators        Show Moderators in Category Index
 * @property string $logModeration                Define if you want to log action or moderation
 * @property string $logModerationActionlog       Also write the moderation actions to the User Actions Log of Joomla
 * @property string $mailAdministrators           E-mail Administrators
 * @property string $mailBodyUserBanned           Set the body of the mail when the user is banned
 * @property string $mailBodyUserUnBanned         Set the body of the mail when the user is unbanned
 * @property string $mailFull                     Include Post Contents
 * @property string $mailModerators               E-mail Moderators
 * @property string $mainMenuId                   Mainmenu
 * @property string $maxLinks                     Max Links in message
 * @property string $maxSig                       Max. Signature Length
 * @property string $messagesPerPage              Messages Per Page
 * @property string $messagesPerPageSearch        Search Results
 * @property string $minimalUserPostsAddUrlImage  Set the number minimum of user posts to able to add url and image
 * @property string $miscId                       MISC ID
 * @property string $modSeeDeleted                Show Deleted Messages
 * @property string $moderatorPermDelete          Allow moderators to permdelete
 * @property string $moderatorsId                 Moderators ID
 * @property int    $nameUserChoice               Users choose the name which others see
 * @property string $newUsersPreventPostUrlImages Prevent that new users are able to add url and image in his messages or profile
 * @property string $offlineMessage               Forum Offline Message
 * @property string $orderingSystem               Reply Numbering Inside Topic
 * @property string $personal                     Personal
 * @property string $pickupCategory               Force users to pickup a category
 * @property string $plainEmail                   Plain Text Emails
 * @property string $pollAllowVoteOne             Single Vote Only
 * @property string $pollEnabled                  Enable Polls
 * @property string $pollNbOptions                Maximum Number Poll Options
 * @property string $pollNbVotesByUser            Maximum Number of Votes Per User
 * @property string $pollResultsUserslist         Show Voters
 * @property string $pollTimeBtVotes              Time Between Consecutive Votes
 * @property string $popPollsCount                Number of Popular Polls
 * @property string $popSubjectCount              Number of Popular Subjects
 * @property string $popThanksCount               Number of Popular Thank Yous
 * @property string $popUserCount                 Number of Popular Users
 * @property string $postDateFormat               Message Time Format
 * @property string $postDateFormatHover          Hover Message Time Format
 * @property string $privateMessage               Enable private message
 * @property string $profileId                    Profile ID
 * @property string $profiler                     Enable profiler
 * @property string $pubProfile                   Allow Guests to see User Profiles
 * @property string $pubWrite                     Allow Guests to Post/Write
 * @property string $quickReply                   Show Quick Reply
 * @property string $rankImages                   Show Rank
 * @property string $ratingEnabled                Allow rating
 * @property string $readOnly                     Read Only Mode
 * @property string $regOnly                      Registered Users Only
 * @property string $reportMsg                    Message Reporting
 * @property string $rssAllowHtml                 Render HTML &amp; BBCode in RSS feeds
 * @property string $rssAuthorFormat              Author Format
 * @property string $rssAuthorInTitle             Render Author in Title
 * @property string $rssCache                     Caching Interval
 * @property array  $rssExcludedCategories        Exclude Categories
 * @property string $rssFeedBurnerUrl             The URL of the basic RSS feed into FeedBurner.
 * @property array  $rssIncludedCategories        Include Categories
 * @property string $rssLimit                     RSS Limit
 * @property string $rssSpecification             RSS Specification
 * @property string $rssTimeLimit                 RSS History (timelimit)
 * @property string $rssType                      RSS Feed type
 * @property string $rssWordCount                 Limit Number of Characters Per Item
 * @property string $rules                        Permissions
 * @property string $searchId                     Search ID
 * @property string $searchTime                   Search Time
 * @property string $sef                          Search Engine Friendly URLs
 * @property string $sefRedirect                  SEF Redirect
 * @property int    $categoryAliasId              Start the automatic alias of a category with its id (id-name)
 * @property int    $uniqueTopicSubject           Refuse a new topic whose subject is that of an existing topic
 * @property string $sendEmails                   Send E-mails to Users
 * @property string $sendMailUserBanned           Send a mail to the user when he is banned and unbanned
 * @property string $sessionTimeOut               Session Lifetime
 * @property string $showAnnouncement             Show Announcement
 * @property int    $bannerAnnouncement           Id of the announcement in the banner (0 is the newest), chosen in the list of the announcements
 * @property string $showBannedReason             Show Banned Reason
 * @property string $showChildCatIcon             Show Sub-Category Image
 * @property string $showEmail                    Show E-mail
 * @property string $showFileForGuest             Show Attachments for Guests
 * @property string $showGenStats                 Show General Statistics
 * @property string $showHistory                  Show History
 * @property string $showImgFilesManageProfile    Display profile tab to manage attachments
 * @property string $showImgForGuest              Show Images for Guests
 * @property string $showKarma                    Show Karma Indicator
 * @property string $showListTime                 Recent Topics Time Period
 * @property string $showNew                      Show New posts
 * @property string $showPopPollStats             Show Popular Poll Statistics
 * @property string $showPopSubjectStats          Show Popular Subject Statistics
 * @property string $showPopThankYouStats         Show Popular Thank You Statistics
 * @property string $showPopUserStats             Show Popular User Statistics
 * @property string $showRanking                  Ranking
 * @property string $showSessionStartTime         Online Users Time Limit
 * @property string $showSessionType              Online Users Contains
 * @property string $showStats                    Show Statistics
 * @property string $showThankYou                 Enable Thank You Feature
 * @property string $showUserStats                Show User Statistics
 * @property string $showWhoIsOnline              Show Who is Online
 * @property string $signature                    Signatures
 * @property string $smartLinking                 Smart Auto Linking
 * @property string $statsLinkAllowed             Allow Guests to see Stats link
 * @property string $stopForumSpamKey             API key
 * @property string $stopForumSpamNewUserCheck    Check New User
 * @property string $subscriptionsChecked         Check Subscription Box
 * @property string $superAdminUserlist           Hide Super Users in user list
 * @property string $teaser                       Hide Replies For Guests
 * @property string $template                     Template
 * @property string $thankYouMax                  Visible Thank You Limit
 * @property string $threadsPerPage               Topics Per Page
 * @property string $thumbHeight                  Thumbnail Height (px)
 * @property string $thumbWidth                   Thumbnail Width (px)
 * @property string $timeToCreatePage             Display Page Creation Time
 * @property string $topicIcons                   Selectable Topic Icons
 * @property string $topicLayout                  Default topic layout
 * @property string $topicListId                  Topiclist ID
 * @property string $topicShowModerators          Show Moderators in Topic View
 * @property string $topicSubscriptions           Topic Subscriptions
 * @property string $enableMarkdown               Enable Markdown in messages
 * @property string $enableDrafts                 Enable saving messages as draft
 * @property string $enableIgnore                 Enable the ignore list of users
 * @property string $enableFollow                 Enable following users
 * @property int    $quickBan                     Ban button on the messages for moderators (a box with the reason)
 * @property int    $quickBanLevel                Default ban level of the quick ban: 0 forum, 1 site
 * @property int    $quickBanDays                 Default duration of the quick ban in days (0 permanent)
 * @property int    $quickBanDeletePosts          Delete the posts of the user by default with the quick ban
 * @property int    $reportMail                   Send an e-mail to the moderators when a user reports a post
 * @property int    $popupNotifications           Show a popup when the user is mentioned, or gets a reply or a new topic he follows
 * @property int    $popupNotificationsInterval   Seconds between two questions of the browser for new popups
 * @property int    $useMailTemplates             Make the e-mails of the forum from the mail templates of Joomla (Users, Mail Templates)
 * @property int    $mentionEmail                 Send an e-mail to the users who are mentioned in a post
 * @property int    $emailForumHeaders            Add the headers X-Forum-* and the threading headers to the e-mails
 * @property int    $enableTags                   Tag topics with the tags of the Joomla component Tags
 * @property int    $redirectDeletedTopics        Make a redirect with the status 410 Gone for a deleted topic
 * @property int    $structuredData               Give the search engines the structured data of the topics and of the profiles (JSON-LD)
 * @property int    $socialMetaTags               Give the Open Graph and X card tags of the pages for the shares on the social sites
 * @property int    $inactiveLockDays             Days without a new message after which a topic gets closed for replies (0 is never)
 * @property int    $lockReasonsEnabled           A topic is locked with a reason of the list
 * @property string $lockReasons                  The reasons of a locked topic, one per line (plain text or a language key)
 * @property int    $lockByAuthor                 The author of a topic may lock it with a reason
 * @property int    $acceptedAnswers              The author of a topic and the moderators may accept a reply as its answer
 * @property string $reactions                    The reactions on the messages, separated by spaces (empty is no reactions)
 * @property int    $editHistory                  The edit history of the messages: 0 off, 1 for the moderators, 2 for everybody who reads
 * @property int    $digestEmails                 The users may get a daily or weekly digest instead of an e-mail for each new post
 * @property int    $bookmarks                    The users may bookmark messages (My bookmarks)
 * @property int    $warnings                     The moderators may give warnings with points to the users
 * @property int    $warningExpireDays            The days after which the points of a warning do not count any more (0: never)
 * @property int    $warningBanPoints             The active points which ban the user automatically (0: no automatic ban)
 * @property int    $warningBanDays               The days of the automatic ban (0: permanent)
 * @property string $enableHtml                   Enable safe HTML in messages
 * @property string $trimLongUrls                 Trim Long URLs
 * @property string $trimLongUrlsBack             Back Portion of Trimmed URLs
 * @property string $trimLongUrlsFront            Front Portion of Trimmed URLs
 * @property string $urlSubjectTopic              Prevent posting topic or reply with URL in title
 * @property string $useSystemEmails              Treat as System Email
 * @property string $userDeleteMessage            User Can Delete Own Post
 * @property string $userEdit                     User Edits
 * @property string $userEditTime                 User Edit Time
 * @property string $userEditTimeGrace            User Edit Grace Time
 * @property string $userListUserType             Show User Types
 * @property string $userReport                   User can report himself
 * @property string $userStatus                   Show User Status
 * @property string $userlistAllowed              Allow Guests to see Userlist
 * @property string $userlistAvatar               Display Avatar
 * @property string $userlistCountUsers           User Count Contains
 * @property string $userlistEmail                Show E-mail
 * @property string $userlistJoinDate             Show Join Date
 * @property string $userlistKarma                Show Karma
 * @property string $userlistLastVisitDate        Show Last Visit Date
 * @property string $userlistOnline               Online Status
 * @property string $userlistPosts                Show Number of Posts
 * @property string $userlistRows                 Users Per Page
 * @property int    $userlistSearchFromStart      The search of the user list finds the names which start with the text
 * @property string $userlistUserHits             Show Profile Hits
 * @property string $username                     Display User Name
 * @property string $utmSource                    UTM Source
 *
 * @since 7.0.0
 */
class KunenaConfig
{
    /**
     * @var string
     */
    private const string COMPONENT = 'com_kunena';

    /**
     * The options which are turned off when they are left empty: their empty value is kept instead of their default.
     *
     * @var string[]
     */
    private const array EMPTY_IS_OFF = ['reactions', 'emailHeader', 'imageUpload', 'fileUpload', 'rssLimit'];

    /**
     * @var KunenaConfig|null
     */
    private static ?KunenaConfig $instance = \null;

    /**
     * @var array
     */
    private array $config = [];

    /**
     * Private constructor to prevent direct instantiation of this utility class.
     * This class is intended to be used statically.
     *
     * @since  7.0.0
     */
    private function __construct()
    {
        // Prevent direct instantiation
    }

    /**
     * Public clone method to prevent cloning of this utility class.
     * Throw an exception to make it explicit that cloning is not allowed.
     *
     * @return  void
     *
     * @since  7.0.0
     */
    public function __clone()
    {
        throw new BadMethodCallException('Cloning of ' . __CLASS__ . ' is not allowed.');
    }

    /**
     * Magic method to get protected properties by key.
     * This is called when reading data from inaccessible properties.
     *
     * @param   string $key The key requested (e.g., 'name' for $class->name)
     * @return  mixed|null The value from the $param array or null if the key doesn't exist
     * @since   7.0.0
     */
    public function __get(string $key): mixed
    {
        // Check if the key exists in the protected array
        if (\array_key_exists($key, $this->config)) {
            // Ensure array when nothing using default value
            if (\in_array($key, ['latestCategory', 'rssExcludedCategories', 'rssIncludedCategories'])) {
                if (!\is_array($this->config[$key])) {
                    $this->config[$key] = [$this->config[$key]];
                }
            }

            // Ensure minimum value
            if (\in_array($key, ['messagesPerPage', 'messagesPerPageSearch', 'threadsPerPage'])) {
                $this->config[$key] = max($this->config[$key], 1);
            }

            if ($key === 'email') {
                return !empty($this->config[$key]) ? $this->config[$key] : Factory::getApplication()->get('mailfrom', '');
            }

            // Return the value
            return $this->config[$key];
        }

        throw new Exception('Trying to get non-existing property: ' . $key, 500);
    }

    /**
     * Magic method to check if the key exists in the protected array.
     * This allows empty() and isset() to work correctly.
     *
     * @param   string $key The key requested (e.g., 'name' for $class->name)
     * @return  bool true if the key exists
     * @since   7.0.2
     */
    public function __isset(string $key): bool
    {
        return isset($this->config[$key]);
    }

    /**
     * Magic method to set inaccessible properties.
     * This is called when writing data to inaccessible properties.
     * It allows setting a configuration value only if the key already exists
     * in the loaded configuration array.
     *
     * @param   string $key The key requested (e.g., 'name' for $class->name)
     * @param   mixed $value The value to set
     * @return  void
     * @since   7.0.0
     */
    public function __set(string $key, mixed $value): void
    {
        // Only set the value if the key is already present in the config array
        if (\array_key_exists($key, $this->config)) {
            $this->config[$key] = $value;

            return;
        }

        throw new Exception('Trying to set non-existing property: ' . $key, 500);
    }

    /**
     * All the options with their values, as they are stored (the export of the configuration).
     *
     * @return  array
     *
     * @since   Kunena 8.0
     */
    public function toArray(): array
    {
        return $this->config;
    }

    /**
     * Public wakeup method to prevent unserialization of this utility class.
     * Throw an exception to make it explicit that unserialization is not allowed.
     *
     * __unserialize() replaces __wakeup(), which is soft-deprecated since PHP 8.5.
     *
     * @param   array  $data  The serialized data
     *
     * @return  void
     *
     * @since  7.0.0
     */
    public function __unserialize(array $data): void
    {
        throw new BadMethodCallException('Unserialization of ' . __CLASS__ . ' is not allowed.');
    }

    /**
     * Function to build the configuration values with default values from config.xml
     *
     * @param   string  $path  Path to config.xml
     *
     * @return  array
     * @since   7.0.0
     */
    private static function buildConfig(string $path = JPATH_ADMINISTRATOR . '/components/' . self::COMPONENT . '/config.xml'): array
    {
        $config   = [];
        $params   = ComponentHelper::getParams(self::COMPONENT);
        $stored   = $params->toArray();
        $defaults = self::getXmlDefaults($path);

        foreach ($defaults as $name => $default) {
            // Registry::get() gives the default for an empty string: an option which is off when empty keeps its empty value.
            $config[$name] = \in_array($name, self::EMPTY_IS_OFF, true) && ($stored[$name] ?? \null) === ''
                ? ''
                : $params->get($name, $default);
        }

        return $config;
    }

    /**
     * Function to get the cached (or create when not existing) configuration settings
     *
     * @param   string                $path   Path to config.xml
     * @param   CacheController|null  $cache  The cache controller (default: the configuration cache controller)
     *
     * @return  array
     * @since   7.0.0
     */
    private static function getCachedConfig(
        string $path = JPATH_ADMINISTRATOR . '/components/' . self::COMPONENT . '/config.xml',
        ?CacheController $cache = \null
    ): array {
        // The id carries the mark of config.xml, so a list built from another config.xml is never read. It is taken before the build.
        $id = self::configCacheId($path);

        // Never cache the list of a config.xml which cannot be read.
        if ($id === \null) {
            return self::buildConfig($path);
        }

        /** @var CallbackController $cache */
        $cache ??= self::getConfigCacheController();
        $config  = $cache->get(
            fn () => self::buildConfig($path),
            [],
            $id
        );

        return $config;
    }

    /**
     * The cache id of the configuration: a mark of config.xml from its modification time and size
     *
     * @param   string  $path  Path to config.xml
     *
     * @return  string|null  Null when the file is missing or cannot be stat'ed
     * @since   8.0.0
     */
    private static function configCacheId(string $path): ?string
    {
        if (!is_file($path)) {
            return \null;
        }

        $time = filemtime($path);
        $size = filesize($path);

        if ($time === \false || $size === \false) {
            return \null;
        }

        return 'config-' . $time . '-' . $size;
    }

    /**
     * Function to get the Configuration cache Controller
     *
     * @return  CacheController
     * @since   7.0.0
     */
    private static function getConfigCacheController(): CacheController
    {
        $options = [
            'defaultgroup' => self::COMPONENT . '_configuration',
            'caching'      => \true,                                // Force caching
            'lifetime'     => 5259600,                               // Config cache never expires
        ];

        /** @var CallbackController $cache */
        $cache = Factory::getContainer()->get(CacheControllerFactoryInterface::class)->createCacheController('callback', $options);

        return $cache;
    }

    /**
     * Function to build the configuration values with default values from config.xml and fill it with values
     *
     * @return  array
     * @since   7.0.2
     */
    public function getConfigReport(): array
    {
        return $this->buildConfig();
    }

    /**
     * Print all properties on screen to create a docblock property list we can use in this class
     *
     * @return  never
     * @since   7.0.0
     */
    public static function getIdeProperties(): never
    {
        $xml = self::getXml(JPATH_ADMINISTRATOR . '/components/' . self::COMPONENT . '/config.xml');

        if (!$xml) {
            die('- nothing to list -');
        }

        $properties = [];
        $params     = ComponentHelper::getParams(self::COMPONENT);

        // Assuming typical Joomla form XML structure: <config><fields name="params"><fieldset><field ...>
        // Adjust XPath if your config.xml structure is different.
        foreach ($xml->xpath('//field') as $field) {
            $attributes = $field->attributes();
            $name       = (string) ($attributes['name'] ?? '');
            $type       = (string) ($attributes['type'] ?? '');
            $config     = (string) ($attributes['config'] ?? '');

            if (
                !empty($name)
                && !str_starts_with($name, '@')
                && $type !== 'spacer'
                && $config !== 'false'
            ) {
                $type              = \is_array($params->get($name, '')) ? 'array ' : 'string';
                $label             = Text::_((string) ($attributes['label'] ?? ''));
                $properties[$name] = ['label' => $label, 'type' => $type];
            }
        }

        $maxLength = 0;
        foreach ($properties as $property => $value) {
            $length = \strlen($property . $value['type']);
            if ($length > $maxLength) {
                $maxLength = $length;
            }
        }

        // Ensure the array is sorted by key
        ksort($properties);

        // Step 2: Iterate and pad the property key to align the label
        foreach ($properties as $property => $value) {
            // Pad the property key with spaces on the right side
            $paddedProperty = str_pad($property, $maxLength);
            $label          = $value['label'];
            $type           = $value['type'];
            // Output the string, aligning the label
            echo " * @property $type \$$paddedProperty    $label\r\n";
        }

        die;
    }

    /**
     * Get an instance of KunenaConfig
     *
     * @return  ?KunenaConfig
     * @since   7.0.0
     */
    public static function getInstance(): ?KunenaConfig
    {
        if (\null === self::$instance) {
            $instance         = new KunenaConfig();
            $instance->config = self::getCachedConfig();
            self::$instance   = $instance;
        }

        return self::$instance;
    }

    /**
     * get the XML file
     *
     * @param   string  $path  Path to the XML file
     *
     * @return  SimpleXMLElement|false
     * @since   7.0.0
     */
    private static function getXml(string $path): SimpleXMLElement|false
    {
        if (!is_file($path)) {
            return \false;
        }

        $xml = new SimpleXMLElement(file_get_contents($path));

        return $xml;
    }

    /**
     * Extract default values from config.xml using Joomla Form API
     *
     * @param   string  $path  Path to the XML file
     *
     * @return  array<string, mixed>
     * @since   7.0.0
     */
    private static function getXmlDefaults(string $path): array
    {
        $xml = self::getXml($path);

        if (!$xml) {
            return [];
        }

        $defaults = [];

        // Assuming typical Joomla form XML structure: <config><fields name="params"><fieldset><field ...>
        // Adjust XPath if your config.xml structure is different.
        foreach ($xml->xpath('//field') as $field) {
            $attributes = $field->attributes();
            $name       = (string) ($attributes['name'] ?? '');
            $type       = (string) ($attributes['type'] ?? '');
            $config     = (string) ($attributes['config'] ?? '');

            if (
                !empty($name)
                && !str_starts_with($name, '@')
                && $type !== 'spacer'
                && $config !== 'false'
            ) {
                $defaults[$name] = (string) ($attributes['default'] ?? '');
            }
        }

        return $defaults;
    }

    /**
     * Function to clear the local cached $config variable
     *
     * @return  void
     * @since   7.0.0
     */
    public function reset(): void
    {
        $cache = self::getConfigCacheController();

        // Clean the Kunena configuration cache and the _system cache as that is where Joomla itself caches the component cache
        $cache->clean(self::COMPONENT . '_configuration');
        $cache->clean('_system');

        self::$instance = \null;
    }

    /**
     * Function to save a key value in the component configuration
     *
     * @return  boolean
     * @since   7.0.0
     */
    public function save(): bool
    {
        $params  = ComponentHelper::getParams(self::COMPONENT);

        foreach ($params as $key => $value) {
            // The params of the component also keep what is not an option of the forum (the badges, the socials, the groups of ranks).
            if (!\array_key_exists($key, $this->config) || $this->config[$key] === $value) {
                continue;
            }

            $params->set($key, $this->config[$key]);
        }

        // An option which was never saved yet (a new one) is not in the stored params.
        foreach ($this->config as $key => $value) {
            if (!$params->exists($key)) {
                $params->set($key, $value);
            }
        }

        /** @var DatabaseDriver $db */
        $db = Factory::getContainer()->get(DatabaseInterface::class);

        $query = $db->createQuery()
            ->update($db->quoteName('#__extensions'))
            ->set($db->quoteName('params') . ' = ' . $db->quote(json_encode($params)))
            ->where($db->quoteName('name') . ' = ' . $db->quote(self::COMPONENT));

        $db->setQuery($query);

        $result = $db->execute();

        // Clean out the Cache and start with new value(s)
        $this->reset();

        // The parts of the pages in the cache were made with the settings before (KunenaLayoutCache).
        KunenaLayoutCache::clear(true);

        return $result;
    }
}
