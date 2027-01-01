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

use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessage;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopic;
use Kunena\Tests\Unit\Support\AuthoriseWithoutIdTrait;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * A user without an id is a guest for a message (issue #10610).
 */
final class KunenaMessageAuthoriseWithoutIdTest extends UnitTestCase
{
    use AuthoriseWithoutIdTrait;

    private const array CACHES = ['_authcache', '_authfcache', '_authtcache'];

    /**
     * A message in a topic which allows everything.
     */
    private function message(): KunenaMessage
    {
        $topic = $this->createStub(KunenaTopic::class);
        $topic->method('tryAuthorise')->willReturn(null);

        return self::bare(KunenaMessage::class, [
            'id'      => 34,
            'catid'   => self::CATEGORY,
            'hold'    => 0,
            '_exists' => true,
            '_topic'  => $topic,
            '_config' => KunenaConfig::getInstance(),
        ]);
    }

    public function testHeReadsAMessage(): void
    {
        $this->assertAnswerOfAGuest($this->message(...), 'read', null, 0, self::CACHES);
    }

    public function testHeDoesNotReply(): void
    {
        $this->assertAnswerOfAGuest($this->message(...), 'reply', 'COM_KUNENA_POST_ERROR_ANONYMOUS_FORBITTEN', 401, self::CACHES);
    }
}
