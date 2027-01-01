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

namespace Kunena\Tests\Integration\Plugin\Kunena\Reports;

use Closure;
use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Event\GenericEvent;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\QueryMonitorInterface;
use Joomla\DI\Container;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategory;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessage;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopic;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Forum\Plugin\Kunena\Reports\Extension\Reports;
use Kunena\Tests\Integration\DBTestInterface;
use Kunena\Tests\Integration\DBTestTrait;
use Kunena\Tests\Integration\IntegrationTestCase;
use PHPUnit\Framework\MockObject\Stub;
use ReflectionClass;
use ReflectionProperty;

/**
 * The plugin Kunena - Reports, which makes a topic of the reports of a post in a category of the moderators.
 *
 * The topic of the reports of a post: a moderator who handled the reports deletes it (it goes to the trash). A new report of the same
 * post was added as a reply to that deleted topic, where no moderator sees it; it starts a new topic instead.
 */
final class ReportsTest extends IntegrationTestCase implements DBTestInterface
{
    use DBTestTrait;

    private const int REPORTS = 3;

    private const int REPORT_TOPIC = 5;

    private array $saved = [];

    /**
     * @var  string[]  What the plugin did: "reply" or "topic".
     */
    private array $done = [];

    /**
     * @var  array  The subject and the text of the new topic of a report.
     */
    private array $fields = [];

    private int $floodSkipped = 0;

    protected function setUp(): void
    {
        parent::setUp();

        if (!\defined('JVERSION')) {
            $this->markTestSkipped('The framework of Joomla is not loaded: set KUNENA_TEST_JOOMLA to a Joomla installation.');
        }

        $root = \dirname(__DIR__, 5);
        require_once $root . '/src/plugins/plg_kunena_reports/src/Extension/Reports.php';

        $driver    = $this->getDBDriver();
        $container = new Container();
        $container->share('DatabaseDriver', static fn (): DatabaseDriver => $driver);
        $container->share(DatabaseInterface::class, static fn (): DatabaseDriver => $driver);

        // The texts are their keys (with the placeholders of two of them); the language of the plugin is loaded already.
        $language = $this->createStub(Language::class);
        $language->method('_')->willReturnCallback(static fn ($key) => ['PLG_KUNENA_REPORTS_SUBJECT' => 'Report by %s: %s',
            'PLG_KUNENA_REPORTS_POST_BY' => 'by %s'][$key] ?? $key);
        $language->method('getPaths')->willReturn(['loaded' => true]);
        $application = $this->createStub(CMSApplicationInterface::class);
        $application->method('getLanguage')->willReturn($language);

        // The category of the reports and the deleted topic of the reports of the post.
        $category = $this->createStub(KunenaCategory::class);
        $category->method('exists')->willReturn(true);
        $category->method('newTopic')->willReturnCallback(function (?array $fields): array {
            $this->done[]  = 'topic';
            $this->fields = $fields;
            $topic        = $this->createStub(KunenaTopic::class);
            $topic->id    = 6;

            $message = $this->createStub(KunenaMessage::class);
            $message->method('skipFloodCheck')->willReturnCallback(function (): void {
                $this->floodSkipped++;
            });

            return [$topic, $message];
        });

        $reportTopic       = $this->createStub(KunenaTopic::class);
        $reportTopic->id   = self::REPORT_TOPIC;
        $reportTopic->hold = 2;
        $reportTopic->moved_id = 0;
        $reportTopic->method('exists')->willReturn(true);
        $reportTopic->method('newReply')->willReturnCallback(function (): Stub {
            $this->done[] = 'reply';

            return $this->createStub(KunenaMessage::class);
        });

        $this->saved = [
            'container'   => Factory::$container,
            'application' => Factory::$application,
            'language'    => Factory::$language,
            'categories'  => $this->replace(KunenaCategoryHelper::class, '_instances', [self::REPORTS => $category]),
            'topics'      => $this->replace(KunenaTopicHelper::class, '_instances', [self::REPORT_TOPIC => $reportTopic]),
            'uri'         => $this->replace(Uri::class, 'instances', ['SERVER' => new Uri('http://localhost/index.php')]),
        ];

        Factory::$container   = $container;
        Factory::$application = $application;
        Factory::$language    = $language;

        // Loading KunenaRoute runs its initialize(), which stops at once for an application of the command line.
        $config = $this->replace(KunenaConfig::class, 'instance', (new ReflectionClass(KunenaConfig::class))->newInstanceWithoutConstructor());
        $cli    = $this->createStub(CMSApplicationInterface::class);
        $cli->method('isClient')->willReturn(true);
        Factory::$application = $cli;
        class_exists(KunenaRoute::class);
        Factory::$application = $application;
        $this->replace(KunenaConfig::class, 'instance', $config);

        $driver->setQuery(str_replace(';', '', (string) file_get_contents($root . '/src/plugins/plg_kunena_reports/sql/install.mysql.utf8.sql')))->execute();
        // The table of the plugin is dropped after the test: its row is not one which the helper of the tests empties.
        $driver->setQuery('INSERT INTO #__kunena_reports (message_id, topic_id, reports, reporters, created_time) VALUES (10, ' . self::REPORT_TOPIC . ", 1, '[7]', 1)")->execute();
    }

