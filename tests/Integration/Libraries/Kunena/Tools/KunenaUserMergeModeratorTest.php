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

use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Factory;
use Kunena\Forum\Libraries\Access\KunenaAccess;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Tools\KunenaUserMerge;
use Kunena\Tests\Integration\LibraryTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\Stub;
use ReflectionProperty;

/**
 * "Merge users" gives the role of a moderator to the other account, but its profile still said that it is no moderator: the next save of
 * that user in the backend took the role away.
 */
final class KunenaUserMergeModeratorTest extends LibraryTestCase
{
    private const int FROM = 101;

    private const int INTO = 102;

    public static function rows(): array
    {
        return ['only the role of the merged account' => [false], 'a subscription of the other account too' => [true]];
    }

    #[DataProvider('rows')]
    public function testTheProfileFollowsTheRole(bool $both): void
    {
        Factory::getContainer()->share(CacheControllerFactoryInterface::class, fn (): Stub => $this->createStub(CacheControllerFactoryInterface::class));
        $this->insertRow('#__kunena_categories', ['id' => 1, 'parentid' => 0, 'name' => 'Section', 'alias' => 'section', 'published' => 1, 'accesstype' => 'joomla.group', 'params' => '{}']);
        $this->insertRow('#__kunena_categories', ['id' => 2, 'parentid' => 1, 'name' => 'Category', 'alias' => 'category', 'published' => 1, 'accesstype' => 'joomla.group', 'params' => '{}']);
        $this->replace(KunenaCategoryHelper::class, '_instances', []);
        KunenaCategoryHelper::initialize();
        $this->user(self::FROM, ['moderator' => 1]);
        $this->user(self::INTO, ['moderator' => 0]);
        $this->insertRow('#__kunena_user_categories', ['user_id' => self::FROM, 'category_id' => 2, 'role' => 1, 'params' => '']);

        if ($both) {
            $this->insertRow('#__kunena_user_categories', ['user_id' => self::INTO, 'category_id' => 2, 'subscribed' => 1, 'params' => '']);
        }

        $access = new KunenaAccess();
        (new ReflectionProperty(KunenaAccess::class, 'accesstypes'))->setValue($access, ['all' => []]);
        $this->replace(KunenaAccess::class, 'instance', $access);

        KunenaUserMerge::merge(self::FROM, self::INTO);

        $this->assertEquals([['user_id' => self::INTO, 'role' => 1]], $this->fetchAll('SELECT user_id, role FROM #__kunena_user_categories'));
        $this->assertEquals(
            [['userid' => self::FROM, 'moderator' => 0], ['userid' => self::INTO, 'moderator' => 1]],
            $this->fetchAll('SELECT userid, moderator FROM #__kunena_users WHERE userid > 100 ORDER BY userid'),
        );
    }
}
