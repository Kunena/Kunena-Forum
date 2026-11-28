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

namespace Kunena\Tests\Integration\Libraries\Kunena\Tools;

use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use Joomla\DI\Container;
use Kunena\Forum\Libraries\Tools\KunenaFindReplace;
use Kunena\Tests\Integration\DBTestInterface;
use Kunena\Tests\Integration\DBTestTrait;
use Kunena\Tests\Integration\IntegrationTestCase;
use Kunena\Tests\Unit\Support\Files;

/**
 * Find and replace in batches: the next batch starts after the last message of the one before. A replacement which contains the
 * text ("example.com" by "www.example.com") still matches the messages which it changed, so each batch took the same messages
 * again (www.www.example.com) and never reached the others; a change of the case ("colour" by "Colour") did the same.
 */
class KunenaFindReplaceAfterTest extends IntegrationTestCase implements DBTestInterface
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
        $container->share('DatabaseDriver', static fn () => $driver);
        $container->share(DatabaseInterface::class, static fn () => $driver);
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

        $this->assertStringContainsString("'last' => \$batch ? (int) end(\$batch) : (int) \$options['after']", $tool);
        $this->assertStringContainsString("'&after=' . (int) \$result['last']", $controller);
        $this->assertStringContainsString('name="after" value="<?php echo (int) $options[\'after\'] ?>"', $form);
    }

    /**
     * The topics of the changed messages get the new text of their first and last post (the lists, the feeds and the topic page
     * read those copies, they kept the old text), and the subject of the first one, in those topics only: the subjects were
     * compared without the case and the accents, so "kunena" by "Kunena" did not reach the topic.
     */
    public function testTheTopicsOfTheChangedMessagesGetTheirNewTextAndSubject(): void
    {
        $tool = str_replace("\r\n", "\n", Files::read('src/libraries/kunena/src/Tools/KunenaFindReplace.php'));

        $this->assertStringContainsString('SET t.first_post_message = x.message WHERE t.id IN (', $tool);
        $this->assertStringContainsString('SET t.last_post_message = x.message WHERE t.id IN (', $tool);
        $this->assertStringContainsString('SET t.subject = m.subject WHERE t.id IN (', $tool);
        $this->assertStringNotContainsString('WHERE t.subject <> m.subject', $tool);
    }
}
