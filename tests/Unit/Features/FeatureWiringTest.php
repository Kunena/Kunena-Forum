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

namespace Kunena\Tests\Unit\Features;

use Kunena\Forum\Libraries\Notification\KunenaPopupNotification;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use ReflectionClassConstant;

/**
 * Guards for the features of 7.2: the parts of a feature (the layout, the script, the task of the controller, the setting) are
 * connected. A feature which loses one of its parts fails here, before a visitor finds it.
 */
final class FeatureWiringTest extends UnitTestCase
{
    private const string AURELIA = 'src/site/template/aurelia';

    private function assertFileHas(string $file, string ...$needles): void
    {
        $content = Files::read($file);

        foreach ($needles as $needle) {
            $this->assertStringContainsString($needle, $content, "$file does not contain $needle.");
        }
    }

    public function testTheBanButtonOfAMessage(): void
    {
        $this->assertFileHas(self::AURELIA . '/layouts/message/item/ban/default.php', 'name="ban_days"', 'name="quick"', 'name="return"', 'name="reason_public"');
        $this->assertFileHas(self::AURELIA . '/layouts/message/item/actions/default.php', 'Message/Item/Ban', "get('ban_dropdown')");
        $this->assertFileHas('src/site/src/Controller/Message/Item/Actions/MessageItemActionsDisplay.php', "'ban' => false, 'ban_dropdown' => true", 'quickBan');
        // Only the administrators block a user from the whole site, and the way back is an address of the site.
        $this->assertFileHas('src/site/src/Controllers/UserController.php', "getInt('ban_days'", 'KunenaRoute::isInternal($return)', '!$this->me->isAdmin()');
    }

    public function testTheDefaultAnnouncement(): void
    {
        $this->assertFileHas('src/site/src/Controllers/AnnouncementController.php', 'public function banner()', 'isAdmin()', 'KunenaAnnouncementHelper::isVisible');
        $this->assertFileHas('src/libraries/kunena/src/Forum/Announcement/KunenaAnnouncementHelper.php', 'public static function getBanner()', 'public static function isVisible(');
        $this->assertFileHas('src/site/src/Controller/Widget/Announcement/WidgetAnnouncementDisplay.php', 'KunenaAnnouncementHelper::getBanner()');
        $this->assertFileHas('src/site/src/View/Common/HtmlView.php', 'KunenaAnnouncementHelper::getBanner()');
        $this->assertFileHas(self::AURELIA . '/layouts/announcement/listing/row/default.php', 'data-kunena-item-task="banner"', 'KunenaIcons::star()');
        $this->assertFileHas('src/site/src/Layout/Announcement/AnnouncementListing.php', "'banner'");
    }

    public function testTheHeaderOfACategoryHasAnIdAndALinkGoesToIt(): void
    {
        $layout = self::AURELIA . '/layouts/category/index/default.php';

        $this->assertFileHas($layout, 'id="category-header', 'assets/js/categoryanchor.js');
        $this->assertFileHas(self::AURELIA . '/assets/js/categoryanchor.js', '(category|section)?(\d+)', "'category-header'", "'shown.bs.collapse'");
        $this->assertFileExists(Files::path(self::AURELIA . '/assets/js/categoryanchor.js'));
    }

    public function testTheCardOfALink(): void
    {
        $this->assertFileHas(self::AURELIA . '/layouts/bbcode/linkcard/default.php', 'kbbcode-linkcard', 'referrerpolicy="no-referrer"', 'loading="lazy"', 'rel="nofollow noopener noreferrer"');
        $this->assertFileHas('src/site/src/Layout/Bbcode/BbcodeLinkcard.php', 'public mixed $url = null;', 'public mixed $title = null;', 'public mixed $description = null;', 'public mixed $image = null;', 'public mixed $site = null;');

        $parser = Files::read('src/libraries/kunena/src/BBCode/KunenaBBCode.php');

        $this->assertStringContainsString("KunenaLayout::factory('BBCode/LinkCard')", $parser);
        // Only a pasted link (parseUrl) gets a card: the url tag (DoURL) stays a normal link.
        $this->assertSame(1, substr_count($parser, "KunenaLayout::factory('BBCode/LinkCard')"));
        // The other use of the cache of the cards is the title of a link (get_title(), for the smart linking): no card.
        $this->assertSame(2, substr_count($parser, 'KunenaLinkPreview::get('));
        $this->assertStringContainsString('linkCards', $parser);
        $this->assertStringContainsString('KunenaMediaEmbed::spotify(', $parser);
        $this->assertStringContainsString('KunenaMediaEmbed::deezer(', $parser);
    }

