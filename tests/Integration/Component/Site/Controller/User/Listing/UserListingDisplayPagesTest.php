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

namespace Kunena\Tests\Integration\Component\Site\Controller\User\Listing;

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Menu\SiteMenu;
use Joomla\CMS\User\User;
use Joomla\Input\Input;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Forum\Site\Controller\User\Listing\UserListingDisplay;
use Kunena\Tests\Integration\LibraryTestCase;
use ReflectionClass;

/**
 * The pages of the list of the members, ordered by a number which many members share (no karma, no posts): each member is on one
 * page. The order had nothing after that number, so the database chose: members came back on a next page, and others were on none.
 */
final class UserListingDisplayPagesTest extends LibraryTestCase
{
    private const int MEMBERS = 40;

    private const int LIMIT = 5;

    protected array $settings = [
        'userlistAllowed'       => 1, 'superAdminUserlist' => 0, 'sefRedirect' => 0, 'userlistRows' => self::LIMIT, 'userlistCountUsers' => 0,
        'userlistSearchFromStart' => 0, 'userlistJoinDate' => 1, 'userlistLastVisitDate' => 1, 'userlistPosts' => 1, 'userlistKarma' => 1,
        'userlistUserHits'      => 1, 'userlistEmail' => 0, 'showKarma' => 1, 'username' => 1, 'displayNameChoice' => 0,
    ];

    private function page(int $start, string $ordering): array
    {
        $values      = ['limit' => self::LIMIT, 'limitstart' => $start, 'filter_order' => $ordering, 'filter_order_Dir' => 'desc'];
        $input       = new Input($values);
        $application = $this->createStub(CMSApplication::class);
        $application->method('getInput')->willReturn($input);
        $application->method('getIdentity')->willReturn(new User());
        $application->method('getLanguage')->willReturn(Factory::$language);
        $application->method('getMenu')->willReturn($this->createStub(SiteMenu::class));
        $application->method('getDispatcher')->willReturn(Factory::getApplication()->getDispatcher());
        $application->method('getUserStateFromRequest')->willReturnCallback(static fn ($key, $request, $default = null) => $values[$request] ?? $default);
        Factory::$application = $application;

        $class   = new ReflectionClass(UserListingDisplay::class);
        $display = $class->newInstanceWithoutConstructor();

        foreach (['app' => $application, 'input' => $input, 'options' => new Registry(), 'config' => KunenaConfig::getInstance()] as $name => $value) {
            $class->getProperty($name)->setValue($display, $value);
        }

        $class->getMethod('before')->invoke($display);

        return array_values(array_map(static fn ($user): int => (int) $user->userid, $class->getProperty('users')->getValue($display)));
    }

    public function testEachMemberIsOnOnePage(): void
    {
        // The later members first, so the order of the rows is not the one of the ids.
        for ($id = self::MEMBERS; $id >= 1; $id--) {
            $this->user($id, ['karma' => $id === 7 ? 3 : 0]);
        }

        $listed = [];

        for ($start = 0; $start < self::MEMBERS; $start += self::LIMIT) {
            array_push($listed, ...$this->page($start, 'karma'));
        }

        $this->assertSame(7, $listed[0]);
        sort($listed);
        $this->assertSame(range(1, self::MEMBERS), $listed);
        $this->assertCount(self::MEMBERS, KunenaUserHelper::loadUsers($listed));
    }

    /**
     * A member without a row in the forum (an imported account) has karma 0, which is more than -5.
     */
    public function testAMemberWithoutAForumRowHasZero(): void
    {
        foreach ([1 => 3, 2 => -5, 3 => 0] as $id => $karma) {
            $this->user($id, ['karma' => $karma]);
        }

        $this->getDBDriver()->setQuery('DELETE FROM #__kunena_users WHERE userid = 3')->execute();

        $this->assertSame([1, 3, 2], $this->page(0, 'karma'));
    }
}
