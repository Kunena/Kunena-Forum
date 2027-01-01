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

namespace Kunena\Tests\Integration\Component\Site\Controllers;

use Joomla\CMS\Factory;
use Joomla\Input\Input;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Exception\KunenaExceptionAuthorise;
use Kunena\Forum\Libraries\Integration\KunenaProfile;
use Kunena\Forum\Libraries\Template\KunenaTemplate;
use Kunena\Forum\Site\Controller\User\Edit\User\UserEditUserDisplay;
use Kunena\Forum\Site\Controllers\UserController;
use Kunena\Tests\Integration\Component\ControllerTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;

/**
 * The account of Joomla (name, e-mail address, password) in the profile of the forum: who takes over the e-mail address of a member
 * takes over the account with a new password. Only the member and an administrator who may edit the users in Joomla change it.
 */
final class UserControllerSaveAccountTest extends ControllerTestCase
{
    private const int ADMIN = 10;

    private const int MODERATOR = 11;

    private const int MEMBER = 20;

    private const int OTHER = 21;

    protected function controller(): string
    {
        return UserController::class;
    }

    protected function setUp(): void
    {
        parent::setUp();

        $template         = $this->createStub(KunenaTemplate::class);
        $template->params = new Registry();
        $this->replace(KunenaTemplate::class, '_instances', ['agora' => $template]);

        foreach ([self::ADMIN, self::MODERATOR, self::MEMBER, self::OTHER] as $id) {
            $this->user($id);
        }

        $this->getDBDriver()->setQuery("UPDATE #__users SET registerDate = '2026-01-01 00:00:00'")->execute();

        $this->insertRow('#__kunena_user_categories', ['user_id' => self::ADMIN, 'category_id' => 0, 'role' => 2, 'params' => '']);
        $this->insertRow('#__kunena_user_categories', ['user_id' => self::MODERATOR, 'category_id' => 0, 'role' => 1, 'params' => '']);
    }

    private function accounts(): array
    {
        return $this->fetchAll('SELECT id, name, username, email, password FROM #__users ORDER BY id');
    }

    private function save(int $userid, int $of, string $token = 'post'): void
    {
        $this->runTask('save', $userid, [
            'userid'   => $of, 'name' => 'Taken over', 'email' => 'taken@example.org', 'password' => 'Taken-over-42!', 'password2' => 'Taken-over-42!',
            'nickname' => 'Taken over',
        ], $token, 'site');
    }

    public function testAModeratorAndAnAdministratorOfTheForumDoNotChangeTheAccountOfAMember(): void
    {
        $before = $this->accounts();

        foreach ([self::MODERATOR, self::ADMIN] as $userid) {
            $this->save($userid, self::MEMBER);

            $this->assertSame($before, $this->accounts(), "by $userid");
        }
    }

    public function testAMemberAndAGuestAreRefused(): void
    {
        $before = $this->accounts();

        foreach ([self::OTHER, 0] as $userid) {
            try {
                $this->save($userid, self::MEMBER);
                $this->fail("$userid saved the profile of another user");
            } catch (KunenaExceptionAuthorise $e) {
                $this->assertSame('COM_KUNENA_PROFILE_NOT_MODERATOR_RIGHT', $e->getMessage());
            }

            $this->assertSame($before, $this->accounts(), "by $userid");
        }
    }

    public function testNothingIsSavedWithoutTheToken(): void
    {
        $before = $this->accounts();

        $this->expectException(KunenaExceptionAuthorise::class);
        $this->expectExceptionMessage('COM_KUNENA_ERROR_TOKEN');

        try {
            $this->save(self::MEMBER, self::MEMBER, 'wrong');
        } finally {
            $this->assertSame($before, $this->accounts());
        }
    }

    /**
     * A "<" which a member types is text: the filter of a string took "<3 cats" for a tag, and the status was saved as "I cats". (The other
     * fields of the profile, the bans, the warnings and the reports take their text the same way.)
     */
    public function testTheStatusKeepsATypedAngleBracket(): void
    {
        $this->runTask('statusText', self::MEMBER, ['status_text' => 'I <3 cats, a < b'], 'post', 'site');

        $this->assertSame([['status_text' => 'I <3 cats, a < b']], $this->fetchAll('SELECT status_text FROM #__kunena_users WHERE userid = ' . self::MEMBER));
    }

    /**
     * The passwords are compared as texts: for PHP "1000000000000" and "1e12" are the same number, and a password was saved whose repeat had
     * another text.
     */
    public function testTwoPasswordsWhichAreTheSameNumberAreRefused(): void
    {
        $before = $this->accounts();

        try {
            $this->runTask('save', self::MEMBER, ['userid' => self::MEMBER, 'password' => '1000000000000', 'password2' => '1e12'], 'post', 'site');
        } catch (KunenaExceptionAuthorise) {
            // The profile says that it was not saved.
        }

        $this->assertContains(['COM_KUNENA_PROFILE_PASSWORD_MISMATCH', 'error'], $this->messages);
        $this->assertSame($before, $this->accounts());
    }

