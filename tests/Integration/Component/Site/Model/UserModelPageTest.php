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

namespace Kunena\Tests\Integration\Component\Site\Model;

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Menu\AbstractMenu;
use Joomla\Event\Dispatcher;
use Joomla\Input\Input;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Forum\Site\Model\UserModel;
use Kunena\Tests\Integration\LibraryTestCase;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * The page of the list of the members is the one of the address: the link to the first page has no number, and opened the page on which
 * the visitor was before.
 */
final class UserModelPageTest extends LibraryTestCase
{
    protected array $settings = [
        'userlistRows' => 30, 'userlistJoinDate' => 1, 'userlistLastVisitDate' => 1, 'userlistPosts' => 1, 'userlistKarma' => 1,
        'userlistUserHits' => 1, 'userlistEmail' => 0, 'showKarma' => 1, 'username' => 1,
    ];

    #[TestWith([[], 0])]
    #[TestWith([['limitstart' => '20'], 20])]
    #[TestWith([['limitstart' => '25'], 20])]
    #[TestWith([['limitstart' => '-20'], 0])]
    #[TestWith([['search' => 'jan'], 0])]
    public function testThePageIsTheOneOfTheAddress(array $request, int $start): void
    {
        $this->user(50);
        $this->replace(KunenaUserHelper::class, '_me', KunenaUserHelper::get(50));

        $application = $this->createStub(CMSApplication::class);
        $application->method('isClient')->willReturnCallback(static fn ($name): bool => $name === 'site');
        $application->method('getDispatcher')->willReturn(new Dispatcher());
        $application->method('getMenu')->willReturn($this->createStub(AbstractMenu::class));
        $application->method('getInput')->willReturn(new Input($request));
        // The visitor was on the third page of ten members.
        $application->method('getUserStateFromRequest')->willReturnCallback(
            static fn ($key, $name, $default = null) => $request[$name] ?? ['limitstart' => 20, 'limit' => 10][$name] ?? $default,
        );
        Factory::$application = $application;

        $model = new UserModel(['base_path' => JPATH_ROOT]);

        $this->assertSame($start, (int) $model->getState('list.start'));
    }
}
