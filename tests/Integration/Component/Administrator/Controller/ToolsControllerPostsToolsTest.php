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

namespace Kunena\Tests\Integration\Component\Administrator\Controller;

use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Router\Router;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\User\User;
use Joomla\CMS\User\UserFactoryInterface;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseInterface;
use Joomla\DI\Container;
use Joomla\Event\Dispatcher;
use Joomla\Event\DispatcherInterface;
use Joomla\Input\Input;
use Joomla\Registry\Registry;
use Kunena\Forum\Administrator\Controller\ToolsController;
use Kunena\Forum\Libraries\Access\KunenaAccess;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Forum\KunenaDiagnostics;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Tests\Integration\DBTestInterface;
use Kunena\Tests\Integration\DBTestTrait;
use Kunena\Tests\Integration\IntegrationTestCase;
use PHPUnit\Framework\MockObject\Stub;
use ReflectionClass;
use ReflectionProperty;

/**
 * The tools of the backend which change the posts and the data of the forum (Purge restatements, Clean up IP addresses) and the
 * tools of the social networks: what they change, and what they say.
 */
final class ToolsControllerPostsToolsTest extends IntegrationTestCase implements DBTestInterface
{
    use DBTestTrait;

    private array $saved = [];

    private string $redirect = '';

    private mixed $savedServer = null;

    private ?Dispatcher $dispatcher = null;

    public function getSchemasToLoad(): array
    {
        return ['kunena', 'joomla'];
    }

    protected function setUp(): void
    {
        parent::setUp();

        if (!\defined('JVERSION')) {
            $this->markTestSkipped('The framework of Joomla is not loaded: set KUNENA_TEST_JOOMLA to a Joomla installation.');
        }

        $driver    = $this->getDBDriver();
        $container = new Container();
        $container->share('DatabaseDriver', static fn (): DatabaseDriver => $driver);
        $container->share(DatabaseInterface::class, static fn (): DatabaseDriver => $driver);
        $userFactory = $this->createStub(UserFactoryInterface::class);
        $userFactory->method('loadUserById')->willReturnCallback(static function (int $id): User {
            $user     = new User();
            $user->id = $id;

            return $user;
        });
        $container->share(UserFactoryInterface::class, static fn (): Stub => $userFactory);

        $language = $this->createStub(Language::class);
        $language->method('_')->willReturnArgument(0);
        $language->method('getTag')->willReturn('en-GB');
        $language->method('getPluralSuffixes')->willReturn([]);

        // The administrator application (no constructor) with a session, an administrator of the forum and the secret which make
        // the form token.
        $session = $this->createStub(Session::class);
        $session->method('getToken')->willReturn('token');
        $this->dispatcher = new Dispatcher();
        $application      = (new ReflectionClass(AdministratorApplication::class))->newInstanceWithoutConstructor();
        $application->setDispatcher($this->dispatcher);
        $application->setSession($session);
        $application->setContainer($container);
        $me = new class () extends User {
            public function authorise($action, $assetname = null)
            {
                return $action === 'core.admin' && $assetname === 'com_kunena';
            }
        };
        $me->id = 1;
        $application->loadIdentity($me);
        (new ReflectionProperty(AdministratorApplication::class, 'name'))->setValue($application, 'administrator');
        (new ReflectionProperty(AdministratorApplication::class, 'config'))->setValue($application, new Registry(['secret' => 'secret']));
        (new ReflectionProperty(AdministratorApplication::class, 'language'))->setValue($application, $language);
        (new ReflectionProperty(AdministratorApplication::class, 'input'))->setValue($application, new Input([]));

        // The redirect after the task: the router of the backend gives the address back.
        $router = $this->createStub(Router::class);
        $router->method('build')->willReturnCallback(static fn ($url): Uri => new Uri($url));

        $this->saved = [
            'container'   => Factory::$container,
            'application' => Factory::$application,
            'language'    => Factory::$language,
            'config'      => $this->replace(KunenaConfig::class, 'instance', (new ReflectionClass(KunenaConfig::class))->newInstanceWithoutConstructor()),
            'access'      => $this->replace(KunenaAccess::class, 'instance', $this->createStub(KunenaAccess::class)),
            'plugins'     => $this->replace(PluginHelper::class, 'plugins', []),
        ];

        Factory::$container   = $container;
        Factory::$application = $application;
        Factory::$language    = $language;

        class_exists(KunenaRoute::class);
        $this->saved['users']    = $this->replace(KunenaUserHelper::class, '_instances', []);
        $this->saved['adminApp'] = $this->replace(KunenaRoute::class, 'adminApp', true);
        $this->saved['routers']  = $this->replace(Route::class, '_router', ['administrator' => $router]);

        // The token of the form in its header.
        $this->savedServer            = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
        $_SERVER['HTTP_X_CSRF_TOKEN'] = Session::getFormToken();
    }