    protected function tearDown(): void
    {
        if ($this->saved) {
            $this->getDBDriver()->setQuery('DROP TABLE IF EXISTS `#__kunena_reports`')->execute();
            Factory::$container   = $this->saved['container'];
            Factory::$application = $this->saved['application'];
            Factory::$language    = $this->saved['language'];
            $this->replace(KunenaCategoryHelper::class, '_instances', $this->saved['categories']);
            $this->replace(KunenaTopicHelper::class, '_instances', $this->saved['topics']);
            $this->replace(Uri::class, 'instances', $this->saved['uri']);
        }

        parent::tearDown();
    }

    public function testANewReportOfThePostStartsANewTopicWhenTheTopicOfItsReportsWasDeleted(): void
    {
        $this->report(10, 'Author', 'Reporter');

        $this->assertSame(['topic'], $this->done);
        $this->assertSame([['topic_id' => 6]], $this->fetchAll('SELECT topic_id FROM #__kunena_reports WHERE message_id = 10'));
    }

    /**
     * The names in the topic of a report are text in BBCode (the parser escapes them when the topic is shown): they were
     * HTML-escaped already, and "Tom & Jerry" read "Tom &amp; Jerry" in the subject and in the text of the report.
     */
    /**
     * The message of the report is not refused by the flood limit: it is no post of the reporter, and the report which came after
     * a post of his was refused (he was not counted for the hold of the post, no topic of the report was made).
     */
    public function testTheReportSkipsTheFloodLimit(): void
    {
        $this->report(10, 'Author', 'Reporter');

        $this->assertSame(1, $this->floodSkipped);
    }

    public function testTheNamesInTheReportAreText(): void
    {
        $this->report(11, 'Ann & Bob', 'Tom & Jerry');

        $this->assertSame(['topic'], $this->done);
        $this->assertStringContainsString('Tom & Jerry', $this->fields['subject']);
        $this->assertStringContainsString(']Tom & Jerry[/url]', $this->fields['message']);
        $this->assertStringContainsString('[quote="Ann & Bob post=11', $this->fields['message']);
        $this->assertStringNotContainsString('&amp;', $this->fields['subject'] . $this->fields['message']);
    }

    /**
     * A moderator of the category of the post is not held back by the reports of the members, as a global moderator is not: the
     * plugin asked isModerator() without the category, so the posts of the moderators of a category were held when the threshold
     * was reached.
     */
    public function testThePostOfAModeratorOfItsCategoryIsNotHeld(): void
    {
        $this->assertFalse($this->report(12, 'Moderator', 'Reporter', 1, true), 'The post of the moderator of its category is not held.');
        $this->assertTrue($this->report(13, 'Member', 'Reporter', 1), 'The post of a member is held.');
    }

