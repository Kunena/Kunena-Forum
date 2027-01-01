<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Tests
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

declare(strict_types=1);

namespace Kunena\Tests\Integration\Component\Administrator\Install;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseInterface;
use Joomla\DI\Container;
use Kunena\Tests\Integration\DBTestInterface;
use Kunena\Tests\Integration\DBTestTrait;
use Kunena\Tests\Integration\IntegrationTestCase;
use Kunena\Tests\Unit\Support\Files;

/**
 * The upgrade from Kunena 5.2 gives every setting its new name and keeps its value. The names are replaced one after the other in
 * the text of the settings: post_dateformat also changed the start of post_dateformat_hover, which then kept a name that nothing
 * reads (postDateFormat_hover), so the forum lost its format.
 */
final class UpdateConfigurationOf52Test extends IntegrationTestCase implements DBTestInterface
{
    use DBTestTrait;

    /** The settings of Kunena 5.2.14, in the order of its KunenaConfig: the order in which they were stored. */
    private const string SETTINGS = '
        board_title email board_offline offline_message enablerss threads_per_page messages_per_page messages_per_page_search
        showhistory historylimit shownew disemoticons template showannouncement avataroncat catimagepath showchildcaticon
        rtewidth rteheight enableforumjump reportmsg username askemail showemail showuserstats showkarma useredit useredittime
        useredittimegrace editmarkup allowsubscriptions subscriptionschecked allowfavorites maxsubject maxsig regonly pubwrite
        floodprotection mailmod mailadmin captcha mailfull allowavatarupload allowavatargallery avatarquality avatarsize
        imageheight imagewidth imagesize filetypes filesize showranking rankimages userlist_rows userlist_online
        userlist_avatar userlist_posts userlist_karma userlist_email userlist_joindate userlist_lastvisitdate
        userlist_userhits latestcategory showstats showwhoisonline showgenstats showpopuserstats popusercount
        showpopsubjectstats popsubjectcount showspoilertag showvideotag showebaytag trimlongurls trimlongurlsfront
        trimlongurlsback autoembedyoutube autoembedebay ebaylanguagecode sessiontimeout highlightcode rss_type rss_timelimit
        rss_limit rss_included_categories rss_excluded_categories rss_specification rss_allow_html rss_author_format
        rss_author_in_title rss_word_count rss_old_titles rss_cache defaultpage default_sort sef showimgforguest
        showfileforguest pollnboptions pollallowvoteone pollenabled poppollscount showpoppollstats polltimebtvotes
        pollnbvotesbyuser pollresultsuserslist allow_user_edit_poll maxpersotext ordering_system post_dateformat
        post_dateformat_hover hide_ip imagetypes checkmimetypes imagemimetypes imagequality thumbheight thumbwidth
        hideuserprofileinfo boxghostmessage userdeletetmessage latestcategory_in topicicons debug catsautosubscribed
        showbannedreason showthankyou showpopthankyoustats popthankscount mod_see_deleted bbcode_img_secure
        listcat_show_moderators lightbox show_list_time show_session_type show_session_starttime userlist_allowed
        userlist_count_users enable_threaded_layouts category_subscriptions topic_subscriptions pubprofile thankyou_max
        email_recipient_count email_recipient_privacy email_visible_address captcha_post_limit image_upload file_upload
        topic_layout time_to_create_page show_imgfiles_manage_profile hold_newusers_posts hold_guest_posts attachment_limit
        pickup_category article_display send_emails fallback_english cache cache_time ebay_affiliate_id iptracking
        rss_feedburner_url autolink access_component statslink_allowed superadmin_userlist legacy_urls attachment_protection
        categoryicons avatarresizemethod avatarcrop user_report searchtime teaser ebay_language ebay_api_key ebay_cert_id
        twitter_consumer_key twitter_consumer_secret allow_change_subject max_links read_only ratingenabled url_subject_topic
        log_moderation attach_start attach_end google_map_api_key attachment_utf8 autoembedsoundcloud emailheader user_status
        signature personal social plain_email moderator_permdelete avatartypes smartlinking defaultavatar defaultavatarsmall
        stopforumspam_key quickreply avataredit activemenuitem mainmenu_id home_id index_id moderators_id topiclist_id misc_id
        profile_id search_id avatar_type sef_redirect allow_edit_poll use_system_emails autoembedinstagram disable_re
        email_sender_name display_filename_attachment new_users_prevent_post_url_images minimal_user_posts_add_url_image
    ';

