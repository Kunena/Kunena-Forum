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

namespace Kunena\Tests\Unit\Libraries\Kunena\User;

use Joomla\CMS\Date\Date;
use Kunena\Forum\Libraries\User\KunenaBan;
use Kunena\Tests\Unit\UnitTestCase;
use ReflectionProperty;

/**
 * A ban whose end is empty (the column is NULL, which bind() leaves out) is not active, as the list of the bans counts it. The check
 * compared the end with null, which a string never is: the empty end became the date of now, compared with the time when the first
 * ban of the request was made. The same ban was off in that second and on once a second had passed.
 */
final class KunenaBanWithoutEndTest extends UnitTestCase
{
    private mixed $savedNow;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requireJoomla();

        $now            = new ReflectionProperty(KunenaBan::class, '_now');
        $this->savedNow = $now->getValue();

        // The first ban of the request was made a minute ago.
        $now->setValue(null, new Date('-1 minute'));
    }

    protected function tearDown(): void
    {
        (new ReflectionProperty(KunenaBan::class, '_now'))->setValue(null, $this->savedNow);

        parent::tearDown();
    }

    public function testABanWithoutEndIsNotEnabled(): void
    {
        $ban = self::bare(KunenaBan::class, ['expiration' => '']);

        $this->assertFalse($ban->isEnabled());
    }

    public function testABanWhichEndsLaterIsEnabled(): void
    {
        $ban = self::bare(KunenaBan::class, ['expiration' => (new Date('+1 day'))->toSql()]);

        $this->assertTrue($ban->isEnabled());
    }

    public function testABanForLifeIsEnabled(): void
    {
        $ban = self::bare(KunenaBan::class, ['expiration' => '9999-12-31 23:59:59']);

        $this->assertTrue($ban->isEnabled());
    }

    /**
     * "Unban" and "Unblock" of the backend end the ban now. The clock can be later than the time of the first ban of the request: the ban
     * was still active when it was saved, so the account stayed blocked.
     */
    public function testABanWhichEndsNowIsNotEnabled(): void
    {
        $ban = self::bare(KunenaBan::class, ['id' => 1, 'expiration' => '9999-12-31 23:59:59']);
        $ban->setExpiration(new Date());

        $this->assertFalse($ban->isEnabled());

        // An end in the future stays the end.
        $end = (new Date('+1 day'))->toSql();
        $ban = self::bare(KunenaBan::class, ['id' => 1, 'expiration' => '9999-12-31 23:59:59']);
        $ban->setExpiration($end);

        $this->assertSame($end, $ban->expiration);
    }
}
