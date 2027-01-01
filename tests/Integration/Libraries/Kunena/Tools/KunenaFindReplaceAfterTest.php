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

namespace Kunena\Tests\Integration\Libraries\Kunena\Tools;

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseInterface;
use Joomla\DI\Container;
use Joomla\Event\Dispatcher;
use Joomla\Event\DispatcherInterface;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHelper;
use Kunena\Forum\Libraries\Tools\KunenaFindReplace;
use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Tests\Integration\DBTestHelper;
use Kunena\Tests\Integration\DBTestInterface;
use Kunena\Tests\Integration\DBTestTrait;
use Kunena\Tests\Integration\IntegrationTestCase;
use Kunena\Tests\Unit\Support\Files;
use PHPUnit\Framework\MockObject\Stub;
use ReflectionClass;
use ReflectionProperty;

/**
 * Find and replace in batches: the next batch starts after the last message of the one before. A replacement which contains the
 * text ("example.com" by "www.example.com") still matches the messages which it changed, so each batch took the same messages
 * again (www.www.example.com) and never reached the others; a change of the case ("colour" by "Colour") did the same.
 */
final class KunenaFindReplaceAfterTest extends IntegrationTestCase implements DBTestInterface
{
    use DBTestTrait;

    private mixed $container;

    public function getSchemasToLoad(): array
    {
        return ['kunena'];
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
        $container->share(DispatcherInterface::class, static fn (): Dispatcher => new Dispatcher());
        $container->share(CacheControllerFactoryInterface::class, fn (): Stub => $this->createStub(CacheControllerFactoryInterface::class));
        $this->container    = Factory::$container;
        Factory::$container = $container;

        foreach ([5, 9] as $id) {
            $this->insertRow('#__kunena_messages', ['id' => $id, 'parent' => 0, 'thread' => $id, 'catid' => 2, 'subject' => 'Links', 'time' => 1000]);
            $this->insertRow('#__kunena_messages_text', ['mesid' => $id, 'message' => 'See www.example.com for it']);
        }
    }

    protected function tearDown(): void
    {
        if (\defined('JVERSION')) {
            Factory::$container = $this->container;
        }

        parent::tearDown();
    }

    public function testTheSearchStartsAfterTheLastMessageOfTheBatch(): void
    {
        $options = KunenaFindReplace::options(['search' => 'example.com', 'replace' => 'www.example.com']);

        $this->assertSame(2, KunenaFindReplace::findOnSite($options)['total']);

        $options = KunenaFindReplace::options(['search' => 'example.com', 'replace' => 'www.example.com', 'after' => 5]);

        $this->assertSame([9], array_column(KunenaFindReplace::findOnSite($options)['items'], 'id'));
    }

    /**
     * The batch gives its last message, and the page after it goes on from there (the replace itself needs the whole forum: its code
     * is read).
     */
    public function testTheBatchGivesItsLastMessageToThePageAfterIt(): void
    {
        $tool       = Files::read('src/libraries/kunena/src/Tools/KunenaFindReplace.php');
        $controller = Files::read('src/admin/src/Controller/ToolsController.php');
        $form       = Files::read('src/admin/tmpl/tools/findreplace.php');

        $this->assertStringContainsString("'last' => \$batch !== [] ? (int) end(\$batch) : (int) \$options['after']", $tool);
        $this->assertStringContainsString("'&after=' . (int) \$result['last']", $controller);
        $this->assertStringContainsString('name="after" value="<?php echo (int) $options[\'after\'] ?>"', $form);
    }

    /**
     * The topics of the changed messages get the new text of their first and last post (the lists, the feeds and the topic page
     * read those copies, they kept the old text).
     */
    public function testTheTopicsOfTheChangedMessagesGetTheirNewText(): void
    {
        $tool = str_replace("\r\n", "\n", Files::read('src/libraries/kunena/src/Tools/KunenaFindReplace.php'));

        $this->assertStringContainsString('SET t.first_post_message = x.message WHERE t.id IN (', $tool);
        $this->assertStringContainsString('SET t.last_post_message = x.message WHERE t.id IN (', $tool);
    }

