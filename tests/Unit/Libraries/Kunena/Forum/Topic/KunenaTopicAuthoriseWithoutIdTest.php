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

namespace Kunena\Tests\Unit\Libraries\Kunena\Forum\Topic;

use Kunena\Forum\Libraries\Forum\Topic\KunenaTopic;
use Kunena\Tests\Unit\Support\AuthoriseWithoutIdTrait;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * A user without an id is a guest for a topic (issue #10610).
 */
final class KunenaTopicAuthoriseWithoutIdTest extends UnitTestCase
{
    use AuthoriseWithoutIdTrait;

    private const array CACHES = ['_authcache', '_authfcache', '_authccache'];

    private static function topic(): KunenaTopic
    {
        return self::bare(KunenaTopic::class, ['id' => 12, 'category_id' => self::CATEGORY, 'hold' => 0, '_exists' => true]);
    }

    public function testHeReadsATopic(): void
    {
        $this->assertAnswerOfAGuest(self::topic(...), 'read', null, 0, self::CACHES);
    }

    public function testHeDoesNotReply(): void
    {
        $this->assertAnswerOfAGuest(self::topic(...), 'reply', 'COM_KUNENA_POST_ERROR_ANONYMOUS_FORBITTEN', 401, self::CACHES);
    }
}
