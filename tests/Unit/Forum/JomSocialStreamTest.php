<?php

/**
 * Kunena Component
 *
 * JomSocial keeps a copy of the posts in its activity stream, with the text and the access of the time of the post. A post which was
 * deleted, waited for approval again, was edited or was moved into a closed category stayed there for everybody.
 *
 * @package         Kunena.Tests
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Tests\Unit\Forum;

use Kunena\Forum\Plugin\Kunena\Community\KunenaActivityCommunity;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategory;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopic;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class JomSocialStreamTest extends TestCase
{
    protected function setUp(): void
    {
        \defined('_JEXEC') || \define('_JEXEC', 1);

        require_once __DIR__ . '/fixtures/jomsocial_stubs.php';
        require_once __DIR__ . '/../../../src/plugins/plg_kunena_community/KunenaActivityCommunity.php';

        \CActivityStream::$removed = [];
    }

    private function removed(string $event, ...$arguments): array
    {
        \CActivityStream::$removed = [];
        $activity = (new \ReflectionClass(KunenaActivityCommunity::class))->newInstanceWithoutConstructor();
        $activity->$event(...$arguments);

        return \CActivityStream::$removed;
    }

    public function testADeletedOrEditedPostLeavesTheStream(): void
    {
        $first = (object) ['id' => 11, 'thread' => 7, 'parent' => 0];
        $reply = (object) ['id' => 12, 'thread' => 7, 'parent' => 11];

        foreach (['onAfterDelete', 'onAfterEdit'] as $event) {
            $this->assertSame([['kunena.thread.post', 7], ['kunena.thread.reply', 7]], $this->removed($event, $first));
            $this->assertSame([['kunena.thread.reply', 7]], $this->removed($event, $reply));
        }
    }

    public function testADeletedTopicTakesItsRepliesWithIt(): void
    {
        $this->assertSame([['kunena.thread.post', 7], ['kunena.thread.reply', 7]], $this->removed('onAfterDeleteTopic', (object) ['id' => 7]));
    }

    public static function moves(): array
    {
        return [
            'public to public'         => [1, 1, 7, false],
            'public to registered'     => [1, 2, 7, true],
            'public to closed'         => [1, 3, 7, true],
            'registered to registered' => [2, 2, 7, false],
            'registered to public'     => [2, 1, 7, false],
            'closed to registered'     => [3, 2, 7, true],
            'to another topic'         => [1, 1, 8, true],
        ];
    }

    /**
     * @dataProvider moves
     */
    #[DataProvider('moves')]
    public function testAMovedTopic(int $from, int $to, int $target, bool $leaves): void
    {
        $removed = $this->removed('onAfterMove', new KunenaTopic(7, $from), new KunenaCategory($from), new KunenaTopic($target, $to));

        $this->assertSame($leaves ? [['kunena.thread.post', 7], ['kunena.thread.reply', 7]] : [], $removed);
    }
}