    /**
     * The title of a topic changes with the subject of its first post, also when only the case is another one ("links" by "LINKS"). A
     * title which a moderator gave the topic stays: the subject of the first post was written over it, also when only the text of a
     * reply was changed.
     */
    public function testTheTitleWhichAModeratorGaveATopicStays(): void
    {
        foreach ([5 => 'Links', 9 => 'Title of a moderator', 20 => 'Links of a moderator', 30 => 'Another title'] as $id => $title) {
            $this->insertRow('#__kunena_topics', ['id' => $id, 'category_id' => 2, 'subject' => $title, 'first_post_id' => $id, 'last_post_id' => $id]);
        }

        foreach ([[20, 20, 'Links'], [30, 30, 'Old subject'], [31, 30, 'Old subject']] as [$id, $thread, $subject]) {
            $this->insertRow('#__kunena_messages', ['id' => $id, 'parent' => 0, 'thread' => $thread, 'catid' => 2, 'subject' => $subject, 'time' => 1000]);
            $this->insertRow('#__kunena_messages_text', ['mesid' => $id, 'message' => $id === 31 ? 'With links' : 'Text']);
        }

        $this->apply(['search' => 'Links', 'replace' => 'LINKS', 'subjects' => 1]);

        $this->assertSame(
            [[5, 'LINKS'], [9, 'Title of a moderator'], [20, 'LINKS of a moderator'], [30, 'Another title']],
            array_map(static fn (array $row): array => [(int) $row['id'], $row['subject']], $this->fetchAll('SELECT id, subject FROM #__kunena_topics ORDER BY id')),
        );
        $this->assertSame('With LINKS', $this->fetchAll('SELECT message FROM #__kunena_messages_text WHERE mesid = 31')[0]['message']);
    }

    /**
     * A message is changed whole or not at all: the subject which became too long for its column was refused after the text was
     * changed and its version recorded, so the message had the new text with the old subject, no editor, and its topic the old
     * text.
     */
    public function testAMessageWhichCannotBeSavedWholeIsNotChanged(): void
    {
        // The strict mode which Joomla sets for the sites (the driver of the tests has none): a text too long is refused, not cut.
        $db   = $this->getDBDriver();
        $mode = (string) $db->setQuery('SELECT @@SESSION.sql_mode')->loadResult();
        // The replacement writes the old text of message 9 to its history: the table is emptied after the test.
        DBTestHelper::markDirty('#__kunena_messages_history');
        $db->setQuery("SET SESSION sql_mode = 'STRICT_TRANS_TABLES'")->execute();
        $long = str_repeat('a', 240) . ' Links';
        $db->setQuery("UPDATE #__kunena_messages SET subject = '" . $long . "' WHERE id = 5")->execute();
        $db->setQuery("UPDATE #__kunena_messages_text SET message = 'See the Links' WHERE mesid = 5")->execute();

        try {
            $this->apply(['search' => 'Links', 'replace' => 'Links and more links', 'subjects' => 1]);
        } finally {
            $db->setQuery('SET SESSION sql_mode = ' . $db->quote($mode))->execute();
        }

        $this->assertSame('See the Links', $this->fetchAll('SELECT message FROM #__kunena_messages_text WHERE mesid = 5')[0]['message']);
        $this->assertSame($long, $this->fetchAll('SELECT subject FROM #__kunena_messages WHERE id = 5')[0]['subject']);
        $this->assertSame('Links and more links', $this->fetchAll('SELECT subject FROM #__kunena_messages WHERE id = 9')[0]['subject']);
    }

    /**
     * A post which is only the text (a spam link) was left empty by the removal of it: a message without a text or a subject cannot
     * be saved any more, so nobody could approve it, move it to the trash or restore it.
     */
    public function testAMessageIsNotLeftWithoutItsTextOrItsSubject(): void
    {
        DBTestHelper::markDirty('#__kunena_messages_history');
        $db = $this->getDBDriver();
        $db->setQuery("UPDATE #__kunena_messages_text SET message = ' example.com ' WHERE mesid = 5")->execute();
        $this->insertRow('#__kunena_messages', ['id' => 12, 'parent' => 0, 'thread' => 12, 'catid' => 2, 'subject' => 'example.com', 'time' => 1000]);
        $this->insertRow('#__kunena_messages_text', ['mesid' => 12, 'message' => 'Hello']);

        $result = $this->apply(['search' => 'example.com', 'replace' => '', 'subjects' => 1]);

        $this->assertSame(
            [[5, 'Links', ' example.com '], [9, 'Links', 'See www. for it'], [12, 'example.com', 'Hello']],
            array_map(
                static fn (array $row): array => [(int) $row['id'], $row['subject'], $row['message']],
                $this->fetchAll('SELECT m.id, m.subject, t.message FROM #__kunena_messages AS m INNER JOIN #__kunena_messages_text AS t ON t.mesid = m.id ORDER BY m.id'),
            ),
        );
        $this->assertSame(1, $result['changed']);
        $this->assertSame([9], array_map(intval(...), array_column($this->fetchAll('SELECT message_id FROM #__kunena_messages_history'), 'message_id')));
    }