    public function testThePopupsOfMentionsAndReplies(): void
    {
        $this->assertFileHas(self::AURELIA . '/template.php', 'assets/js/notifications.js', "'com_kunena.notifications'", 'KunenaPopupNotification::isEnabledFor');
        $this->assertFileHas('src/site/src/Controllers/UserController.php', 'public function notifications()', 'KunenaPopupNotification::get(');
        $this->assertFileHas('src/site/src/Controller/User/Edit/Settings/UserEditSettingsDisplay.php', "'popupnotifications'", 'kunena_popup_notifications');
        $this->assertFileHas('src/site/src/Controllers/UserController.php', 'kunena_popup_notifications');
    }

    public function testThePopupScriptPutsNoMarkupOfAPostInThePage(): void
    {
        $script = Files::read(self::AURELIA . '/assets/js/notifications.js');

        // The texts come from the posts of other users: they go in the page as text, never as html.
        $this->assertStringContainsString('.textContent =', $script);

        foreach (['innerHTML', 'outerHTML', 'insertAdjacentHTML', 'document.write', 'eval('] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $script, "notifications.js uses $forbidden.");
        }
    }

    public function testThePopupsShowAtMostThreeAtATime(): void
    {
        $this->assertSame(3, (new ReflectionClassConstant(KunenaPopupNotification::class, 'MAX_ITEMS'))->getValue());
    }

    public function testTheCategoriesOfTheFrontend(): void
    {
        $this->assertFileHas('src/site/src/Controllers/CategoryController.php', 'public function save(', 'public function delete(');
        $this->assertFileExists(Files::path(self::AURELIA . '/pages/category/create/default.php'));
        $this->assertFileHas(self::AURELIA . '/layouts/category/manage/default.php', 'name="alias"', 'inactiveLockDays', 'ownTopicsOnly');
    }

    public function testTheMapsOfOpenStreetMap(): void
    {
        $this->assertFileHas(self::AURELIA . '/layouts/bbcode/map/default.php', "KunenaMap::provider() === 'osm'", 'KunenaMap::osmEmbedUrl(', 'KunenaMap::geocode(');
        $this->assertFileHas('src/site/template/aurelia/layouts/user/item/summary/default.php', 'KunenaMap::');
    }

    public function testTheButtonMarkAsSolved(): void
    {
        $this->assertFileHas('src/site/src/Controllers/TopicController.php', 'public function solved()');
        $this->assertFileHas('src/site/src/Controllers/TopicsController.php', 'public function status()');
        $this->assertFileHas('src/site/src/Controller/Topic/Item/Actions/TopicItemActionsDisplay.php', 'KunenaTopic::ICON_SOLVED', "'solved_dropdown'");
        $this->assertFileHas(self::AURELIA . '/layouts/topic/item/actions/default.php', 'solved');
    }

    public function testTheGuestsDoNotSeeTheIpAddressAndTheLocationHasAPlugin(): void
    {
        $this->assertFileHas('src/site/src/Controller/Message/Item/Actions/MessageItemActionsDisplay.php', 'KunenaIpLocation::html(');
        $this->assertFileHas('src/site/src/Controller/Topic/Item/Message/TopicItemMessageDisplay.php', 'KunenaIpLocation::html(');
    }

    public function testTheMailsCanComeFromTheMailTemplatesOfJoomla(): void
    {
        $message = Files::read('src/libraries/kunena/src/Forum/Message/KunenaMessage.php');

        $this->assertStringContainsString("'com_kunena.subscription'", $message);
        $this->assertStringContainsString("'com_kunena.moderator'", $message);
        $this->assertStringContainsString("'com_kunena.mention'", $message);
        $this->assertFileHas('src/site/src/Controllers/TopicController.php', "'com_kunena.reportmessage'", 'KunenaMailTemplate::isUsed(');
        // The layouts stay as the way when the option is off.
        $this->assertStringContainsString("KunenaLayout::factory('Email/Subscription')", $message);
    }

    public function testTheAliasOfACategoryCanStartWithItsId(): void
    {
        $this->assertFileHas('src/libraries/kunena/src/Forum/Category/KunenaCategory.php', 'categoryAliasId', 'protected function withId(', 'autoAlias');
    }

    public function testThePostingFormsAreSentOnlyOnce(): void
    {
        $this->assertFileExists(Files::path(self::AURELIA . '/assets/js/submitonce.js'));
        $this->assertFileHas(self::AURELIA . '/assets/js/submitonce.js', 'data-kunena-submit-once', 'pageshow');

        $posting = ['topic/edit', 'message/edit/quickreply', 'message/edit/full', 'topic/report', 'announcement/edit', 'category/manage'];

        foreach ($posting as $layout) {
            $this->assertFileHas(self::AURELIA . '/layouts/' . $layout . (substr_count($layout, '/') > 1 ? '.php' : '/default.php'), 'data-kunena-submit-once', 'submitonce.js');
        }

        // The layouts of Agora, and the forms of the backend which make something new.
        foreach (['src/site/template/agora/layouts/announcement/edit/default.php', 'src/admin/tmpl/category/edit.php', 'src/admin/tmpl/rank/edit.php', 'src/admin/tmpl/smiley/edit.php'] as $layout) {
            $this->assertFileHas($layout, 'data-kunena-submit-once', 'submitonce.js');
        }
    }

    public function testThePostingFormWarnsBeforeLeaving(): void
    {
        $script = self::AURELIA . '/assets/js/leavewarning.js';
        $layout = self::AURELIA . '/layouts/topic/edit/default.php';

        $this->assertFileExists(Files::path($script));
        $this->assertFileHas($script, 'beforeunload', 'data-kunena-leave-warning', 'data-kunena-unsent', 'pageshow', 'defaultPrevented', 'COM_KUNENA_POST_CANCEL_CONFIRM');
        $this->assertFileHas($layout, 'data-kunena-leave-warning', 'leavewarning.js', 'id="form_cancel_button"', "Text::script('COM_KUNENA_POST_CANCEL_CONFIRM')");

        // Cancel also removes the files uploaded in the form which were not posted.
        $this->assertFileHas($script, 'kunena_upload_files_cancel');
        $this->assertFileHas($layout, 'task=removependingattachments');

        // Cancel is no reset button which leaves by itself: the script asks first.
        $content = Files::read($layout);
        $this->assertStringNotContainsString('type="reset"', $content);
        $this->assertStringNotContainsString('window.history.back()', $content);

        foreach (['Create/TopicFormCreateDisplay.php', 'Reply/TopicFormReplyDisplay.php', 'Edit/TopicFormEditDisplay.php'] as $controller) {
            $this->assertFileHas('src/site/src/Controller/Topic/Form/' . $controller, 'unsentFields');
        }

        $this->assertFileHas('src/site/language/en-GB/com_kunena.ini', 'COM_KUNENA_POST_CANCEL_CONFIRM = ');
    }

    public function testAReplyCanBeScheduled(): void
    {
        $this->assertFileHas(self::AURELIA . '/layouts/topic/edit/default.php', 'type="datetime-local"', 'name="scheduled_time"', '$this->scheduleField');
        $this->assertFileHas('src/site/src/Controller/Topic/Form/Reply/TopicFormReplyDisplay.php', '$this->scheduleField = $this->me->exists();');

        // Only the reply form has the field: a new topic and an edit cannot be scheduled.
        foreach (['Create/TopicFormCreateDisplay.php', 'Edit/TopicFormEditDisplay.php'] as $controller) {
            $this->assertStringNotContainsString('scheduleField', Files::read('src/site/src/Controller/Topic/Form/' . $controller));
        }

        foreach (['default.php', 'top/default.php', 'bottom/default.php'] as $layout) {
            $this->assertFileHas(self::AURELIA . '/layouts/message/item/' . $layout, 'COM_KUNENA_MESSAGE_SCHEDULED_FOR', '$message->scheduled_time > 0', "<div class=\"clearfix\"></div>
    <div class=\"alert alert-warning kmsg-scheduled\"");
        }

        $this->assertFileHas('src/site/src/Controllers/TopicController.php', 'KunenaMessageSchedule::parse(', "'COM_KUNENA_POST_SUCCESS_SCHEDULED'");
        $this->assertFileHas('src/plugins/plg_task_kunena/src/Extension/Kunena.php', "'publish.scheduledreplies' => [", "'method'          => 'publishScheduledReplies'", 'KunenaMessageSchedule::publishDue(');
        $this->assertFileHas('src/plugins/plg_task_kunena/script.php', "'addPublishScheduledRepliesTask' =>", 'function addPublishScheduledRepliesTask()', "'type'            => 'publish.scheduledreplies'", "'interval-minutes' => 5");
    }

    public function testTheReportsPluginHasItsParts(): void
    {
        $this->assertFileExists(Files::path('src/plugins/plg_kunena_reports/reports.xml'));
        $this->assertFileExists(Files::path('src/plugins/plg_kunena_reports/src/Extension/Reports.php'));
        $this->assertFileExists(Files::path('src/plugins/plg_kunena_reports/services/provider.php'));
    }
}