    /**
     * Two users report a post at the same moment: the report of the other one, which is stored while this one waits, is counted. The second
     * list replaced the first one.
     */
    public function testTheReportOfAnotherUserAtTheSameMomentIsCounted(): void
    {
        $driver = $this->getDBDriver();
        $driver->setMonitor(new readonly class ($driver->getConnection(), $driver->replacePrefix('#__kunena_reports')) implements QueryMonitorInterface {
            public function __construct(private object $connection, private string $table)
            {
            }

            public function startQuery(string $sql, ?array $boundParams = null): void
            {
                if (str_contains($sql, 'GET_LOCK')) {
                    $this->connection->query("INSERT INTO $this->table (message_id, topic_id, reports, reporters, created_time) VALUES (14, 5, 1, '[9]', 1)");
                }
            }

            public function stopQuery(): void
            {
            }
        });

        try {
            $held = $this->report(14, 'Member', 'Reporter', 2);
        } finally {
            $driver->setMonitor(null);
        }

        $this->assertSame([['reporters' => '[9,8]']], $this->fetchAll('SELECT reporters FROM #__kunena_reports WHERE message_id = 14'));
        $this->assertTrue($held);
    }

    /**
     * The plugin gets the report of the message $id (in the category 2) of $authorName by $reporterName. The names are given by
     * getName() as the forum does: HTML-escaped unless asked for text. The author moderates the category of the post when
     * $moderator is true (and no other category). It says whether the post was held for review.
     */
    private function report(int $id, string $authorName, string $reporterName, int $holdThreshold = 0, bool $moderator = false): bool
    {
        $plugin = (new ReflectionClass(Reports::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty(Reports::class, 'params'))->setValue($plugin, new Registry(['category' => self::REPORTS, 'holdThreshold' => $holdThreshold]));
        $held   = false;

        $name = static fn (string $name): Closure => static fn ($visitorname = '', $escape = true): string => $escape ? htmlspecialchars($name, ENT_COMPAT, 'UTF-8') : $name;

        $author = $this->createStub(KunenaUser::class);
        $author->method('getName')->willReturnCallback($name($authorName));
        $author->method('isModerator')->willReturnCallback(static fn ($category = null): bool => $moderator && $category instanceof KunenaCategory);

        $message          = $this->createStub(KunenaMessage::class);
        $message->id      = $id;
        $message->catid   = 2;
        $message->userid  = 42;
        $message->name    = $authorName;
        $message->hold    = 0;
        $message->message = 'The post';
        $message->method('exists')->willReturn(true);
        $message->method('getAuthor')->willReturn($author);
        $message->method('getCategory')->willReturn($this->createStub(KunenaCategory::class));
        $message->method('publish')->willReturnCallback(static function () use (&$held): true {
            $held = true;

            return true;
        });

        $topic                = $this->createStub(KunenaTopic::class);
        $topic->subject       = 'Topic';
        $topic->first_post_id = 9;

        $reporter         = $this->createStub(KunenaUser::class);
        $reporter->userid = 8;
        $reporter->method('exists')->willReturn(true);
        $reporter->method('getName')->willReturnCallback($name($reporterName));
        $reporter->method('getURL')->willReturn('/profile/8');

        $event = new GenericEvent('onKunenaReportMessage', ['message' => $message, 'topic' => $topic, 'reporter' => $reporter,
            'reason' => 'Spam', 'text' => '', 'url' => 'http://localhost/post/' . $id]);
        $plugin->onKunenaReportMessage($event);

        return $held;
    }

    /**
     * Set a static property of a class and give back the value it had.
     */
    private function replace(string $class, string $name, mixed $value): mixed
    {
        $property = new ReflectionProperty($class, $name);
        $old      = $property->getValue();
        $property->setValue(null, $value);

        return $old;
    }

    /**
     * The topic of the reports was moved with a shadow (to an archive), or merged: the next report is a reply in the topic which the
     * shadow points to, not in the shadow, where nobody sees it.
     */
    public function testANewReportOfAMovedReportTopicIsInTheTopicItself(): void
    {
        $shadow = KunenaTopicHelper::get(self::REPORT_TOPIC);
        $target = $this->createStub(KunenaTopic::class);
        $target->id   = 50;
        $target->hold = 0;
        $target->method('exists')->willReturn(true);
        $target->method('newReply')->willReturnCallback(function (): Stub {
            $this->done[] = 'reply in the target';

            return $this->createStub(KunenaMessage::class);
        });
        $shadow->hold = 0;
        $shadow->method('getTopic')->willReturn($target);

        $this->report(10, 'Author', 'Reporter');

        $this->assertSame(['reply in the target'], $this->done);
    }
}