    /**
     * The search of the site (Smart Search, which the plugin Kunena - Finder tells of a saved message) still found the old text.
     */
    public function testTheChangedMessagesAreIndexedAgain(): void
    {
        DBTestHelper::markDirty('#__kunena_messages_history');
        $this->getDBDriver()->setQuery("UPDATE #__kunena_messages_text SET message = 'Nothing' WHERE mesid = 5")->execute();

        $plugins = new ReflectionProperty(PluginHelper::class, 'plugins');
        $before  = $plugins->getValue();
        $plugins->setValue(null, []);
        $saved = [];
        Factory::getContainer()->get(DispatcherInterface::class)->addListener('onKunenaAfterSave', static function ($event) use (&$saved): void {
            $saved[] = [$event->getArgument(0), (int) $event->getArgument(1)->id];
        });

        try {
            $this->assertSame(1, $this->apply(['search' => 'example.com', 'replace' => 'example.org'])['changed']);
        } finally {
            $plugins->setValue(null, $before);
        }

        $this->assertSame([['com_kunena.message', 9]], $saved);
    }

    /**
     * The messages are read for the plugins only: not without a plugin which listens, and they are not kept.
     */
    public function testTheMessagesAreReadForThePluginsOnly(): void
    {
        $plugins = new ReflectionProperty(PluginHelper::class, 'plugins');
        $before  = $plugins->getValue();
        $plugins->setValue(null, []);
        $kept       = new ReflectionProperty(KunenaMessageHelper::class, '_instances');
        $dispatcher = Factory::getContainer()->get(DispatcherInterface::class);
        $kept->setValue(null, []);

        // A bare configuration and application (the messages read them).
        $instance = new ReflectionProperty(KunenaConfig::class, 'instance');
        $config   = $instance->getValue();
        $instance->setValue(null, (new ReflectionClass(KunenaConfig::class))->newInstanceWithoutConstructor());
        $application = Factory::$application;
        $stub        = $this->createStub(CMSApplicationInterface::class);
        $stub->method('getDispatcher')->willReturn($dispatcher);
        Factory::$application = $stub;

        try {
            KunenaMessageHelper::indexAgain([5, 9]);
            $this->assertSame([], array_keys($kept->getValue()), 'Nobody listens.');

            $told = [];
            $dispatcher->addListener('onKunenaAfterSave', static function ($event) use (&$told): void {
                $told[] = (int) $event->getArgument(1)->id;
            });
            $mine = KunenaMessageHelper::get(9);
            KunenaMessageHelper::indexAgain([5, 9]);

            $this->assertSame([5, 9], $told);
            $this->assertSame([9 => $mine], $kept->getValue());
        } finally {
            Factory::$application = $application;
            $instance->setValue(null, $config);
            KunenaMessageHelper::cleanup();
            $plugins->setValue(null, $before);
        }
    }

    /**
     * "example" by "Example" without the case: a post which has "Example" already was marked as edited by the administrator, with no other
     * text, and counted as changed.
     */
    public function testAMessageWhichIsRightAlreadyIsNotEdited(): void
    {
        DBTestHelper::markDirty('#__kunena_messages_history');
        $this->getDBDriver()->setQuery("UPDATE #__kunena_messages_text SET message = 'See www.Example.com for it' WHERE mesid = 5")->execute();
        $options = ['search' => 'example', 'replace' => 'Example'];

        $this->assertSame([9], array_column(KunenaFindReplace::findOnSite(KunenaFindReplace::options($options))['items'], 'id'));
        $this->assertSame(1, $this->apply($options)['changed']);
        $this->assertSame([5 => 0, 9 => 1], array_column(array_map(static fn ($row): array => array_map(intval(...), $row), $this->fetchAll('SELECT id, modified_by FROM #__kunena_messages ORDER BY id')), 'modified_by', 'id'));
    }

