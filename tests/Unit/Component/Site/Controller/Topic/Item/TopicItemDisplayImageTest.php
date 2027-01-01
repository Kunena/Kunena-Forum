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

namespace Kunena\Tests\Unit\Component\Site\Controller\Topic\Item;

use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopic;
use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Forum\Site\Controller\Topic\Item\TopicItemDisplay;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The image in the head of the topic page (og:image, twitter:image and the JSON-LD block): the first [img] of the first message.
 * With "Show Images for Guests" off the message shows a guest a note in place of the image, and the head gave him its address.
 */
final class TopicItemDisplayImageTest extends UnitTestCase
{
    private const string IMAGE = 'https://192.0.2.1/photo.jpg';

    private const string FALLBACK = 'https://192.0.2.2/hero.png';

    protected function setUp(): void
    {
        $this->requireJoomla();
    }

    private function image(int $showImgForGuest, ?int $userid, string $message = 'Look [img]' . self::IMAGE . '[/img] here'): string
    {
        $controller = $this->createPartialMock(TopicItemDisplay::class, ['docImage']);
        $controller->expects($this->atMost(1))->method('docImage')->willReturn(self::FALLBACK);

        $controller->topic  = $this->bare(KunenaTopic::class, ['attachments' => 0, 'first_post_message' => $message]);
        $controller->config = $this->bare(KunenaConfig::class, ['config' => ['showImgForGuest' => $showImgForGuest]]);
        $controller->me     = $userid === null ? null : $this->bare(KunenaUser::class, ['userid' => $userid]);

        return $this->invoke($controller, 'topicImage');
    }

    public static function readers(): array
    {
        return [
            'a guest, the images are hidden for guests'   => [0, 0, self::FALLBACK],
            'no reader, the images are hidden for guests' => [0, null, self::FALLBACK],
            // The head of the page is read by the search engines and by the social sites as a guest: no image which a guest
            // does not see, also on the page of a user.
            'a user, the images are hidden for guests'    => [0, 42, self::FALLBACK],
            'a guest, the images are shown to guests'     => [1, 0, self::IMAGE],
            'a user, the images are shown to guests'      => [1, 42, self::IMAGE],
        ];
    }

    #[DataProvider('readers')]
    public function testTheImageOfTheMessageIsForWhoSeesItAsAGuest(int $showImgForGuest, ?int $userid, string $expected): void
    {
        $this->assertSame($expected, $this->image($showImgForGuest, $userid));
    }

    public function testNoOtherImageOfTheMessageIsGivenToAGuest(): void
    {
        $message = '[img size=200]' . self::IMAGE . '[/img] [IMG]https://192.0.2.1/second.jpg[/IMG]';

        $this->assertSame(self::FALLBACK, $this->image(0, 0, $message));
        $this->assertSame(self::FALLBACK, $this->image(0, 42, $message));
    }
}
