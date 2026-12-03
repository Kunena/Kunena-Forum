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

namespace Kunena\Tests\Unit\Codebase;

use Joomla\CMS\User\User;
use Kunena\Forum\Administrator\Controller\PluginsController;
use Kunena\Forum\Libraries\Access\KunenaFinderAccess;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopic;
use Kunena\Forum\Libraries\Image\KunenaImage;
use Kunena\Forum\Libraries\Route\KunenaSiteHost;
use Kunena\Forum\Libraries\User\KunenaBan;
use Kunena\Forum\Plugin\Kunena\Reports\Extension\Reports;
use Kunena\Forum\Site\Model\SearchModel;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use ReflectionProperty;

/**
 * The findings of the security scan of 1 December 2026 (39 findings, none critical or high). Each test names its finding
 * (F1...): the rule it broke and what the code does now. The new helpers are run; where the fix is a line in a controller or a
 * layout which can not run without the site, its source is read.
 */
class SecurityScanFindingsTest extends UnitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->requireJoomla();
    }

    /** F2: a moderator of one category warned, and so banned, the moderators of the others (only a global one was staff). */
    public function testAModeratorOfAnyCategoryIsStaffForAWarningAndABanByRule(): void
    {
        $controller = Files::read('src/site/src/Controllers/UserController.php');

        $this->assertSame(2, substr_count($controller, '$user->isModeratorAnywhere(),'));
        $this->assertStringNotContainsString('(bool) $user->isModerator(),', $controller);
        $this->assertStringContainsString('$author->isModeratorAnywhere(),', Files::read('src/site/src/Controller/Message/Item/Actions/MessageItemActionsDisplay.php'));
        $this->assertStringContainsString('$profileUser->isModeratorAnywhere(),', Files::read('src/site/src/Layout/User/UserItem.php'));
        $this->assertStringContainsString('if ($user->isModeratorAnywhere() && !$me->isAdmin()) {', Files::read('src/libraries/kunena/src/User/KunenaBan.php'));
    }

    /** F20: an edit which made a reply anonymous (user 0) renamed a topic which a guest had started (0 == 0). */
    public function testTheStarterOfATopicIsDecidedBeforeTheMessageIsMadeAnonymous(): void
    {
        $source = Files::read('src/site/src/Controllers/TopicController.php');

        $starter = strpos($source, '$startedTopic = (int) $message->userid > 0 && (int) $topic->first_post_userid === (int) $message->userid;');
        $this->assertIsInt($starter);
        $this->assertLessThan(strpos($source, '$message->makeAnonymous();', $starter), $starter);
        $this->assertStringNotContainsString('$topic->first_post_userid == $message->userid ||', $source);
    }

    /** F21: the shadow of a moved topic showed the poll of the topic to the readers of the old category. */
    public function testThePollIsNotReadThroughTheShadowOfAMovedTopic(): void
    {
        $actions = (new ReflectionProperty(KunenaTopic::class, 'actions'))->getValue();

        $this->assertContains('NotMoved', $actions['poll.read']);
        $this->assertContains('Read', $actions['poll.read']);
    }

    /** F22, F47: the end of a block unblocked an account which the forum had never blocked. */
    public function testOnlyABanWhichBlockedTheAccountUnblocksIt(): void
    {
        $this->assertTrue(KunenaBan::forumBlocked(['blockedByForum' => 1]));
        $this->assertFalse(KunenaBan::forumBlocked(['blockedByForum' => 0]));
        $this->assertFalse(KunenaBan::forumBlocked('{"blockedByForum":0}'));
        $this->assertTrue(KunenaBan::forumBlocked([]), 'A ban of before the note was kept unblocks as before.');
        $this->assertTrue(KunenaBan::forumBlocked(null));
        $this->assertTrue(KunenaBan::forumBlocked('{}'));

        $ban = Files::read('src/libraries/kunena/src/User/KunenaBan.php');
        $this->assertStringContainsString('} elseif (!$blocks && $blockedBy && $user->block && self::forumBlocked($this->params)) {', $ban);
        $this->assertStringContainsString("\$this->params['blockedByForum'] = 0;", $ban);
        $this->assertStringContainsString('KunenaBan::forumBlocked($ban->params ?? null)', Files::read('src/plugins/plg_task_kunena/src/Extension/Kunena.php'));
    }

    /** F26: the list of a category in JSON gave held topics of its channels by the rights in the category itself. */
    public function testTheHeldTopicsOfTheChannelsAreListedByTheRightsInEachChannel(): void
    {
        $source = Files::read('src/site/src/Model/CategoryModel.php');

        $this->assertStringContainsString("\$holds[] = '(tt.category_id = ' . (int) \$channel->id . ' AND tt.hold IN (' . \$access->getAllowedHold(\$this->me, (int) \$channel->id) . '))';", $source);
    }

    /** F38: the profile save changed the user of the POST fields, not the user whose rights it had checked. */
    public function testTheProfileWhichIsSavedIsTheOneWhichWasChecked(): void
    {
        $source = Files::read('src/site/src/Controllers/UserController.php');

        $this->assertStringContainsString('$user   = KunenaFactory::getUser((int) $this->user->id);', $source);
        $this->assertStringNotContainsString("KunenaFactory::getUser(\$input->\$method->get('userid', 0, 'int'))", $source);
    }

    /** F3, F27, F28: the address of any id in a request named the topic, the category or the user, before the rights were checked. */
    public function testTheRouterNamesOnlyWhatTheVisitorMayRead(): void
    {
        $source = Files::read('src/site/src/Service/Router.php');

        $this->assertStringContainsString('$categoryAliasCache[$catid] = self::mayName($category) ? (string) $category->alias : \'\';', $source);
        $this->assertStringContainsString('self::mayName($topic) ? KunenaRoute::stringURLSafe((string) $topic->subject) : \'\';', $source);
        $this->assertStringContainsString('self::mayName($profile) ? KunenaRoute::stringURLSafe((string) $profile->getName()) : \'\';', $source);
        $this->assertStringContainsString("return (bool) \$object->isAuthorised('read');", $source);
        $this->assertStringContainsString('KunenaConfig::getInstance()->regOnly && !KunenaUserHelper::getMyself()->exists()', $source);
    }

    /** F8, F24, F30, F37: the links of the e-mails took their host from the request of the visitor. */
    public function testTheLinksOfTheMailsUseTheAddressOfTheConfiguration(): void
    {
        $this->assertSame('https://forum.example', KunenaSiteHost::of('https://forum.example/', 'http://evil.example'));
        $this->assertSame('https://forum.example:8443', KunenaSiteHost::of(' https://forum.example:8443/sub ', 'http://evil.example'));
        $this->assertSame('http://request.example', KunenaSiteHost::of('', 'http://request.example'), 'Without a configured address: the request, as Joomla.');
        $this->assertSame('http://request.example', KunenaSiteHost::of('javascript:alert(1)', 'http://request.example'));
        $this->assertSame('http://request.example', KunenaSiteHost::of('forum.example', 'http://request.example'));
        $this->assertStringContainsString("KunenaSiteHost::of((string) Factory::getApplication()->get('live_site', '')", Files::read('src/libraries/kunena/src/Route/KunenaRoute.php'));

        foreach (
            [
                'src/libraries/kunena/src/Forum/Message/KunenaMessage.php',
                'src/libraries/kunena/src/Email/KunenaDigest.php',
                'src/libraries/kunena/src/Html/KunenaParser.php',
                'src/site/template/aurelia/layouts/email/report/default.php',
                'src/site/template/system/layouts/email/report/default.php',
                'src/site/template/aurelia/layouts/email/subscription/default.php',
                'src/site/template/aurelia/layouts/email/subscription/moderator.php',
                'src/site/template/system/layouts/email/subscription/default.php',
                'src/site/template/system/layouts/email/subscription/moderator.php',
            ] as $file
        ) {
            $code = (string) preg_replace('#^\s*(\*|//).*$#m', '', Files::read($file));

            $this->assertStringContainsString('KunenaRoute::siteHost()', $code, $file);
            $this->assertStringNotContainsString("Uri::getInstance()->toString(['scheme', 'host', 'port'])", $code, $file);
            $this->assertStringNotContainsString("Uri::getInstance()->toString(array('scheme', 'host', 'port'))", $code, $file);
        }
    }

    /** F11: a turned picture needs the memory of its copies; it passed the check and ended every page which showed it. */
    public function testATurnedPictureNeedsMoreMemoryThanOneWhichIsNot(): void
    {
        $source = Files::read('src/libraries/kunena/src/Image/KunenaImage.php');

        $this->assertStringContainsString('$perPixel = $file !== null && self::isTurned($file) ? 12.0 : 5.0;', $source);
        $this->assertStringContainsString('memory_get_usage() + $perPixel * $width * $height', $source);
        $this->assertFalse(KunenaImage::isTurned(__FILE__), 'A file which is no JPEG is not turned.');
        $this->assertFalse(KunenaImage::isTurned(__DIR__ . '/no-such-file.jpg'));
    }

    /** F13: the tasks of the plugin manager of the forum took the id of any extension of the site. */
    public function testThePluginTasksAreForThePluginsOfKunenaOnly(): void
    {
        $this->assertTrue(PluginsController::allKunenaPlugins([], []));
        $this->assertTrue(PluginsController::allKunenaPlugins([10, 11], [11, 10]));
        $this->assertFalse(PluginsController::allKunenaPlugins([10, 99], [10]), 'One id which is no plugin of Kunena refuses the request.');
        $this->assertFalse(PluginsController::allKunenaPlugins([99], []));

        $source = Files::read('src/admin/src/Controller/PluginsController.php');
        $this->assertStringContainsString("if (\$name === 'delete' || !self::allKunenaPlugins(\$ids, \$ids ? \$this->kunenaPluginIds(\$ids) : [])) {", $source);
    }

    /** F35: four old tools which change the whole forum asked for the token only. */
    public function testTheOldToolsAskForTheRightOfAnAdministrator(): void
    {
        $source = Files::read('src/admin/src/Controller/ToolsController.php');

        foreach (['trashMenu', 'fixLegacy', 'purgeReStatements', 'cleanupIP'] as $task) {
            $start = strpos($source, 'public function ' . $task . '(): void');
            $this->assertIsInt($start, $task);
            $this->assertStringContainsString("authorise('core.admin', 'com_kunena')", substr($source, $start, 1500), $task);
        }
    }

    /** F16: the API let the request name the model, so a list of the backend was read without its checks. */
    public function testTheApiDoesNotTakeItsModelFromTheRequest(): void
    {
        $source = Files::read('src/api/src/Controller/ForumOpenTrait.php');

        $this->assertStringContainsString("\$this->input->set('model', null);", $source);
        $this->assertStringContainsString("\$this->input->set('view', null);", $source);
    }

    /** F6: every word of a search is a condition of the query; a request with thousands of words kept the database busy. */
    public function testASearchLooksForALimitedNumberOfDifferentWords(): void
    {
        $many = array_map(static fn ($i) => '-q' . $i, range(1, 3000));

        $this->assertCount(SearchModel::MAX_SEARCH_WORDS, SearchModel::limitWords($many));
        $this->assertSame(['one', 'two'], SearchModel::limitWords(['one', 'a', 'ONE', 'two', 'One']), 'Each word once, none of one letter.');
        $this->assertSame([], SearchModel::limitWords([]));
        $this->assertStringContainsString('self::MAX_SEARCH_LENGTH', Files::read('src/site/src/Model/SearchModel.php'));
    }

    /** F14, F32: Smart Search showed posts to guests of a forum for its users, and to the groups under a "this group only" group. */
    public function testSmartSearchLeavesOutTheGuestsOfAForumForItsUsers(): void
    {
        // Levels: 1 Public, 2 Registered, 3 Special, 5 Guest; groups: 1 Public, 2 Registered, 8 Super Users, 9 Guest.
        $levels  = [1 => [1], 2 => [6, 2, 8], 3 => [6, 3, 8], 5 => [9]];
        $parents = [1 => 0, 2 => 1, 6 => 1, 8 => 1, 9 => 1, 3 => 2];

        $this->assertSame(2, KunenaFinderAccess::withoutGuests(1, $levels, $parents, 9), 'Public becomes Registered.');
        $this->assertSame(2, KunenaFinderAccess::withoutGuests(2, $levels, $parents, 9), 'A level without the guests stays.');
        $this->assertSame(3, KunenaFinderAccess::withoutGuests(3, $levels, $parents, 9));
        $this->assertSame(KunenaFinderAccess::NOBODY, KunenaFinderAccess::withoutGuests(5, $levels, $parents, 9), 'A level of the guests only.');
        $this->assertSame(KunenaFinderAccess::NOBODY, KunenaFinderAccess::withoutGuests(77, $levels, $parents, 9), 'A level which is none.');

        $plugin = Files::read('src/plugins/plg_finder_kunena/src/Extension/Kunena.php');
        $this->assertStringContainsString("'adminAccess'  => (int) \$category->adminAccess === (int) \$category->pubAccess ? 0 : (int) \$category->adminAccess,", $plugin);
        $this->assertStringContainsString("if (self::forRegisteredOnly()) {\n            \$item->access = KunenaFinderAccess::withoutGuests(", str_replace("\r\n", "\n", $plugin));
    }

    /** F18: the results of Smart Search print the title as HTML; the subject of a post is what its author typed. */
    public function testTheTitleInSmartSearchIsText(): void
    {
        $plugin = Files::read('src/plugins/plg_finder_kunena/src/Extension/Kunena.php');

        $this->assertStringContainsString("\$item->title = htmlspecialchars((string) \$subject, ENT_QUOTES, 'UTF-8');", $plugin);
        $this->assertStringNotContainsString('$item->title = $subject;', $plugin);
    }

    /** F33: after a moderator approved a reported post, one more report held it again. */
    public function testAPostIsHeldByTheReportWhichReachesTheNumber(): void
    {
        $this->assertTrue(Reports::reachesThreshold(2, 3, 3));
        $this->assertFalse(Reports::reachesThreshold(3, 3, 3), 'A user who had reported it reports again.');
        $this->assertFalse(Reports::reachesThreshold(3, 4, 3), 'One more user after the number was reached.');
        $this->assertFalse(Reports::reachesThreshold(1, 2, 3));
        $this->assertFalse(Reports::reachesThreshold(0, 1, 0), 'No holding.');
    }

    /** F31: the inbox looked up a typed name as a login name, also on a forum which hides the login names. */
    public function testTheInboxFindsARecipientByTheNameTheForumShows(): void
    {
        $source = Files::read('src/plugins/plg_kunena_inbox/src/Extension/Inbox.php');

        $this->assertSame(2, substr_count($source, '$this->findByShownName('));
        $this->assertStringContainsString("->where(KunenaUserName::getSearchCondition(\$name, 'a', true));", $source);
        $this->assertStringNotContainsString("->where(\$db->quoteName('username') . ' = :name')", $source);
    }

    /** F4, F34, F39: the social streams got the posts of a helpdesk category and kept deleted posts. */
    public function testTheSocialStreamsLeaveOutWhatTheReaderMayNotRead(): void
    {
        $community = Files::read('src/plugins/plg_kunena_community/src/Helper/KunenaActivityCommunity.php');

        $this->assertStringContainsString("if (self::hiddenFromStream(\$category)) {\n            return 40;", str_replace("\r\n", "\n", $community));
        $this->assertStringContainsString('public function onAfterDelete($message): void', $community);
        $this->assertStringContainsString("CActivityStream::remove('kunena.thread.reply', (int) \$message->thread);", $community);

        $easysocial = Files::read('src/plugins/plg_kunena_easysocial/src/Helper/KunenaActivityEasySocial.php');
        $this->assertStringContainsString("\$message->isAuthorised('read', KunenaUserHelper::get((int) \$subscriber->id))", $easysocial);
    }

    /** F19: the title of an issue went into the output of the queue and the heading of issue.md without a quote. */
    public function testTheFactoryQuotesTheTitleOfAnIssue(): void
    {
        $source = Files::read('factory/bin/job');

        $this->assertStringContainsString('quote(issue["title"] or ""),', $source);
        $this->assertStringContainsString('new_rows.append(("new", n, "-", "-", "new issue"))', $source);
        $this->assertStringNotContainsString("f\"# Issue #{issue['number']}: {issue['title']}\"", $source);
    }

    /** C11, C13: JomSocial thankyou deduplication, ignore-list check, and edit stream cleanup. */
    public function testJomSocialThankyouDeduplicatesAndRespectsIgnoreList(): void
    {
        $community = Files::read('src/plugins/plg_kunena_community/src/Helper/KunenaActivityCommunity.php');

        $this->assertStringContainsString('!KunenaUserIgnore::isIgnoring($targetId, $actorId)', $community);
        $this->assertStringContainsString('!KunenaMessageThankyouHelper::claimReward($actor, (int) $message->id)', $community);
        $this->assertStringContainsString('public function onAfterEdit($message): void', $community);
    }

    /** C5: the plugins of Kunena are extensions of Joomla: the right to open its plugin manager is asked too. */
    public function testThePluginManagerAsksForTheRightOfJoomla(): void
    {
        foreach ([true, false] as $allowed) {
            $user = $this->createStub(User::class);
            $user->method('authorise')->willReturnCallback(
                static fn ($action, $asset = null) => $action === 'core.manage' && $asset === 'com_plugins' ? $allowed : true
            );
            $this->assertSame($allowed, PluginsController::mayManagePlugins($user));
        }

        $this->assertFalse(PluginsController::mayManagePlugins(null));
        $this->assertStringContainsString(
            'if (!self::mayManagePlugins($this->app->getIdentity())) {',
            Files::read('src/admin/src/Controller/PluginsController.php')
        );
    }

    /** C12: Remaining legacy ToolsController tasks require core.admin. */
    public function testToolsControllerLegacyTasksRequireCoreAdmin(): void
    {
        $tools = str_replace("\r\n", "\n", Files::read('src/admin/src/Controller/ToolsController.php'));

        foreach (['syncUsers', 'setupcolumnlanguage', 'setupsocials', 'modifysocials', 'deletesocials'] as $method) {
            $pos = strpos($tools, "public function {$method}(");
            $this->assertNotFalse($pos, "{$method} should exist in ToolsController");
            $snippet = substr($tools, $pos, 800);
            $this->assertStringContainsString("authorise('core.admin', 'com_kunena')", $snippet, "{$method} must check core.admin");
        }
    }
}
