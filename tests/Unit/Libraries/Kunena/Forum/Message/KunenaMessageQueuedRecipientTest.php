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

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * A queued notification is sent later than the message was posted: the e-mail, which gives the text of the message, went to users
 * who were blocked or deleted since, and to users who may not read the message any more (deleted, or moved to a closed category).
 * (The method sends mails: its code is read.)
 */
class KunenaMessageQueuedRecipientTest extends UnitTestCase
{
    public function testOnlyTheUsersWhoMayStillReadTheMessageGetTheMail(): void
    {
        $send = $this->method('src/libraries/kunena/src/Forum/Message/KunenaMessage.php', 'sendNotificationNow');

        $this->assertSame(1, preg_match('/if \(!empty\(\$emailTo->id\) && !\$this->mayGetNotification\((.*?)\)\) \{(.*?)continue;/s', $send, $check));
        $this->assertSame('KunenaUserHelper::get((int) $emailTo->id)', $check[1]);
        // Taken off the list of the queue: not tried again.
        $this->assertStringContainsString('$onRecipientSent($recipientIndex);', $check[2]);
        // Before the mail is made.
        $this->assertLessThan(strpos($send, '->createMailer()'), strpos($send, $check[0]));

        $may = $this->method('src/libraries/kunena/src/Forum/Message/KunenaMessage.php', 'mayGetNotification');

        // An account without a profile of the forum gets his mail, a deleted or blocked one does not.
        $this->assertStringContainsString("if ((!\$user->exists() && (string) \$user->username === '') || \$user->blocked) {", $may);
        $this->assertStringContainsString("return \$this->isAuthorised('read', \$user);", $may);
    }

    /**
     * The scheduled task runs on the console: the rights were not known there, so nobody might read anything. The integrations of
     * other components are not loaded there: the list of the queue counts for their categories.
     */
    public function testTheRightsAreKnownOnTheConsole(): void
    {
        $events = $this->method('src/plugins/plg_kunena_joomla/src/Extension/Joomla.php', 'getSubscribedEvents');

        $this->assertMatchesRegularExpression("/if \(\\\$app->isClient\('cli'\)\) \{\s*\\\$mapping\['onKunenaGetAccessControl'\]/", $events);

        $may = $this->method('src/libraries/kunena/src/Forum/Message/KunenaMessage.php', 'mayGetNotification');

        $this->assertMatchesRegularExpression('/if \(!KunenaAccess::getInstance\(\)->hasAccessType\(.*?\)\) \{\s*return \$this->hold < 2 && \$this->getTopic\(\)->hold < 2;/', $may);
    }

    /**
     * The categories of the first user who was asked for counted for all the others: with an administrator first on the list of a
     * notification, everybody might read the closed categories.
     */
    public function testTheCategoriesAreThoseOfTheUserWhoIsAskedFor(): void
    {
        $read = $this->method('src/libraries/kunena/src/Forum/Category/KunenaCategory.php', 'authoriseRead');

        $this->assertStringContainsString('$catids = KunenaAccess::getInstance()->getAllowedCategories($user);', $read);
        $this->assertStringNotContainsString('static ', $read);
    }

    private function method(string $file, string $name): string
    {
        $this->assertSame(1, preg_match('/ function ' . $name . '\(.*?\n    \}\n/s', Files::read($file), $method), $name);

        return $method[0];
    }
}
