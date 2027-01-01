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

namespace Kunena\Forum\Libraries\Tools {
    use Kunena\Tests\Unit\Libraries\Kunena\Tools\KunenaBrokenLinksLookupTest;

    // The lookups of the tool, answered by the test: no request to a DNS server.
    function gethostbynamel(string $host): array|false
    {
        KunenaBrokenLinksLookupTest::$asked[] = $host;

        return KunenaBrokenLinksLookupTest::$addresses;
    }

    function dns_get_record(string $host, int $type): array|false
    {
        return KunenaBrokenLinksLookupTest::$records;
    }
}

namespace Kunena\Tests\Unit\Libraries\Kunena\Tools {
    use Kunena\Forum\Libraries\Tools\KunenaBrokenLinks as B;
    use Kunena\Tests\Unit\UnitTestCase;

    /**
     * How the tool "Broken links in posts" looks up the name of a site. (The answers are private addresses: no page is read.)
     */
    final class KunenaBrokenLinksLookupTest extends UnitTestCase
    {
        public static array $asked = [];

        public static array|false $addresses = false;

        public static array|false $records = [];

        protected function setUp(): void
        {
            parent::setUp();

            $this->requireJoomla();
            self::$asked     = [];
            self::$addresses = false;
            self::$records   = [];
        }

        /**
         * münchen.de is xn--mnchen-3ya.de in the DNS: it was looked up as it is written, and the site was listed as gone.
         */
        public function testANameWithOtherLettersIsLookedUpAsTheDnsKnowsIt(): void
        {
            self::$addresses = ['10.0.0.1'];

            $this->assertSame(B::NOT_READ, B::status('https://münchen.de/stadt'));
            $this->assertSame(['xn--mnchen-3ya.de'], self::$asked);
        }

        /**
         * A DNS server which does not answer says nothing about the site: only an unknown name is gone.
         */
        public function testADnsWhichDoesNotAnswerIsNoMissingSite(): void
        {
            $this->assertSame(B::BROKEN, B::verdict(B::status('https://gone.example/')));

            self::$records = false;

            $this->assertSame(B::UNSURE, B::verdict(B::status('https://slow.example/')));
        }
    }
}
