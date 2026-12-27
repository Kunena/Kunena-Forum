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

namespace Kunena\Tests\Unit\Libraries\Kunena\Template;

use Joomla\CMS\Uri\Uri;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategory;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopic;
use Kunena\Forum\Libraries\Template\KunenaTemplate;
use Kunena\Tests\Unit\UnitTestCase;
use ReflectionProperty;

/**
 * A category keeps the name of its set of topic icons when the folder of the set is deleted: its topics have the icons of the
 * default set. With the images as icons the address was still in the deleted folder, so every topic had a broken image.
 */
class KunenaTemplateDeletedIconSetTest extends UnitTestCase
{
    private mixed $root = null;

    protected function setUp(): void
    {
        $this->requireJoomla();

        if (!is_file(JPATH_ROOT . '/media/kunena/topic_icons/default/topicicons.xml')) {
            $this->markTestSkipped('The site of KUNENA_TEST_JOOMLA has no topic icons of Kunena.');
        }

        $this->root = (new ReflectionProperty(Uri::class, 'root'))->getValue();
        (new ReflectionProperty(Uri::class, 'root'))->setValue(null, ['prefix' => 'https://forum.test', 'path' => '']);
    }

    protected function tearDown(): void
    {
        if ($this->root !== null) {
            (new ReflectionProperty(Uri::class, 'root'))->setValue(null, $this->root);
        }
    }

    public function testTheImageIsOneOfTheDefaultSet(): void
    {
        $category = $this->createStub(KunenaCategory::class);
        (new ReflectionProperty(KunenaCategory::class, 'iconset'))->setValue($category, 'a-deleted-set');
        $topic = $this->createStub(KunenaTopic::class);
        $topic->method('getCategory')->willReturn($category);

        foreach (['moved_id' => 0, 'hold' => 0, 'ordering' => 0, 'locked' => 0, 'icon_id' => 0] as $name => $value) {
            $topic->$name = $value;
        }

        $template = self::bare(KunenaTemplate::class, [
            'params' => new Registry(['topicicontype' => 'image']),
            'config' => self::bare(KunenaConfig::class, ['config' => ['topicIcons' => 1]]),
        ]);

        $this->assertMatchesRegularExpression('#src="https://forum\.test/media/kunena/topic_icons/default/[^"]+"#', $template->getTopicIcon($topic));
    }
}
