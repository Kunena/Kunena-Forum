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

namespace Kunena\Tests\Integration\Component\Site\Controllers;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Component\ComponentRecord;
use Joomla\CMS\Factory;
use Joomla\Event\DispatcherInterface;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Exception\KunenaExceptionAuthorise;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategory;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Forum\KunenaForum;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHelper;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;
use Kunena\Forum\Libraries\Template\KunenaTemplate;
use Kunena\Forum\Libraries\Tools\KunenaUserCleanup;
use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Forum\Libraries\User\KunenaUserSocials;
use Kunena\Forum\Site\Controllers\UserController;
use Kunena\Tests\Integration\Component\ControllerTestCase;
use Kunena\Tests\Unit\Support\Files;
use ReflectionProperty;
use RuntimeException;

/**
 * The box "delete the posts" of a ban on the site: a post which cannot be saved (an imported one without a subject) is named, and the
 * other ones are deleted. The ban stopped at it with an error page, and the rest of the posts of the spammer stayed in the forum.
 */
final class UserControllerBanPostsTest extends ControllerTestCase
{
    private const int ADMIN = 10;

    private const int SPAMMER = 20;

    protected function controller(): string
    {
        return UserController::class;
    }

    protected function setUp(): void
    {
        parent::setUp();

        $template         = $this->createStub(KunenaTemplate::class);
        $template->params = new Registry();
        $this->replace(KunenaTemplate::class, '_instances', ['agora' => $template]);

        $this->user(self::ADMIN);
        $this->user(self::SPAMMER);
        $this->insertRow('#__kunena_user_categories', ['user_id' => self::ADMIN, 'category_id' => 0, 'role' => 2, 'params' => '']);

        foreach ([1 => '', 2 => 'T'] as $id => $subject) {
            $this->insertRow('#__kunena_topics', ['id' => $id, 'category_id' => self::CATEGORY, 'subject' => 'T', 'posts' => 1, 'first_post_id' => $id, 'first_post_time' => 1000, 'first_post_userid' => self::SPAMMER, 'last_post_id' => $id, 'last_post_time' => 1000, 'last_post_userid' => self::SPAMMER, 'language' => '*']);
            $this->insertRow('#__kunena_messages', ['id' => $id, 'thread' => $id, 'catid' => self::CATEGORY, 'userid' => self::SPAMMER, 'name' => 'N', 'subject' => $subject, 'time' => 1000, 'ip' => '']);
            $this->insertRow('#__kunena_messages_text', ['mesid' => $id, 'message' => 'Spam']);
        }
    }

    public function testAPostWhichCannotBeDeletedDoesNotKeepTheOtherOnes(): void
    {
        $this->runTask('ban', self::ADMIN, ['userid' => self::SPAMMER, 'bandelposts' => '1'], 'post', 'site');

        // The only post of its topic: deleted with the topic.
        $this->assertSame([1 => 0, 2 => KunenaForum::TOPIC_DELETED], $this->column('#__kunena_messages', 'hold'), json_encode($this->messages));
        $this->assertContains(['COM_KUNENA_LIB_TABLE_MESSAGES_ERROR_NO_SUBJECT', 'error'], $this->messages);
        $this->assertNotContains('COM_KUNENA_MODERATE_DELETED_BAD_MESSAGES', array_column($this->messages, 0));
    }

    /**
     * A post without a text: the forum makes one itself when the only picture of a post is deleted. Nobody could delete it any more.
     */
    public function testAPostWithoutATextIsDeleted(): void
    {
        $this->getDBDriver()->setQuery("UPDATE #__kunena_messages_text SET message = '' WHERE mesid = 2")->execute();
        $this->runTask('ban', self::ADMIN, ['userid' => self::SPAMMER, 'bandelposts' => '1'], 'post', 'site');

        $this->assertSame(KunenaForum::TOPIC_DELETED, $this->column('#__kunena_messages', 'hold')[2], json_encode($this->messages));
    }

    /**
     * An end in the past (the wrong year) banned nobody, but the posts were deleted.
     */
    public function testABanWithAnEndInThePastIsRefusedAndDeletesNothing(): void
    {
        \defined('KPATH_SITE') || \define('KPATH_SITE', \dirname(__DIR__, 5) . '/src/site');
        $this->runTask('ban', self::ADMIN, ['userid' => self::SPAMMER, 'expiration' => '2020-01-01 00:00:00', 'bandelposts' => '1'], 'post', 'site');

        $this->assertSame([1 => 0, 2 => 0], $this->column('#__kunena_messages', 'hold'), json_encode($this->messages));
        $this->assertSame([], $this->fetchAll('SELECT id FROM #__kunena_users_banned'));
        $this->assertContains('error', array_column($this->messages, 1));
    }

