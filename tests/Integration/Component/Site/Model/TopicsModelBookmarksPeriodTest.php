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
use Kunena\Forum\Site\Controllers\TopicController;
use Kunena\Forum\Site\Model\TopicsModel;
use Kunena\Tests\Integration\Component\ControllerTestCase;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * "My bookmarks" opened with the period of the lists (a month): the bookmarks of older posts were not in it.
 */
final class TopicsModelBookmarksPeriodTest extends ControllerTestCase
{
    protected function controller(): string
    {
        return TopicController::class;
    }

    #[TestWith(['bookmarks', -2, -1])]
    #[TestWith(['bookmarks', 24, -1])]
    #[TestWith(['recent', -2, 720])]
    #[TestWith(['recent', 24, 24])]
    public function testThePeriodOfTheList(string $mode, int $ownPeriod, int $expected): void
    {
        $this->user(10, ['userListtime' => $ownPeriod]);
        $this->setting(['showListTime' => 720, 'messagesPerPage' => 6, 'threadsPerPage' => 20, 'latestCategory' => [0], 'latestCategoryIn' => 1]);

        $document = $this->createStub(Document::class);
        $document->method('getType')->willReturn('html');
        // A refused task: the application of a request.
        $this->runTask('post', 10, [], 'wrong', 'site');
        $app = Factory::getApplication();
        $app->method('getDocument')->willReturn($document);
        $app->method('getMenu')->willReturn($this->createStub(AbstractMenu::class));
        $app->method('getUserStateFromRequest')->willReturnCallback(static fn ($key, $request, $default = null) => $default);

        $model = new TopicsModel(['ignore_request' => false]);
        $model->initialize(['layout' => 'posts', 'mode' => $mode]);

        $this->assertSame($expected, $model->getState('list.time'));
    }
}