    /** The settings whose new name is another word, not only another way to write the old one. */
    private const array RENAMED = [
        'disemoticons'            => 'disableEmoticons',
        'avataroncat'             => 'avatarOnCategory',
        'mailmod'                 => 'mailModerators',
        'mailadmin'               => 'mailAdministrators',
        'maxpersotext'            => 'maxPersonalText',
        'userdeletetmessage'      => 'userDeleteMessage',
        'twitter_consumer_key'    => 'XConsumerKey',
        'twitter_consumer_secret' => 'XConsumerSecret',
    ];

    /** Names with an underscore after this step: script.php (or a later step) converts them. */
    private const array LATER = [
        'legacy_urls', 'email_sender_name', 'display_filename_attachment', 'new_users_prevent_post_url_images', 'minimal_user_posts_add_url_image',
    ];

    private array $saved = [];

    protected function setUp(): void
    {
        parent::setUp();

        if (!\defined('JVERSION')) {
            $this->markTestSkipped('The framework of Joomla is not loaded: set KUNENA_TEST_JOOMLA to a Joomla installation.');
        }

        $driver    = $this->getDBDriver();
        $container = new Container();
        $container->share(DatabaseInterface::class, static fn (): DatabaseDriver => $driver);
        $container->share('DatabaseDriver', static fn (): DatabaseDriver => $driver);

        $language = $this->createStub(Language::class);
        $language->method('_')->willReturnArgument(0);

        $this->saved = ['container' => Factory::$container, 'language' => Factory::$language];

        Factory::$container = $container;
        Factory::$language  = $language;

        // The table of the settings of Kunena 5 is not in the schema of the tests: it is there for this test only.
        $driver->setQuery('CREATE TABLE IF NOT EXISTS #__kunena_configuration (id int NOT NULL PRIMARY KEY, params text)')->execute();

        require_once Files::path('src/admin/install/sql/updates/php/5.2.15-2021-07-24_update_configuration.php');
    }

    protected function tearDown(): void
    {
        if ($this->saved) {
            $this->getDBDriver()->setQuery('DROP TABLE IF EXISTS #__kunena_configuration')->execute();

            Factory::$container = $this->saved['container'];
            Factory::$language  = $this->saved['language'];
        }

        parent::tearDown();
    }

    public function testEverySettingGetsItsNewNameAndKeepsItsValue(): void
    {
        $names  = preg_split('/\s+/', trim(self::SETTINGS));
        $params = [];

        foreach ($names as $i => $name) {
            $params[$name] = (string) $i;
        }

        $db = $this->getDBDriver();
        $db->setQuery('INSERT INTO #__kunena_configuration (id, params) VALUES (1, ' . $db->quote(json_encode($params)) . ')')->execute();

        $result = kunena_5215_2021_07_24_update_configuration(null);
        $this->assertTrue($result['success']);

        $converted = json_decode($this->fetchAll('SELECT params FROM #__kunena_configuration WHERE id = 1')[0]['params'], true);
        $this->assertCount(225, $converted);

        foreach (array_keys($converted) as $i => $new) {
            $old = $names[$i];

            $this->assertSame((string) $i, $converted[$new], $old);
            $this->assertSame(strtolower(self::RENAMED[$old] ?? str_replace('_', '', $old)), strtolower(str_replace('_', '', $new)), $old);

            if (!\in_array($new, self::LATER, true)) {
                $this->assertStringNotContainsString('_', $new, $old);
            }
        }

        $this->assertSame($params['post_dateformat_hover'], $converted['postDateFormatHover']);
    }
}
