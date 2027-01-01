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
final class KunenaTemplateDeletedIconSetTest extends UnitTestCase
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
            $topic->{$name} = $value;
        }

        $template = self::bare(KunenaTemplate::class, [
            'params' => new Registry(['topicicontype' => 'image']),
            'config' => self::bare(KunenaConfig::class, ['config' => ['topicIcons' => 1]]),
        ]);

        $this->assertMatchesRegularExpression('#src="https://forum\.test/media/kunena/topic_icons/default/[^"]+"#', $template->getTopicIcon($topic));
    }

    /**
     * The list of the icons, which the moderators get also without the option "Topic icons": its images had no folder of the set, and the
     * list is kept, so the forms had broken images after the option was on again.
     */
    public function testTheListHasTheImagesOfTheSetWithoutTheOption(): void
    {
        \defined('KPATH_SITE') || \define('KPATH_SITE', \dirname(__DIR__, 5) . '/src/site');
        $cache = new class () {
            public array $kept = [];

            public function get(string $id): mixed
            {
                return $this->kept[$id] ?? false;
            }

            public function store(mixed $data, string $id): void
            {
                $this->kept[$id] = $data;
            }
        };
        $property = new ReflectionProperty(KunenaTemplate::class, 'persistentTemplateCache');
        $saved    = $property->getValue();
        $property->setValue(null, $cache);

        try {
            foreach ([0, 1] as $option) {
                $template = self::bare(KunenaTemplate::class, [
                    'params'          => new Registry(['topicicontype' => 'image']),
                    'config'          => self::bare(KunenaConfig::class, ['config' => ['topicIcons' => $option]]),
                    'categoryIconset' => '/default',
                    'pathTypes'       => ['topicIcons' => 'images/topicicons'],
                ]);

                foreach ($template->getTopicIcons(true) as $icon) {
                    $this->assertStringStartsWith('media/kunena/topic_icons/default/', $icon->relpath);
                }
            }
        } finally {
            $property->setValue(null, $saved);
        }

        $this->assertCount(1, $cache->kept);
    }
}
