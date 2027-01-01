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

use Joomla\CMS\Document\Document;
use Joomla\CMS\Factory;
use Joomla\CMS\Menu\AbstractMenu;
use Kunena\Forum\Libraries\Exception\KunenaExceptionAuthorise;
use Kunena\Forum\Site\Controllers\TopicController;
use Kunena\Forum\Site\Model\TopicsModel;
use Kunena\Tests\Integration\Component\ControllerTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The lists of the posts and of the topics of one member are the tabs of the profile: "Allow Guests to see User Profiles" counts for them.
 */
final class TopicsModelGuestProfileTest extends ControllerTestCase
{
    private const int MEMBER = 20;

    private const int READER = 30;

    protected function controller(): string
    {
        return TopicController::class;
    }

    public static function readers(): array
    {
        return [
            'a guest, no public profiles'      => [0, 0, self::MEMBER, 0, null],
            'a guest, public profiles'         => [0, 1, self::MEMBER, 0, self::MEMBER],
            'a member'                         => [self::READER, 0, self::MEMBER, 0, self::MEMBER],
            'a guest, the posts of everybody'  => [0, 0, 0, 0, 0],
            'a guest, the user of a menu item' => [0, 0, self::MEMBER, self::MEMBER, self::MEMBER],
        ];
    }

    #[DataProvider('readers')]
    public function testTheListOfAMember(int $reader, int $public, int $userid, int $menuUser, ?int $expected): void
    {
        $this->setting(['pubProfile' => $public]);
        array_map($this->user(...), [self::MEMBER, self::READER]);
        // A refused task: the application of a request.
        $this->runTask('post', $reader, [], 'wrong', 'site');

        $document = $this->createStub(Document::class);
        $document->method('getType')->willReturn('html');
        $menu = $this->createStub(AbstractMenu::class);
        $menu->method('getActive')->willReturn((object) ['id' => 5, 'query' => $menuUser ? ['userid' => $menuUser] : []]);
        $app = Factory::getApplication();
        $app->method('getDocument')->willReturn($document);
        $app->method('getMenu')->willReturn($menu);
        $app->method('getUserStateFromRequest')->willReturnCallback(static fn ($key, $request, $default = null) => $default);

        $model = new TopicsModel(['ignore_request' => false]);
        $app->getInput()->set('layout', 'posts');
        $app->getInput()->set('userid', $userid);
        $model->initialize([], false);

        if ($expected === null) {
            $this->expectException(KunenaExceptionAuthorise::class);
        }

        $this->assertSame($expected, (int) $model->getState('user'));
    }
}
