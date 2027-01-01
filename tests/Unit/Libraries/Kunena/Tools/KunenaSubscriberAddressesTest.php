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

namespace Kunena\Tests\Unit\Libraries\Kunena\Tools;

use Kunena\Forum\Libraries\Tools\KunenaSubscriberAddresses as A;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The tool "Subscriber address check" finds the addresses which cannot get the e-mails, without asking the DNS here.
 */
final class KunenaSubscriberAddressesTest extends UnitTestCase
{
    private static function mail(string $domain): ?bool
    {
        return ['example.org' => true, 'gone.example' => false][$domain] ?? null;
    }

    public function testATypingErrorInTheNameOfAProvider(): void
    {
        $this->assertSame('gmail.com', A::typo('GMIAL.com'));
        $this->assertSame('hotmail.com', A::typo('hotmial.com'));
        $this->assertSame('example.com', A::typo('example.con'));
        $this->assertNull(A::typo('gmail.com'));
        $this->assertNull(A::typo('example.org'));
    }

    public function testTheProblemsOfAnAddress(): void
    {
        $mail = static fn (string $domain): ?bool => self::mail($domain);

        $this->assertNull(A::problem('jane@example.org', $mail));
        $this->assertSame([A::SYNTAX, ''], A::problem('jane.example.org', $mail));
        $this->assertSame([A::TYPO, 'gmail.com'], A::problem('jane@gmial.com', $mail));
        $this->assertSame([A::NO_MAIL, 'gone.example'], A::problem('jane@gone.example', $mail));
    }

    /**
     * A domain which was not looked up (the limit of a run) is no problem yet.
     */
    public function testADomainWhichWasNotLookedUp(): void
    {
        $this->assertNull(A::problem('jane@unknown.example', static fn (): null => null));
    }

    /**
     * The subscribers of the topics are those with 1 and 2 ("first new post only": 2 after its e-mail, until the next visit), as the
     * tool of the subscriptions counts them; and the page does not promise a later check of the domains past the limit, which never
     * came (each run looks up the same first ones). (The list needs the database: its code is read.)
     */
    public function testEverySubscriberAndAnHonestLimit(): void
    {
        $tool = Files::read('src/libraries/kunena/src/Tools/KunenaSubscriberAddresses.php');
        $text = Files::read('src/admin/language/en-GB/com_kunena.views.ini');

        $this->assertStringContainsString("->from(\$db->quoteName('#__kunena_user_topics'))->where(\$db->quoteName('subscribed') . ' > 0')", $tool);
        $this->assertStringNotContainsString('checked when the page is opened again', $text);
    }

    /**
     * A DNS which does not answer says nothing about the domain: every subscriber was listed as "has no mail server".
     */
    /**
     * Name servers which do not answer held the page for minutes. (The lookups need the network: the code is read.)
     */
    public function testTheLookupsHaveATimeLimit(): void
    {
        $this->assertStringContainsString('self::DOMAIN_LIMIT || time() >= $until) {', Files::read('src/libraries/kunena/src/Tools/KunenaSubscriberAddresses.php'));
    }

    public function testADnsWhichDoesNotAnswerIsNoMissingMailServer(): void
    {
        $this->assertTrue(A::hasMail(static fn (int $type): array|false => $type === DNS_A ? [['ip' => '192.0.2.1']] : false));
        $this->assertFalse(A::hasMail(static fn (): array => []));
        $this->assertNull(A::hasMail(static fn (): false => false));
        $this->assertNull(A::hasMail(static fn (int $type): array|false => $type === DNS_MX ? [] : false));
        $this->assertStringNotContainsString('checkdnsrr(', Files::read('src/libraries/kunena/src/Tools/KunenaSubscriberAddresses.php'));
    }
}