    /**
     * The same in the ban which he has already: the ban ended, and his posts were deleted all the same.
     */
    public function testABanWhichGetsAnEndInThePastStaysAndDeletesNothing(): void
    {
        \defined('KPATH_SITE') || \define('KPATH_SITE', \dirname(__DIR__, 5) . '/src/site');
        $end = gmdate('Y-m-d H:i:s', time() + 864000);
        $this->runTask('ban', self::ADMIN, ['userid' => self::SPAMMER, 'expiration' => $end], 'post', 'site');
        $before = $this->fetchAll('SELECT id, expiration FROM #__kunena_users_banned');
        $this->assertCount(1, $before, json_encode($this->messages));
        $this->messages = [];

        $this->runTask('ban', self::ADMIN, ['userid' => self::SPAMMER, 'expiration' => '2020-01-01 00:00:00', 'bandelposts' => '1'], 'post', 'site');

        $this->assertSame([1 => 0, 2 => 0], $this->column('#__kunena_messages', 'hold'), json_encode($this->messages));
        $this->assertSame($before, $this->fetchAll('SELECT id, expiration FROM #__kunena_users_banned'));
        $this->assertContains('error', array_column($this->messages, 1));
    }

    /**
     * The value of a website which was removed from the list stayed, and was shown again with the website.
     */
    public function testTheProfileIsClearedOfTheWebsitesWhichAreNotInTheListAnyMore(): void
    {
        $driver = $this->getDBDriver();
        $value  = json_encode(['gone_site' => ['value' => 'spamlink']]);
        $driver->setQuery('UPDATE #__kunena_users SET socials = ' . $driver->quote($value) . ' WHERE userid = ' . self::SPAMMER)->execute();
        $record = new ComponentRecord(['option' => 'com_kunena', 'enabled' => 1]);
        $record->setParams(new Registry(['socials' => [['key' => 'facebook', 'title' => 'F', 'url' => '##VALUE##', 'fa' => '', 'nourl' => 1, 'enabled' => 1]]]));
        $this->replace(ComponentHelper::class, 'components', ['com_kunena' => $record] + (array) (new ReflectionProperty(ComponentHelper::class, 'components'))->getValue());
        $this->replace(KunenaUserSocials::class, 'providers', null);
        $this->runTask('ban', self::ADMIN, ['userid' => self::SPAMMER, 'delprofileinfo' => '1'], 'post', 'site');

        $this->assertCount(1, $this->fetchAll('SELECT id FROM #__kunena_users_banned'), json_encode($this->messages));
        $this->assertStringNotContainsString('spamlink', json_encode($this->fetchAll('SELECT socials FROM #__kunena_users')));
    }

    /**
     * The status message stayed, shown with his posts and in the user list: a banned user cannot change it, and nobody else can.
     */
    public function testTheProfileInformationIsDeletedWithTheStatusMessage(): void
    {
        $this->getDBDriver()->setQuery("UPDATE #__kunena_users SET status_text = 'Buy it', personalText = 'Buy it' WHERE userid = " . self::SPAMMER)->execute();
        $this->runTask('ban', self::ADMIN, ['userid' => self::SPAMMER, 'delprofileinfo' => '1'], 'post', 'site');

        $this->assertSame([['personalText' => '', 'status_text' => '']], $this->fetchAll('SELECT personalText, status_text FROM #__kunena_users WHERE userid = ' . self::SPAMMER), json_encode($this->messages));
    }
    /**
     * A category which shows only the topics of others: its posts stayed, and the page said that all of them were deleted.
     */
    public function testThePostsOfACategoryWhichShowsOnlyTheTopicsOfOthersAreDeletedToo(): void
    {
        $this->getDBDriver()->setQuery("UPDATE #__kunena_categories SET channels = '99999' WHERE id = " . self::CATEGORY)->execute();
        $this->runTask('ban', self::ADMIN, ['userid' => self::SPAMMER, 'bandelposts' => '1'], 'post', 'site');

        $this->assertSame(KunenaForum::TOPIC_DELETED, $this->column('#__kunena_messages', 'hold')[2], json_encode($this->messages));
    }

    /**
     * A category of another language than the page, or of another forum of the site, is not there for the visitor of the page: its posts stayed, and the page said
     * that all of them were deleted. (The language and the forum of a page are read once in a request: the category of the test asks whose page it is.)
     */
    public function testThePostsOfAnotherForumOrLanguageAreDeletedToo(): void
    {
        // The application, with the administrator as its user.
        $this->runTask('ban', self::ADMIN, [], 'wrong', 'site');

        // Refused to the current user, as KunenaCategory::authoriseRead() does for a category of another forum.
        $category = new class ($this->fetchAll('SELECT * FROM #__kunena_categories WHERE id = ' . self::CATEGORY)[0]) extends KunenaCategory {
            protected function authoriseRead(KunenaUser $user): ?KunenaExceptionAuthorise
            {
                return (int) $user->userid === (int) KunenaUserHelper::getMyself()->userid ? new KunenaExceptionAuthorise('Of another forum', 404) : null;
            }
        };
        $category->exists(true);
        $this->replace(KunenaCategoryHelper::class, '_instances', [self::CATEGORY => $category] + (new ReflectionProperty(KunenaCategoryHelper::class, '_instances'))->getValue());
        $this->replace(KunenaMessageHelper::class, '_instances', []);
        $this->replace(KunenaTopicHelper::class, '_instances', []);
        $this->assertFalse($category->isAuthorised('read'));

        $this->assertEqualsCanonicalizing([1, 2], array_keys(KunenaUserCleanup::messages(self::SPAMMER)));
        $this->assertNull(KunenaUserCleanup::refusalAnywhere(KunenaMessageHelper::get(1), 'permdelete'));
        $this->assertSame(self::ADMIN, (int) KunenaUserHelper::getMyself()->userid);
    }

