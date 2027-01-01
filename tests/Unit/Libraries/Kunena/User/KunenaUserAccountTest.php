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

use Kunena\Forum\Libraries\Exception\KunenaException;
use Kunena\Forum\Libraries\User\KunenaUserAccount;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The account throws the reason which the user of Joomla gives (instead of getError() of Joomla, deprecated), and Joomla still
 * reads it itself (User::save() gives it to onUserAfterSave).
 */
final class KunenaUserAccountTest extends UnitTestCase
{
    private function account(bool $bind, bool $save): KunenaUserAccount
    {
        $account = self::getStubBuilder(KunenaUserAccount::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['bind', 'save'])
            ->getStub();
        $account->method('bind')->willReturnCallback(static function () use ($account, $bind): bool {
            if (!$bind) {
                $account->setError('The passwords do not match');
            }

            return $bind;
        });
        $account->method('save')->willReturnCallback(static function () use ($account, $save): bool {
            if (!$save) {
                $account->setError('The e-mail address is the one of another account');
            }

            return $save;
        });

        return $account;
    }

    public function testARefusedBindIsThrownWithTheReason(): void
    {
        $this->requireJoomla();

        $data = ['email' => 'a@example.com'];

        $this->expectException(KunenaException::class);
        $this->expectExceptionMessage('The passwords do not match');

        $this->account(false, true)->bindOrFail($data, 'Not saved');
    }

    public function testARefusedSaveIsThrownWithTheReasonAndJoomlaStillHasIt(): void
    {
        $this->requireJoomla();

        $account = $this->account(true, false);

        try {
            $account->saveOrFail(true, 'Not saved');
            $this->fail('The save was refused.');
        } catch (KunenaException $e) {
            $this->assertSame('The e-mail address is the one of another account', $e->getMessage());
        }

        $this->assertSame('The e-mail address is the one of another account', @$account->getError(), 'User::save() reads it.');
    }

    public function testARefusalWithoutAReasonIsThrownWithTheFallback(): void
    {
        $this->requireJoomla();

        $account = self::getStubBuilder(KunenaUserAccount::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['save'])
            ->getStub();
        $account->method('save')->willReturn(false);

        $this->expectException(KunenaException::class);
        $this->expectExceptionMessage('Not saved');

        $account->saveOrFail(true, 'Not saved');
    }
}
