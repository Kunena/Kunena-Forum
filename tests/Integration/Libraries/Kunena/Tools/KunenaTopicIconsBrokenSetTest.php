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

use Kunena\Forum\Libraries\Tools\KunenaTopicIcons;
use Kunena\Tests\Integration\LibraryTestCase;

/**
 * The tool "Topic icons" with an icon set whose topicicons.xml has a mistake: all icons were unknown, and "Give them the default icon" reset every topic.
 */
final class KunenaTopicIconsBrokenSetTest extends LibraryTestCase
{
    private string $folder = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->folder = JPATH_ROOT . '/' . KunenaTopicIcons::SETS . '/test-' . bin2hex(random_bytes(4));
        mkdir($this->folder, 0755, true);
    }

    protected function tearDown(): void
    {
        if ($this->folder !== '') {
            unlink($this->folder . '/topicicons.xml');
            rmdir($this->folder);
        }

        parent::tearDown();
    }

    public function testTheTopicsOfASetWhichCannotBeReadKeepTheirIcons(): void
    {
        $this->insertRow('#__kunena_categories', ['id' => 80, 'parentid' => 0, 'name' => 'C', 'alias' => 'c', 'published' => 1, 'accesstype' => 'joomla.level', 'access' => 1, 'params' => '{}', 'iconset' => basename($this->folder)]);
        $this->insertRow('#__kunena_topics', ['id' => 1, 'category_id' => 80, 'subject' => 'T', 'icon_id' => 3]);

        file_put_contents($this->folder . '/topicicons.xml', '<kunena-topicicons><icons type="user"><icon id="3" name="a" published="1">');
        $this->assertSame(0, KunenaTopicIcons::resetUnknownOnSite());
        $this->assertSame(3, (int) $this->fetchAll('SELECT icon_id FROM #__kunena_topics WHERE id = 1')[0]['icon_id']);

        // The set repaired, without that icon.
        file_put_contents($this->folder . '/topicicons.xml', '<kunena-topicicons><icons type="user"><icon id="1" name="a" published="1"/></icons></kunena-topicicons>');
        $this->assertSame(1, KunenaTopicIcons::resetUnknownOnSite());
    }
}