    /**
     * Both boxes ticked: also the post which waits, the one which was in the trash already, and the one of a topic in another language than the page.
     */
    public function testThePostsOfAllStatesAndLanguagesAreDeletedForGood(): void
    {
        $driver = $this->getDBDriver();
        $driver->setQuery("UPDATE #__kunena_messages SET subject = 'T'")->execute();
        $driver->setQuery("UPDATE #__kunena_topics SET language = 'nl-NL' WHERE id = 1")->execute();

        foreach ([3 => 1, 4 => KunenaForum::TOPIC_DELETED] as $id => $hold) {
            $this->insertRow('#__kunena_topics', ['id' => $id, 'category_id' => self::CATEGORY, 'subject' => 'T', 'posts' => 1, 'hold' => $hold, 'first_post_id' => $id, 'first_post_time' => 1000, 'first_post_userid' => self::SPAMMER, 'last_post_id' => $id, 'last_post_time' => 1000, 'last_post_userid' => self::SPAMMER, 'language' => '*']);
            $this->insertRow('#__kunena_messages', ['id' => $id, 'thread' => $id, 'catid' => self::CATEGORY, 'userid' => self::SPAMMER, 'name' => 'N', 'subject' => 'T', 'time' => 1000, 'hold' => $hold, 'ip' => '']);
            $this->insertRow('#__kunena_messages_text', ['mesid' => $id, 'message' => 'Spam']);
        }

        $this->runTask('ban', self::ADMIN, ['userid' => self::SPAMMER, 'bandelposts' => '1', 'bandelpostsperm' => '1'], 'post', 'site');

        $this->assertSame([], $this->fetchAll('SELECT id FROM #__kunena_messages'), json_encode($this->messages));
    }

    /**
     * A refused ban (an end in the past) gave an empty form: both reasons and the comment had to be typed again.
     */
    public function testTheTypedTextOfARefusedBanIsKept(): void
    {
        \defined('KPATH_SITE') || \define('KPATH_SITE', \dirname(__DIR__, 5) . '/src/site');
        $request = ['userid' => self::SPAMMER, 'banlevel' => 1, 'reason_public' => 'Spam <3', 'reason_private' => 'Third time', 'comment' => 'See topic 1'];
        $this->runTask('ban', self::ADMIN, $request + ['expiration' => '2020-01-01 00:00:00'], 'post', 'site');

        $this->assertSame(
            ['userid' => self::SPAMMER, 'fields' => ['level' => 1, 'end' => '2020-01-01 00:00:00', 'public' => 'Spam <3', 'private' => 'Third time', 'comment' => 'See topic 1']],
            $this->userState['com_kunena.ban.refused'] ?? null,
        );

        // The box of a message has no such form.
        $this->userState = [];
        $this->runTask('ban', self::ADMIN, $request + ['expiration' => '2020-01-01 00:00:00', 'quick' => 1], 'post', 'site');
        $this->assertArrayNotHasKey('com_kunena.ban.refused', $this->userState);

        // The form needs a whole site: its code is read.
        $layout = Files::read('src/site/template/aurelia/layouts/user/ban/form/default.php');

        foreach (['level', 'end', 'public', 'private', 'comment'] as $field) {
            $this->assertStringContainsString("\$this->fields['" . $field . "']", $layout);
        }
    }

    /**
     * A plugin which refuses the delete of one post: the ban stopped there with an error page, and the other posts stayed.
     */
    public function testAPostWhichCannotBeDeletedForGoodDoesNotKeepTheOtherOnes(): void
    {
        $refused = 0;
        Factory::getContainer()->get(DispatcherInterface::class)->addListener('onKunenaBeforeDelete', static function () use (&$refused): void {
            if (!$refused++) {
                throw new RuntimeException('Not this one');
            }
        });
        $this->runTask('ban', self::ADMIN, ['userid' => self::SPAMMER, 'bandelpostsperm' => '1'], 'post', 'site');

        $this->assertCount(1, $this->fetchAll('SELECT id FROM #__kunena_messages'), json_encode($this->messages));
        $this->assertContains(['Not this one', 'error'], $this->messages);
        $this->assertNotContains('COM_KUNENA_MODERATE_DELETED_PERM_BAD_MESSAGES', array_column($this->messages, 0));
    }
}
