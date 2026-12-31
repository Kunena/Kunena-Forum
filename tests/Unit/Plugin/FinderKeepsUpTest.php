<?php

/**
 * Kunena Tests
 *
 * @package        Kunena.UnitTest
 *
 * @copyright      Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license        https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link           https://www.kunena.org
 **/

namespace Kunena\Tests\Unit\Plugin;

use Joomla\CMS\Event\Model\AfterDeleteEvent;
use Joomla\CMS\Event\Model\BeforeDeleteEvent;
use Kunena\Forum\Libraries\Event\KunenaAfterDeleteEvent;
use Kunena\Forum\Libraries\Event\KunenaBeforeDeleteEvent;
use Kunena\Forum\Libraries\Tables\TableKunenaCategories;
use Kunena\Forum\Plugin\Finder\Kunena\Extension\Kunena;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;

/**
 * Smart Search follows the forum: a post which is deleted, moved or hidden leaves the results.
 */
class FinderKeepsUpTest extends UnitTestCase
{
    private const FINDER = 'src/plugins/plg_finder_kunena/src/Extension/Kunena.php';

    public function testTheRelayPluginIsLoaded(): void
    {
        // Joomla loads a plugin by its service provider; without one it looked for the file of a plugin of Joomla 3 and loaded nothing.
        $provider = Files::read('src/plugins/plg_kunena_finder/services/provider.php');

        $this->assertStringContainsString('use Kunena\\Forum\\Plugin\\Kunena\\Finder\\Extension\\Finder;', $provider);
        $this->assertStringContainsString('namespace Kunena\\Forum\\Plugin\\Kunena\\Finder\\Extension;', Files::read('src/plugins/plg_kunena_finder/src/Extension/Finder.php'));
        $this->assertStringContainsString('<folder>services</folder>', Files::read('src/plugins/plg_kunena_finder/finder.xml'));
    }

    public function testTheRelayPluginGetsTheDeleteEvents(): void
    {
        $this->requireJoomla();

        // Its listeners are typed for the events of the models of Joomla: another class was a TypeError with every delete.
        $this->assertTrue(is_a(KunenaBeforeDeleteEvent::class, BeforeDeleteEvent::class, true));
        $this->assertTrue(is_a(KunenaAfterDeleteEvent::class, AfterDeleteEvent::class, true));
    }

    private static function category(array $values): TableKunenaCategories
    {
        $table = (new ReflectionClass(TableKunenaCategories::class))->newInstanceWithoutConstructor();

        foreach ($values + ['accesstype' => 'joomla.group', 'access' => 1, 'pubAccess' => 2, 'pubRecurse' => 1, 'adminAccess' => 0, 'adminRecurse' => 1, 'published' => 1, 'parentid' => 1] as $name => $value) {
            $table->{$name} = $value;
        }

        return $table;
    }

    public static function changes(): array
    {
        return [
            'unpublished'                     => [['published' => 0]],
            'another section'                 => [['parentid' => 9]],
            'the group'                       => [['pubAccess' => 8]],
            'the subgroups'                   => [['pubRecurse' => 0]],
            'the second group'                => [['adminAccess' => 6]],
            'the type of the access'          => [['accesstype' => 'joomla.level']],
        ];
    }

    #[DataProvider('changes')]
    public function testAChangeOfTheCategoryIsSeen(array $change): void
    {
        $this->requireJoomla();
        require_once Files::path(self::FINDER);

        $plugin = (new ReflectionClass(Kunena::class))->newInstanceWithoutConstructor();
        $before = $this->invoke($plugin, 'categoryIndexState', self::category([]));

        // The form sends text, the database gives numbers.
        $this->assertSame($before, $this->invoke($plugin, 'categoryIndexState', self::category(['published' => '1'])));
        $this->assertNotSame($before, $this->invoke($plugin, 'categoryIndexState', self::category($change)));
    }

    public function testTheForumsOfAnUnpublishedSectionAreNotFound(): void
    {
        $this->requireJoomla();
        require_once Files::path(self::FINDER);

        $category = static fn (int $published, ?object $parent) => new class ($published, $parent) {
            public function __construct(public int $published, private ?object $parent)
            {
            }

            public function exists(): bool
            {
                return $this->published >= 0;
            }

            public function getParent(): object
            {
                return $this->parent ?? new self(-1, null);
            }
        };
        $visible = static fn (object $forum) => self::invoke(Kunena::class, 'isCategoryVisible', $forum);

        $this->assertTrue($visible($category(1, $category(1, null))));
        $this->assertFalse($visible($category(0, $category(1, null))));
        $this->assertFalse($visible($category(1, $category(0, null))));
        $this->assertFalse($visible($category(1, $category(1, $category(0, null)))));
    }

    public function testTheKeyAndTheStateOfAnItem(): void
    {
        $source = Files::read(self::FINDER);

        // remove() of the adapter looks for this url, and the search shows the items by their state only.
        $this->assertStringContainsString('$item->url   = $this->getUrl($message->id, $this->extension, $this->layout);', $source);
        $this->assertMatchesRegularExpression('/\$item->state\s+= .*\$message->hold == 0/', $source);

        // The id of an entry of Smart Search is no id of a message.
        $this->assertStringNotContainsString('$table->link_id', $source);
    }

    public function testThePruneAndTheSplitTellTheSearch(): void
    {
        $this->assertSame(2, substr_count(Files::read('src/libraries/kunena/src/Forum/Topic/KunenaTopicHelper.php'), 'self::unindexTopics((string) $idlist);'));
        $this->assertStringContainsString("new KunenaAfterSaveEvent('onKunenaAfterSave', ['com_kunena.message'", Files::read('src/libraries/kunena/src/Forum/Topic/KunenaTopic.php'));
    }
}
