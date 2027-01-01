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

namespace Kunena\Tests\Integration\Component\Site\Controller\User\Ban\Manager;

use Joomla\Input\Input;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Exception\KunenaExceptionAuthorise;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Forum\Site\Controller\User\Ban\Manager\UserBanManagerDisplay;
use Kunena\Tests\Integration\LibraryTestCase;
use ReflectionClass;

/**
 * The list of the banned users (names, dates, IP addresses) is for the moderators: a guest is asked to log in, a member is refused.
 */
final class UserBanManagerDisplayRightsTest extends LibraryTestCase
{
    private function open(int $userid): ?KunenaExceptionAuthorise
    {
        $this->replace(KunenaUserHelper::class, '_me', KunenaUserHelper::get($userid));

        $class   = new ReflectionClass(UserBanManagerDisplay::class);
        $display = $class->newInstanceWithoutConstructor();
        $class->getProperty('input')->setValue($display, new Input(['userid' => 20]));
        $class->getProperty('options')->setValue($display, new Registry());

        try {
            $class->getMethod('before')->invoke($display);
        } catch (KunenaExceptionAuthorise $e) {
            return $e;
        }

        return null;
    }

    public function testAGuestAndAMemberDoNotSeeTheList(): void
    {
        $this->user(20);

        foreach ([0 => 401, 20 => 403] as $userid => $code) {
            $refused = $this->open($userid);

            $this->assertSame('COM_KUNENA_NO_ACCESS', $refused?->getMessage());
            $this->assertSame($code, $refused->getResponseCode());
        }
    }
}
