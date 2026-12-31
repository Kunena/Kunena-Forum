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

namespace Kunena\Tests\Unit\Access;

use Joomla\CMS\Factory;
use Kunena\Forum\Libraries\Access\KunenaAccess;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\User\KunenaUser;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * A category which is unpublished, or which is in an unpublished section or category, is open for nobody but its moderators: only the category
 * itself was looked at, so the forums of an unpublished section stayed open by their addresses, in the lists and in the search.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class UnpublishedSectionTest extends TestCase
{
    /**
     * Two sections with a forum and a subforum each.
     *
     * @param   int[]   $unpublished  The categories which are not published.
     * @param   object  $plugin       The access plugin.
     * @param   int     $moderator    The category which the member 5 moderates.
     *
     * @return  int[]
     */
    private function allowed(array $unpublished, object $plugin, int $moderator = 0): array
    {
        \defined('_JEXEC') || \define('_JEXEC', 1);

        require_once __DIR__ . '/fixtures/section_stubs.php';
        require_once __DIR__ . '/../../../src/libraries/kunena/src/Access/KunenaAccess.php';

        foreach ([1 => 0, 2 => 1, 3 => 2, 11 => 0, 12 => 11, 13 => 12] as $id => $parent) {
            KunenaCategoryHelper::$categories[$id] = (object) ['id' => $id, 'parentid' => $parent, 'published' => \in_array($id, $unpublished) ? 0 : 1];
        }

        // isAdmin() asks whether this is the backend.
        Factory::$application = new class () {
            public function isClient(string $name): bool
            {
                return $name === 'site';
            }
        };

        $class  = new ReflectionClass(KunenaAccess::class);
        $access = $class->newInstanceWithoutConstructor();

        foreach (['accesstypes' => ['all' => [$plugin]], 'moderatorsByUserid' => [5 => [$moderator => 1]], 'adminsByUserid' => []] as $name => $value) {
            $class->getProperty($name)->setValue($access, $value);
        }

        $ids = array_values($access->getAllowedCategories(new KunenaUser($moderator ? 5 : 0)));
        sort($ids);

        return $ids;
    }

    /** A plugin which opens every category it is asked for, as the one of Joomla for a public category. */
    private function asked(): object
    {
        return new class () {
            public function authoriseCategories($userid, array &$categories): array
            {
                return array_combine(array_keys($categories), array_keys($categories));
            }
        };
    }

    public function testEverythingPublishedIsOpen(): void
    {
        $this->assertSame([1, 2, 3, 11, 12, 13], $this->allowed([], $this->asked()));
    }

    public function testAnUnpublishedSectionClosesTheForumsInIt(): void
    {
        $this->assertSame([11, 12, 13], $this->allowed([1], $this->asked()));
    }

    public function testAnUnpublishedForumClosesItsSubforums(): void
    {
        $this->assertSame([1, 11, 12, 13], $this->allowed([2], $this->asked()));
    }

    public function testAPluginWhichReadsTheDatabaseOpensNoneOfThem(): void
    {
        $all = new class () {
            public function authoriseCategories($userid, array &$categories): array
            {
                return [1 => 1, 2 => 1, 3 => 1, 11 => 1, 12 => 1, 13 => 1];
            }
        };

        $this->assertSame([11, 12, 13], $this->allowed([1], $all));
    }

    public function testTheModeratorOfAForumKeepsIt(): void
    {
        $this->assertSame([2, 11, 12, 13], $this->allowed([1], $this->asked(), 2));
    }
}
