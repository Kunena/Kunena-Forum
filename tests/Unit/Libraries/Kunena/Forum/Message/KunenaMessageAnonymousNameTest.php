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

namespace Kunena\Tests\Unit\Libraries\Kunena\Forum\Message;

use Kunena\Forum\Libraries\Forum\Message\KunenaMessage;
use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

/**
 * An anonymous post has no name of its author: only the exact name of an account was replaced, so a long name (which is cut), a name
 * with a character which is escaped and a former name told who wrote it.
 */
class KunenaMessageAnonymousNameTest extends UnitTestCase
{
    private function anonymous(int $userid): KunenaMessage
    {
        $this->requireJoomla();

        require_once Files::path('tests/Unit/User/fixtures/myself_stub.php');
        KunenaUserHelper::$myself = self::bare(KunenaUser::class, ['userid' => 42]);

        $message = self::bare(KunenaMessage::class, ['userid' => $userid, 'name' => 'Tom &amp; Jerry', 'modified_by' => 0]);
        $message->makeAnonymous();

        return $message;
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testTheNameOfTheMemberGoes(): void
    {
        $message = $this->anonymous(42);

        $this->assertSame(0, $message->userid);
        $this->assertSame('', $message->name, 'check() writes the anonymous name');
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testTheNameOfAGuestStays(): void
    {
        $this->assertSame('Tom &amp; Jerry', $this->anonymous(0)->name);
    }
}
