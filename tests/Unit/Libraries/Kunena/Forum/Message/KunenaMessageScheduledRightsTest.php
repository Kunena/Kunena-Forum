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

namespace Kunena\Tests\Unit\Libraries\Kunena\Forum\Message;

use Exception;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategory;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessage;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopic;
use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;
use ReflectionProperty;

/**
 * The author of a scheduled reply can correct or cancel it until it is published. The limits for published posts (within some
 * minutes, only the last post, only without replies) took that from him, for a reply which nobody had seen.
 */
final class KunenaMessageScheduledRightsTest extends UnitTestCase
{
    private mixed $language = null;

    protected function setUp(): void
    {
        $this->requireJoomla();
        $this->language    = Factory::$language;
        Factory::$language = $this->createStub(Language::class);
        Factory::$language->method('_')->willReturnArgument(0);
    }

    protected function tearDown(): void
    {
        Factory::$language = $this->language;
    }

    public static function limits(): array
    {
        $scheduled = ['hold' => 1, 'scheduled_time' => 4000000000, 'scheduled_review' => 0];
        $published = ['hold' => 0, 'scheduled_time' => 0, 'scheduled_review' => 0];
        $review    = ['scheduled_review' => 1] + $scheduled;
        $waiting   = ['hold' => 1] + $published;

        return [
            'edit, within some minutes'        => ['EditTime', ['userEdit' => 1, 'userEditTime' => 60], $scheduled, true],
            'edit, without replies'            => ['EditTime', ['userEdit' => 2], $scheduled, true],
            'edit, the last post'              => ['EditTime', ['userEdit' => 3], $scheduled, true],
            'edit, never'                      => ['EditTime', ['userEdit' => 0], $scheduled, false],
            'edit, the first post'             => ['EditTime', ['userEdit' => 4], $scheduled, false],
            'edit, published'                  => ['EditTime', ['userEdit' => 1, 'userEditTime' => 60], $published, false],
            'edit, published, not the last'    => ['EditTime', ['userEdit' => 3], $published, false],
            'edit, waits for a moderator'      => ['EditTime', ['userEdit' => 1, 'userEditTime' => 60], $review, false],
            'delete, without replies'          => ['Delete', ['userDeleteMessage' => '1'], $scheduled, true],
            'delete, the last post'            => ['Delete', ['userDeleteMessage' => '4'], $scheduled, true],
            'delete, never'                    => ['Delete', ['userDeleteMessage' => '0'], $scheduled, false],
            'delete, published, not the last'  => ['Delete', ['userDeleteMessage' => '4'], $published, false],
            // A reply which waits for a moderator is the last one as long as no later post is published (the last published one is 9).
            'edit, waits, the last'            => ['EditTime', ['userEdit' => 3], ['id' => 10] + $waiting, true],
            'edit, waits, a later post'        => ['EditTime', ['userEdit' => 3], $waiting, false],
            'edit, waits, the last, too late'  => ['EditTime', ['userEdit' => 3, 'userEditTime' => 60], ['id' => 10] + $waiting, false],
            'delete, waits, the last'          => ['Delete', ['userDeleteMessage' => '4'], ['id' => 10] + $waiting, true],
            'delete, waits, a later post'      => ['Delete', ['userDeleteMessage' => '4'], $waiting, false],
            'edit, deleted, after the last'    => ['EditTime', ['userEdit' => 3], ['id' => 10, 'hold' => 2] + $waiting, false],
        ];
    }

    #[DataProvider('limits')]
    public function testTheAuthorKeepsHisRightsUntilTheReplyIsPublished(string $right, array $settings, array $reply, bool $allowed): void
    {
        $topic = $this->createStub(KunenaTopic::class);
        $topic->method('getReplies')->willReturn(3);
        $topic->first_post_id = 1;
        $topic->last_post_id  = 9;

        $author = $this->createStub(KunenaUser::class);
        $author->method('isModerator')->willReturn(false);

        $config  = self::bare(KunenaConfig::class, ['config' => $settings + ['userEdit' => 1, 'userEditTime' => 0, 'userEditTimeGrace' => 0]]);
        $message = $this->getStubBuilder(KunenaMessage::class)->disableOriginalConstructor()->onlyMethods(['getTopic', 'getCategory'])->getStub();
        $message->method('getTopic')->willReturn($topic);
        $message->method('getCategory')->willReturn($this->createStub(KunenaCategory::class));

        foreach ($reply + ['id' => 5, 'userid' => 42, 'time' => 1000, 'modified_time' => 0, 'modified_by' => 0] as $name => $value) {
            $message->{$name} = $value;
        }

        (new ReflectionProperty(KunenaMessage::class, '_config'))->setValue($message, $config);

        $answer = (new ReflectionMethod(KunenaMessage::class, 'authorise' . $right))->invoke($message, $author);

        $this->assertSame($allowed, !$answer instanceof Exception);
    }
}
