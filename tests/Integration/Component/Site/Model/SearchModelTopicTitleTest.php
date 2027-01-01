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
use Kunena\Forum\Site\Model\SearchModel;
use Kunena\Tests\Integration\Component\ControllerTestCase;

/**
 * What the search of the forum finds: a topic by the title which the lists show, not only by the subjects of its posts.
 */
final class SearchModelTopicTitleTest extends ControllerTestCase
{
    private const int MODERATOR = 10;

    private const int MEMBER = 20;

    protected function controller(): string
    {
        return TopicController::class;
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->user(self::MODERATOR);
        $this->user(self::MEMBER);
        $this->insertRow('#__kunena_user_categories', ['user_id' => self::MODERATOR, 'category_id' => self::CATEGORY, 'role' => 1, 'params' => '']);

        // The topic 1 was renamed by a moderator; its post 3 waits for approval.
        foreach ([1 => ['Printer jams', [1, 2, 3]], 2 => ['Topic', [4]]] as $id => [$subject, $posts]) {
            $this->insertRow('#__kunena_topics', [
                'id'            => $id, 'category_id' => self::CATEGORY, 'subject' => $subject, 'hold' => 0, 'posts' => 2, 'language' => '*',
                'first_post_id' => $posts[0], 'first_post_time' => 1000 + $posts[0], 'last_post_id' => 2, 'last_post_time' => 1002,
            ]);

            foreach ($posts as $post) {
                $this->insertRow('#__kunena_messages', [
                    'id'   => $post, 'parent' => 0, 'thread' => $id, 'catid' => self::CATEGORY, 'userid' => self::MEMBER, 'name' => 'Name', 'subject' => 'Topic',
                    'time' => 1000 + $post, 'hold' => $post === 3 ? 1 : 0, 'ip' => '',
                ]);
                $this->insertRow('#__kunena_messages_text', ['mesid' => $post, 'message' => "Message $post"]);
            }
        }
    }

    /**
     * @param   array<string, int>  $request
     *
     * @return  int[]  The ids of the posts which the user finds.
     */
    private function search(int $userid, string $query, array $request = []): array
    {
        // The application, the user and the input of a request: the model reads what is searched there.
        $request += ['query' => $query, 'searchdate' => 'all', 'order' => 'inc'];
        $this->runTask('post', $userid, $request, 'wrong', 'site');
        $document = $this->createStub(Document::class);
        $document->method('getType')->willReturn('html');
        $application = Factory::getApplication();
        $application->method('getDocument')->willReturn($document);
        $application->method('getMenu')->willReturn($this->createStub(AbstractMenu::class));

        $model = new SearchModel(['ignore_request' => false]);
        $model->initialize($request);

        return array_map(static fn ($message): int => (int) $message->id, array_values($model->getResults() ?: []));
    }

    public function testARenamedTopicIsFoundByItsTitle(): void
    {
        $this->assertSame([1], $this->search(self::MEMBER, 'Printer', ['titleonly' => 1]));
        $this->assertSame([1], $this->search(self::MEMBER, 'Printer'));
        $this->assertSame([2, 4], $this->search(self::MEMBER, 'Message -Printer'));
    }
    public function testAMinusBeforeOneLetterLeavesNothingOut(): void
    {
        $this->assertSame([1, 2, 4], $this->search(self::MEMBER, 'Message x'));
        $this->assertSame([1, 2, 4], $this->search(self::MEMBER, 'Message -a'));
    }
    public function testAScheduledReplyDoesNotWaitForApproval(): void
    {
        $this->assertSame([3], $this->search(self::MODERATOR, 'Message', ['show' => 1]));

        $this->getDBDriver()->setQuery('UPDATE #__kunena_messages SET scheduled_time = ' . (time() + 90000) . ' WHERE id = 3')->execute();
        $this->assertSame([], $this->search(self::MODERATOR, 'Message', ['show' => 1]));
    }
}