    /**
     * The messages are read 1000 at a time, and all of them are found.
     */
    public function testTheMessagesAfterTheFirstThousandAreFound(): void
    {
        $ids = range(101, 1105);
        $this->insertRows('#__kunena_messages', array_map(static fn ($id): array => ['id' => $id, 'parent' => 0, 'thread' => $id, 'catid' => 2, 'subject' => 'Links', 'time' => 1000], $ids));
        $this->insertRows('#__kunena_messages_text', array_map(static fn ($id): array => ['mesid' => $id, 'message' => 'example.com'], $ids));

        $this->assertSame(1007, KunenaFindReplace::findOnSite(KunenaFindReplace::options(['search' => 'example.com', 'replace' => 'example.org']))['total']);
    }

    /**
     * Run the tool, with a bare configuration of the forum (the message reads it).
     */
    private function apply(array $options): array
    {
        $editor         = (new ReflectionClass(KunenaUser::class))->newInstanceWithoutConstructor();
        $editor->userid = 1;

        // A bare configuration of the forum (the message reads it).
        $instance = new ReflectionProperty(KunenaConfig::class, 'instance');
        $config   = $instance->getValue();
        $instance->setValue(null, (new ReflectionClass(KunenaConfig::class))->newInstanceWithoutConstructor());
        $application          = Factory::$application;
        $stub                 = $this->createStub(CMSApplicationInterface::class);
        $stub->method('getDispatcher')->willReturn(new Dispatcher());
        Factory::$application = $stub;

        try {
            return KunenaFindReplace::applyOnSite(KunenaFindReplace::options($options), $editor);
        } finally {
            Factory::$application = $application;
            $instance->setValue(null, $config);
            KunenaMessageHelper::cleanup();
        }
    }

    /**
     * A message which cannot be saved (its subject becomes too long for its column) is counted, and the page tells it: it said how many
     * were changed only, and the text stayed in the others.
     */
    public function testTheMessagesWhichCannotBeSavedAreTold(): void
    {
        $this->getDBDriver()->setQuery("UPDATE #__kunena_messages SET subject = 'example.com'")->execute();

        // The strict mode of the database of a site: the tests run without it, and the database cuts the text by itself.
        $driver = $this->getDBDriver();
        $mode   = (string) $driver->setQuery('SELECT @@SESSION.sql_mode')->loadResult();
        $driver->setQuery("SET SESSION sql_mode = 'STRICT_TRANS_TABLES'")->execute();

        try {
            $result = $this->apply(['search' => 'example.com', 'replace' => str_repeat('x', 300), 'subjects' => 1]);
        } finally {
            $driver->setQuery('SET SESSION sql_mode = ' . $driver->quote($mode))->execute();
        }

        $this->assertSame([0, 2], [$result['changed'], $result['failed'] ?? 0]);
        $this->assertStringContainsString("Text::plural('COM_KUNENA_TOPIC_EDIT_N_FAILED', \$result['failed'])", Files::read('src/admin/src/Controller/Tools/ToolsPostsTrait.php'));
    }

    /**
     * A title which becomes longer than its column is cut: it was refused, and the topics after it kept their old title without a word.
     */
    public function testATitleWhichBecomesTooLongDoesNotStopTheOthers(): void
    {
        foreach ([5 => 'Links ' . str_repeat('x', 245), 9 => 'Links'] as $id => $title) {
            $this->insertRow('#__kunena_topics', ['id' => $id, 'category_id' => 2, 'subject' => $title, 'first_post_id' => $id, 'last_post_id' => $id]);
        }

        $this->apply(['search' => 'Links', 'replace' => 'Addresses here', 'subjects' => 1]);

        $this->assertSame(
            ['Addresses here ' . str_repeat('x', 240), 'Addresses here'],
            array_column($this->fetchAll('SELECT subject FROM #__kunena_topics ORDER BY id'), 'subject'),
        );
    }
}