    protected function tearDown(): void
    {
        if ($this->saved) {
            if ($this->savedServer === null) {
                unset($_SERVER['HTTP_X_CSRF_TOKEN']);
            } else {
                $_SERVER['HTTP_X_CSRF_TOKEN'] = $this->savedServer;
            }

            Factory::$container   = $this->saved['container'];
            Factory::$application = $this->saved['application'];
            Factory::$language    = $this->saved['language'];
            $this->replace(KunenaConfig::class, 'instance', $this->saved['config']);
            $this->replace(KunenaAccess::class, 'instance', $this->saved['access']);
            $this->replace(KunenaUserHelper::class, '_instances', $this->saved['users']);
            $this->replace(PluginHelper::class, 'plugins', $this->saved['plugins']);
            $this->replace(KunenaRoute::class, 'adminApp', $this->saved['adminApp']);
            $this->replace(Route::class, '_router', $this->saved['routers']);
        }

        parent::tearDown();
    }

    /**
     * Run a task of the tools with the values of its form, and give back the messages it showed: [text, type].
     */
    private function runTool(string $task, array $input): array
    {
        (new ReflectionProperty(AdministratorApplication::class, 'input'))->setValue(Factory::$application, new Input($input));

        $controller = (new ReflectionClass(ToolsController::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty(ToolsController::class, 'app'))->setValue($controller, Factory::$application);
        (new ReflectionProperty(ToolsController::class, 'input'))->setValue($controller, Factory::$application->getInput());
        (new ReflectionProperty(ToolsController::class, 'baseurl'))->setValue($controller, 'administrator/index.php?option=com_kunena&view=tools');

        $controller->{$task}();
        $this->redirect = (string) (new ReflectionProperty(ToolsController::class, 'redirect'))->getValue($controller);

        return array_map(static fn (array $message): array => [$message['message'], $message['type']], Factory::$application->getMessageQueue());
    }

    /**
     * As runTool(), for a task which reads the posted values.
     */
    private function postTool(string $task, array $input): array
    {
        $post  = $_POST;
        $_POST = $input;

        try {
            return $this->runTool($task, []);
        } finally {
            $_POST = $post;
        }
    }

    /**
     * The plugin "System - Kunena Modify Socials" is on, and answers the event of the tool with $answer (null: no plugin of the
     * group answers).
     */
    private function socialsPlugin(string $event, ?string $answer): void
    {
        $this->replace(PluginHelper::class, 'plugins', [(object) ['type' => 'system', 'name' => 'modifysocials', 'params' => '{}', 'id' => 1]]);

        if ($answer !== null) {
            $this->dispatcher->addListener($event, static function ($event) use ($answer): void {
                $event->addResult($answer);
            });
        }
    }

    /**
     * The topics keep the subject of their first post: the tool changed the messages only, so the lists and the page of a topic
     * still showed "Re: ..." after it said the subjects were purged.
     */
    public function testPurgeRestatementsChangesTheTitlesOfTheTopicsToo(): void
    {
        $this->insertRow('#__kunena_topics', ['id' => 1, 'category_id' => 2, 'subject' => 'Re: Hello']);
        $this->insertRow('#__kunena_messages', ['id' => 1, 'thread' => 1, 'catid' => 2, 'subject' => 'Re: Hello']);

        $messages = $this->runTool('purgeReStatements', ['reString' => 'Re:']);

        $this->assertSame([['COM_KUNENA_MENU_RE_PURGED', 'success']], $messages);
        $this->assertSame('Hello', $this->fetchAll('SELECT subject FROM #__kunena_messages WHERE id = 1')[0]['subject']);
        $this->assertSame('Hello', $this->fetchAll('SELECT subject FROM #__kunena_topics WHERE id = 1')[0]['subject']);
    }

    /**
     * The search of the site (Smart Search) is told of the messages which were changed: its results kept the old subjects.
     */
    public function testPurgeRestatementsTellsTheSearch(): void
    {
        foreach ([1 => 'Re: Hello', 2 => 'Hello', 3 => 'Re:'] as $id => $subject) {
            $this->insertRow('#__kunena_messages', ['id' => $id, 'thread' => 1, 'catid' => 2, 'subject' => $subject]);
            $this->insertRow('#__kunena_messages_text', ['mesid' => $id, 'message' => 'Text']);
        }

        $told = [];
        Factory::$container->share(DispatcherInterface::class, fn (): ?Dispatcher => $this->dispatcher);
        $this->dispatcher->addListener('onKunenaAfterSave', static function ($event) use (&$told): void {
            $table                  = $event->getArgument('subject');
            $told[(int) $table->id] = trim((string) $table->subject);
        });

        $this->runTool('purgeReStatements', ['reString' => 'Re:']);

        $this->assertSame([1 => 'Hello'], $told);
    }

    /**
     * A subject which is only the text was left empty: a message without a subject cannot be saved any more, so nobody could approve
     * it or move it to the trash, and its topic had no title to click on in the lists.
     */
    public function testPurgeRestatementsLeavesASubjectWhichWouldBeEmpty(): void
    {
        $this->insertRows('#__kunena_topics', [['id' => 1, 'category_id' => 2, 'subject' => 'Re: '], ['id' => 2, 'category_id' => 2, 'subject' => 'Re: Re: Hi']]);
        $this->insertRows('#__kunena_messages', [
            ['id' => 1, 'thread' => 1, 'catid' => 2, 'subject' => 'Re: '],
            ['id' => 2, 'thread' => 2, 'catid' => 2, 'subject' => 'Re: Re: Hi'],
        ]);

        $this->runTool('purgeReStatements', ['reString' => 'Re:']);

        $this->assertSame(['Re:', 'Re: Hi'], array_map(trim(...), array_column($this->fetchAll('SELECT subject FROM #__kunena_messages ORDER BY id'), 'subject')));
        $this->assertSame(['Re:', 'Re: Hi'], array_map(trim(...), array_column($this->fetchAll('SELECT subject FROM #__kunena_topics ORDER BY id'), 'subject')));
    }

    /**
     * The tool says how many messages it left as they are, because nothing of their text would be left.
     */
    public function testFindAndReplaceTellsTheMessagesWhichWouldBeEmpty(): void
    {
        $this->insertRow('#__kunena_messages', ['id' => 1, 'thread' => 1, 'catid' => 2, 'subject' => 'Spam']);
        $this->insertRow('#__kunena_messages_text', ['mesid' => 1, 'message' => 'spam.example.com']);

        Factory::$container->share(CacheControllerFactoryInterface::class, fn (): Stub => $this->createStub(CacheControllerFactoryInterface::class));
        // The tool reads its form from the posted values.
        $post  = $_POST;
        $_POST = ['search' => 'spam.example.com', 'replace' => ''];

        try {
            $messages = $this->runTool('findReplace', []);
        } finally {
            $_POST = $post;
        }

        $this->assertSame([['COM_KUNENA_TOOLS_REPLACE_N_CHANGED', 'info'], ['COM_KUNENA_TOPIC_EDIT_N_EMPTY', 'warning']], $messages);
        $this->assertSame('spam.example.com', $this->fetchAll('SELECT message FROM #__kunena_messages_text WHERE mesid = 1')[0]['message']);
    }

    /**
     * The log of the moderation keeps the address of each action: the clean-up left every one of them there.
     */
    public function testTheCleanUpOfTheAddressesCleansTheLogToo(): void
    {
        $old = time() - 40 * 86400;
        $this->insertRow('#__kunena_messages', ['id' => 1, 'thread' => 1, 'catid' => 2, 'ip' => '192.0.2.1', 'time' => $old]);
        $this->insertRows('#__kunena_logs', [
            ['id' => 1, 'user_id' => 5, 'ip' => '192.0.2.1', 'time' => $old, 'operation' => 'x'],
            ['id' => 2, 'user_id' => 5, 'ip' => '192.0.2.2', 'time' => time(), 'operation' => 'x'],
        ]);

        $messages = $this->runTool('cleanupIP', ['cleanup_ip_days' => '30']);

        $this->assertSame([['COM_KUNENA_TOOLS_CLEANUP_IP_DONE', 'success'], ['COM_KUNENA_TOOLS_CLEANUP_IP_LOGS_DONE', 'success']], $messages);
        // No address: NULL, or the empty text of the schema of the tests.
        $this->assertSame([null, '192.0.2.2'], array_map(static fn ($ip) => $ip ?: null, array_column($this->fetchAll('SELECT ip FROM #__kunena_logs ORDER BY id'), 'ip')));
    }

    /**
     * The answer of the plugin (here why it could not make the change) is the message: it came after "saved successfully".
     */
    public function testTheModifySocialsToolSaysWhatThePluginAnswered(): void
    {
        $this->socialsPlugin('onKunenaBeforeModifySocials', 'The file x.ini is not writable');

        $messages = $this->runTool('modifysocials', ['name' => 'mastodon']);

        $this->assertSame([['The file x.ini is not writable', 'message']], $messages);
    }

    /**
     * No plugin answered: nothing was deleted, though the tool said the networks were.
     */
    public function testTheDeleteSocialsToolSaysSoWhenNoPluginAnswered(): void
    {
        $this->socialsPlugin('onKunenaBeforeDeleteSocials', null);

        $messages = $this->runTool('deletesocials', ['socials' => ['mastodon']]);

        $this->assertSame([['COM_KUNENA_TOOLS_SOCIALS_PLUGIN_MODIFYSOCIALS_PLUGIN_NOT_ENABLED', 'error']], $messages);
    }

    /**
     * A plugin which answered without a text did the change: the message of the tool.
     */
    public function testTheDeleteSocialsToolSaysItWasDone(): void
    {
        $this->socialsPlugin('onKunenaBeforeDeleteSocials', '');

        $messages = $this->runTool('deletesocials', ['socials' => ['mastodon']]);

        $this->assertSame([['COM_KUNENA_TOOLS_SOCIALS_SELECTED_HAS_BEEN_DELETED', 'message']], $messages);
    }

    /**
     * Put a value in a static property of a class, and give back the value it had.
     */
    private function replace(string $class, string $name, mixed $value): mixed
    {
        $property = new ReflectionProperty($class, $name);
        $old      = $property->getValue();
        $property->setValue(null, $value);

        return $old;
    }

    /**
     * A recount starts with what is ticked: one which was not finished (the page was closed) went on with its own choices.
     */
    public function testANewRecountTakesItsOwnChoices(): void
    {
        $state  = (object) ['topics' => true, 'usertopics' => true, 'categories' => true, 'users' => true, 'polls' => false, 'step' => 2, 'start' => 50, 'reload' => 3, 'maxId' => 90];
        $states = new Registry();
        $states->set('com_kunena.admin.recount', $state);
        Factory::$application->getSession()->method('get')->willReturnCallback(static fn ($name, $default = null) => $name === 'registry' ? $states : $default);

        $this->runTool('recount', ['users' => '1']);

        $new = $states->get('com_kunena.admin.recount');
        $this->assertSame([false, false, false, true, 0], [$new->topics, $new->usertopics, $new->categories, $new->users, $new->step]);
    }

    /**
     * "RE:", as the page and the manual write it: "Re: Hello" was found and left as it is, and the tool said that there is none. A percent
     * sign is one, not any text.
     */
    public function testPurgeRestatementsFindsThePrefixInAnySpelling(): void
    {
        $this->insertRow('#__kunena_topics', ['id' => 1, 'category_id' => 2, 'subject' => 'Re: Hello']);
        $this->insertRows('#__kunena_messages', [
            ['id' => 1, 'thread' => 1, 'catid' => 2, 'subject' => 'Re: Hello'],
            ['id' => 2, 'thread' => 1, 'catid' => 2, 'subject' => 'RE: Hello'],
            ['id' => 3, 'thread' => 1, 'catid' => 2, 'subject' => 'Results'],
        ]);

        $this->assertSame([['COM_KUNENA_MENU_RE_PURGED', 'success']], $this->runTool('purgeReStatements', ['reString' => 'RE:']));
        $this->runTool('purgeReStatements', ['reString' => 'R%s']);
        $this->assertSame(['Hello', 'Hello', 'Results'], array_column($this->fetchAll('SELECT subject FROM #__kunena_messages ORDER BY id'), 'subject'));
        $this->assertSame('Hello', $this->fetchAll('SELECT subject FROM #__kunena_topics WHERE id = 1')[0]['subject']);
    }

    /**
     * Data retention: the page came back with the age of one year, and the next "Delete" removed more than the administrator had chosen.
     */
    public function testTheDataRetentionKeepsTheChosenAge(): void
    {
        $post = $_POST;

        try {
            foreach (['1825' => '&layout=dataretention&days=1825', '7' => '&layout=dataretention'] as $days => $address) {
                $_POST = ['table' => 'none', 'days' => (string) $days];
                $this->runTool('pruneData', []);
                $this->assertStringEndsWith($address, $this->redirect);
            }
        } finally {
            $_POST = $post;
        }
    }

    /**
     * The numbers of a member are stored with him: they kept the removed thank yous and posts, and no check found it.
     */
    public function testTheMembersAreCountedWithoutTheRemovedRows(): void
    {
        $this->insertRow('#__users', ['id' => 4545, 'name' => 'Writer', 'username' => 'writer4545', 'params' => '']);
        $this->insertRow('#__kunena_users', ['userid' => 4545, 'posts' => 2, 'thankyou' => 1]);
        $this->insertRow('#__kunena_topics', ['id' => 80, 'category_id' => 2, 'subject' => 'Counted', 'posts' => 2, 'first_post_id' => 800, 'first_post_userid' => 4545, 'last_post_id' => 801]);
        $this->insertRow('#__kunena_user_topics', ['user_id' => 4545, 'topic_id' => 80, 'category_id' => 2, 'posts' => 2, 'last_post_id' => 801, 'owner' => 1]);
        $this->insertRow('#__kunena_messages', ['id' => 800, 'parent' => 0, 'thread' => 80, 'catid' => 2, 'userid' => 4545, 'subject' => 'Counted', 'time' => 1000]);
        $this->insertRow('#__kunena_messages_text', ['mesid' => 800, 'message' => 'Text']);
        // The text of this one is gone, and so is the message of the thank you.
        $this->insertRow('#__kunena_messages', ['id' => 801, 'parent' => 800, 'thread' => 80, 'catid' => 2, 'userid' => 4545, 'subject' => 'Counted', 'time' => 2000]);
        $this->insertRow('#__kunena_thankyou', ['postid' => 99999999, 'userid' => 42, 'targetuserid' => 4545, 'time' => '2026-01-01 00:00:00']);

        $this->assertTrue(KunenaDiagnostics::delete('messageMissingMessageBody'));
        $this->assertTrue(KunenaDiagnostics::delete('thankyouOrphaned'));
        $this->assertSame([['posts' => 1, 'last_post_id' => 800]], $this->fetchAll('SELECT posts, last_post_id FROM #__kunena_topics WHERE id = 80'));
        $this->assertSame([['posts' => 1]], $this->fetchAll('SELECT posts FROM #__kunena_user_topics WHERE user_id = 4545'));
        $this->assertSame([['posts' => 1, 'thankyou' => 0]], $this->fetchAll('SELECT posts, thankyou FROM #__kunena_users WHERE userid = 4545'));
    }

    /**
     * A post in the link of a topic which is in the trash, or which waits for approval, does not bring that topic back; and its author has it
     * once: the row of the link kept the post too.
     */
    public function testThePostsInALinkTakeTheStateOfTheirTopic(): void
    {
        $this->insertRow('#__users', ['id' => 4545, 'name' => 'Ann', 'username' => 'ann', 'email' => 'ann@example.org', 'params' => '']);

        $this->insertRow('#__kunena_users', ['userid' => 4545, 'posts' => 3]);

        foreach ([90 => 2, 80 => 1, 70 => 0] as $topic => $hold) {
            $this->insertRow('#__kunena_topics', ['id' => $topic, 'category_id' => 3, 'subject' => 'Moved', 'hold' => $hold, 'first_post_id' => $topic * 10]);
            $this->insertRow('#__kunena_topics', ['id' => $topic + 1, 'category_id' => 2, 'subject' => 'Moved', 'moved_id' => $topic]);

            foreach ([$topic * 10 => [$topic, 3, $hold], $topic * 10 + 1 => [$topic + 1, 2, 0], $topic * 10 + 2 => [$topic + 1, 2, 1]] as $id => [$thread, $category, $state]) {
                $this->insertRow('#__kunena_messages', ['id' => $id, 'parent' => 0, 'thread' => $thread, 'catid' => $category, 'userid' => 4545, 'subject' => 'Moved', 'time' => $id, 'hold' => $state]);
                $this->insertRow('#__kunena_messages_text', ['mesid' => $id, 'message' => "Text $id"]);
            }

            $this->insertRow('#__kunena_user_topics', ['user_id' => 4545, 'topic_id' => $topic + 1, 'category_id' => 2, 'posts' => 1, 'last_post_id' => $topic * 10 + 1]);
        }

        $this->assertTrue(KunenaDiagnostics::fix('movedAndMessages'));
        $this->assertSame(
            [['id' => 70, 'hold' => 0], ['id' => 80, 'hold' => 1], ['id' => 90, 'hold' => 2]],
            $this->fetchAll('SELECT id, hold FROM #__kunena_topics WHERE moved_id = 0 ORDER BY id'),
        );
        // The replies which wait for approval stay so; the visible ones are as their topic, with the time of the delete for the clean-up of the trash.
        $this->assertSame(
            [['id' => 701, 'hold' => 0, 'timed' => 0], ['id' => 702, 'hold' => 1, 'timed' => 0], ['id' => 801, 'hold' => 1, 'timed' => 0],
                ['id' => 802, 'hold' => 1, 'timed' => 0], ['id' => 901, 'hold' => 2, 'timed' => 1], ['id' => 902, 'hold' => 1, 'timed' => 0]],
            $this->fetchAll('SELECT id, hold, deleted_time > 0 AS timed FROM #__kunena_messages WHERE id % 10 > 0 ORDER BY id'),
        );
        // Two visible posts, both in topic 70.
        $this->assertSame([['posts' => 2]], $this->fetchAll('SELECT CAST(SUM(posts) AS SIGNED) AS posts FROM #__kunena_user_topics WHERE user_id = 4545'));
        $this->assertSame([['posts' => 2]], $this->fetchAll('SELECT posts FROM #__kunena_users WHERE userid = 4545'));
    }

    /**
     * A draft which its user changed after the list of the old drafts was opened was deleted with the old ones.
     */
    public function testADraftWhichWasChangedMeanwhileIsNotDeleted(): void
    {
        $old = time() - 100 * 86400;

        foreach ([1 => $old, 2 => time()] as $id => $changed) {
            $this->insertRow('#__kunena_drafts', ['id' => $id, 'user_id' => 5, 'message' => 'Text', 'fields' => '{}', 'created_time' => $old, 'modified_time' => $changed]);
        }

        $this->assertSame([['COM_KUNENA_TOOLS_DRAFTS_N_DELETED', 'success']], $this->postTool('deleteDrafts', ['age' => 90, 'ids' => [1, 2]]));
        $this->assertSame([2], array_map(intval(...), array_column($this->fetchAll('SELECT id FROM #__kunena_drafts'), 'id')));
    }

    /**
     * While the forum is offline or in read-only mode the tool said that the topic was closed or its author might not reply.
     */
    public function testPublishNowSaysThatTheForumIsOffline(): void
    {
        foreach (['boardOffline' => 'COM_KUNENA_A_BOARD_OFFLINE', 'readOnly' => 'COM_KUNENA_A_BOARD_READONLY'] as $setting => $text) {
            (new ReflectionProperty(KunenaConfig::class, 'config'))->setValue(KunenaConfig::getInstance(), [$setting => 1] + ['boardOffline' => 0, 'readOnly' => 0]);
            $messages = $this->postTool('publishScheduled', ['age' => 90, 'ids' => [1]]);

            $this->assertSame([$text . ': COM_KUNENA_TOOLS_DRAFTS_N_PUBLISHED', 'warning'], end($messages));
        }
    }

    /**
     * The only chosen draft was changed meanwhile: "Choose one or more first" was the answer.
     */
    public function testTheOnlyChosenDraftWasChangedMeanwhile(): void
    {
        $this->insertRow('#__kunena_drafts', ['id' => 2, 'user_id' => 5, 'message' => 'Text', 'fields' => '{}', 'created_time' => 1, 'modified_time' => time()]);

        $this->assertSame([['COM_KUNENA_TOOLS_DRAFTS_N_DELETED', 'warning']], $this->postTool('deleteDrafts', ['age' => 90, 'ids' => [2]]));
        $messages = $this->postTool('deleteDrafts', ['age' => 90, 'ids' => []]);
        $this->assertSame(['COM_KUNENA_TOOLS_DRAFTS_NONE_CHOSEN', 'warning'], end($messages));
    }

    /**
     * The table of the log of a forum from Kunena 5 takes no NULL as an address: the tool ended with the error
     * of the database, and the addresses of the log and of the users stayed.
     */
    public function testTheCleanUpOfTheAddressesOfAForumFromKunena5(): void
    {
        $this->insertRow('#__kunena_logs', ['type' => 1, 'user_id' => 1, 'ip' => '192.0.2.7', 'time' => 1000, 'operation' => 'X', 'data' => '']);
        $this->insertRow('#__kunena_logs', ['type' => 1, 'user_id' => 1, 'ip' => '', 'time' => 1000, 'operation' => 'X', 'data' => '']);
        $this->getDBDriver()->setQuery("ALTER TABLE #__kunena_logs MODIFY `ip` varchar(40) NOT NULL DEFAULT ''")->execute();

        try {
            $messages = $this->runTool('cleanupIP', ['cleanup_ip_days' => '1']);
        } finally {
            // The tables are made once for all tests.
            $this->getDBDriver()->setQuery('ALTER TABLE #__kunena_logs MODIFY `ip` varchar(40) NULL')->execute();
        }

        $this->assertSame(['', ''], array_column($this->fetchAll('SELECT ip FROM #__kunena_logs ORDER BY id'), 'ip'), json_encode($messages));
        $this->assertNotContains('error', array_column($messages, 1));
    }
}