    /**
     * "Only one person's karma every six hours": the second one was possible after four hours.
     */
    public function testKarmaWaitsSixHours(): void
    {
        foreach ([5 => 'COM_KUNENA_KARMA_WAIT', 7 => 'COM_KUNENA_KARMA_INCREASED'] as $hours => $message) {
            $this->getDBDriver()->setQuery('DELETE FROM #__kunena_karma')->execute();
            $this->insertRow('#__kunena_karma', ['userid' => self::MEMBER, 'target_userid' => self::OTHER, 'time' => time() - $hours * 3600]);
            $this->runTask('karmaup', self::MEMBER, ['userid' => self::OTHER], 'get', 'site');

            $this->assertSame($message, $this->messages[0][0] ?? null, "after $hours hours");
        }
    }
    public static function moderatedCategories(): array
    {
        return ['of the whole forum' => [0], 'of one category' => [self::CATEGORY]];
    }

    /**
     * The profile of a moderator is his own and of the administrators: another moderator saved it.
     */
    #[DataProvider('moderatedCategories')]
    public function testAModeratorDoesNotChangeTheProfileOfAnotherModerator(int $category): void
    {
        $this->getDBDriver()->setQuery('UPDATE #__kunena_user_categories SET role = 1 WHERE user_id = ' . self::MODERATOR)->execute();
        $this->insertRow('#__kunena_user_categories', ['user_id' => self::OTHER, 'category_id' => $category, 'role' => 1, 'params' => '']);
        $this->getDBDriver()->setQuery("UPDATE #__kunena_users SET signature = 'Mine', moderator = 1 WHERE userid IN (" . self::MODERATOR . ', ' . self::OTHER . ')')->execute();

        try {
            $this->runTask('save', self::MODERATOR, ['userid' => self::OTHER, 'signature' => 'Changed'], 'post', 'site');
            $this->fail('The profile of another moderator was saved.');
        } catch (KunenaExceptionAuthorise $e) {
            $this->assertSame(403, $e->getCode());
        }

        $this->assertSame([['signature' => 'Mine']], $this->fetchAll('SELECT signature FROM #__kunena_users WHERE userid = ' . self::OTHER));
    }
    /**
     * A refused change of the account: the form comes back with what was typed. The name and the address were the old ones again.
     */
    public function testARefusedChangeKeepsWhatWasTyped(): void
    {
        try {
            $this->runTask('save', self::MEMBER, ['userid' => self::MEMBER, 'name' => 'New name', 'email' => 'new@example.org', 'password' => 'one', 'password2' => 'two'], 'post', 'site');
            $this->fail('The profile was saved.');
        } catch (KunenaExceptionAuthorise $e) {
            $this->assertSame('COM_KUNENA_PROFILE_SAVE_ERROR', $e->getMessage());
        }

        $this->assertSame(['id' => self::MEMBER, 'fields' => ['name' => 'New name', 'email' => 'new@example.org']], $this->userState['com_kunena.profile.refused'] ?? null);

        // The form, two times: the second one is the account again.
        $profile          = $this->createStub(KunenaProfile::class);
        $profile->enabled = true;
        $this->replace(KunenaProfile::class, 'instance', $profile);

        foreach (['New name', 'Name ' . self::MEMBER] as $name) {
            $class   = new ReflectionClass(UserEditUserDisplay::class);
            $display = $class->newInstanceWithoutConstructor();

            foreach (['app' => Factory::getApplication(), 'input' => new Input(['userid' => self::MEMBER]), 'options' => new Registry(), 'config' => KunenaConfig::getInstance()] as $property => $value) {
                $class->getProperty($property)->setValue($display, $value);
            }

            $class->getMethod('before')->invoke($display);

            $this->assertSame($name, $display->typed['name']);
        }
    }

    /**
     * An account which was imported into the database has no row in the forum yet: the first save of its profile lost the socials.
     */
    public function testTheFirstSaveOfAnAccountWithoutAForumRowKeepsTheSocials(): void
    {
        $this->getDBDriver()->setQuery('DELETE FROM #__kunena_users WHERE userid = ' . self::MEMBER)->execute();
        $request = ['userid' => self::MEMBER, 'socialfacebook' => 'member.of.facebook', 'location' => 'Here'];
        $posted  = $_POST;
        // The socials are read from the fields of PHP itself ($input->POST).
        $_POST = $request;

        try {
            $this->runTask('save', self::ADMIN, $request, 'post', 'site');
        } finally {
            $_POST = $posted;
        }

        $rows = $this->fetchAll('SELECT * FROM #__kunena_users WHERE userid = ' . self::MEMBER);

        $this->assertSame('Here', $rows[0]['location'] ?? null);
        $this->assertStringContainsString('member.of.facebook', (string) json_encode($rows));
    }
}
