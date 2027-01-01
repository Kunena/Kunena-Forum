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

namespace Kunena\Tests\Integration\Component\Administrator\Controller;

use Kunena\Forum\Administrator\Controller\UsersController;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Tests\Integration\Component\ControllerTestCase;

/**
 * The tasks of the user list of the backend, which work on many users and their posts at once: each changes the chosen users only,
 * needs the token of the form, and those which touch the account of Joomla need the right of com_users.
 */
final class UsersControllerTasksTest extends ControllerTestCase
{
    /**
     * Who runs the tasks: a user who may manage Kunena (and the users, unless a test takes that right away).
     */
    private const int MANAGER = 10;

    private const int SPAMMER = 20;

    private const int MEMBER = 21;

    private const int SUPER_USER = 30;

    private const string LIFETIME = '9999-12-31 23:59:59';

    /**
     * Every task which changes something, with a request which does it (see everything()).
     */
    private const array TASKS = [
        'trashusermessages'          => ['cid' => [self::SPAMMER]],
        'move'                       => ['cid' => [self::SPAMMER]],
        'logout'                     => ['cid' => [self::SPAMMER]],
        'remove'                     => ['cid' => [self::SPAMMER]],
        'ban'                        => ['cid' => [self::SPAMMER]],
        'block'                      => ['cid' => [self::SPAMMER]],
        'unban'                      => ['cid' => [self::MEMBER]],
        'unblock'                    => ['cid' => [self::MEMBER]],
        'moderate'                   => ['cid' => [self::SPAMMER], 'catid' => [self::CATEGORY]],
        'unmoderate'                 => ['cid' => [self::MEMBER]],
        'batchmoderators'            => ['cid' => [self::SPAMMER], 'catid' => [self::CATEGORY, 0]],
        'removecatsubscriptions'     => ['cid' => [self::MEMBER]],
        'removetopicsubscriptions'   => ['cid' => [self::MEMBER]],
        'subscribeuserstocategories' => ['cid' => [self::SPAMMER], 'subscribe_catid' => [self::CATEGORY]],
    ];

    protected array $rights = ['core.manage:com_kunena', 'core.edit.state:com_users', 'core.delete:com_users'];

    protected array $superUsers = [self::SUPER_USER];

    protected function controller(): string
    {
        return UsersController::class;
    }

    protected function setUp(): void
    {
        parent::setUp();

        foreach ([self::MANAGER, self::SPAMMER, self::MEMBER, self::SUPER_USER] as $id) {
            $this->user($id);
        }
    }

    private function task(string $task, array $request, string $token = 'post'): void
    {
        $this->runTask($task, self::MANAGER, $request, $token, 'administrator');
    }

    /**
     * Topic 1: the spammer starts it (1), the member answers (2), the spammer answers (3, waits for approval). Topic 2: the member
     * (4). Topic 3: a guest (5).
     */
    private function posts(): void
    {
        $posts = [
            [1, 1, self::CATEGORY, self::SPAMMER, 0],
            [2, 1, self::CATEGORY, self::MEMBER, 0],
            [3, 1, self::CATEGORY, self::SPAMMER, 1],
            [4, 2, self::OTHER_CATEGORY, self::MEMBER, 0],
            [5, 3, self::OTHER_CATEGORY, 0, 0],
        ];

        foreach ($posts as [$id, $topic, $category, $userid, $hold]) {
            $this->insertRow('#__kunena_messages', [
                'id'      => $id, 'parent' => 0, 'thread' => $topic, 'catid' => $category, 'userid' => $userid, 'name' => "Name $userid",
                'subject' => "Topic $topic", 'time' => 1000 + $id, 'hold' => $hold, 'ip' => '',
            ]);
            $this->insertRow('#__kunena_messages_text', ['mesid' => $id, 'message' => "Message $id"]);
        }

        foreach ([[1, self::CATEGORY, 1, 2, 2], [2, self::OTHER_CATEGORY, 4, 4, 1], [3, self::OTHER_CATEGORY, 5, 5, 1]] as [$id, $category, $first, $last, $count]) {
            $this->insertRow('#__kunena_topics', [
                'id'            => $id, 'category_id' => $category, 'subject' => "Topic $id", 'hold' => 0, 'posts' => $count,
                'first_post_id' => $first, 'first_post_time' => 1000 + $first, 'last_post_id' => $last, 'last_post_time' => 1000 + $last,
            ]);
        }
    }

    private function holds(): array
    {
        return $this->column('#__kunena_messages', 'hold');
    }

    /**
     * The roles and the subscriptions: "user:category" => value, without the ones which are 0.
     */
    private function categories(string $column): array
    {
        $rows = $this->fetchAll("SELECT user_id, category_id, $column AS v FROM #__kunena_user_categories WHERE $column <> 0 ORDER BY user_id, category_id");

        return array_combine(array_map(static fn (array $row): string => $row['user_id'] . ':' . $row['category_id'], $rows), array_map(intval(...), array_column($rows, 'v')));
    }

    private function bans(): array
    {
        return array_column($this->fetchAll('SELECT userid, banned FROM #__kunena_users ORDER BY userid'), 'banned', 'userid');
    }

    /**
     * Something for each task to change: the member is blocked, moderates a category and is subscribed.
     */
    private function everything(): void
    {
        $this->posts();
        $this->insertRow('#__kunena_users_banned', ['id' => 1, 'userid' => self::MEMBER, 'blocked' => 1, 'expiration' => self::LIFETIME, 'created_by' => self::MANAGER, 'created_time' => '2026-01-01 00:00:00', 'comments' => '[]', 'params' => '[]']);
        $this->getDBDriver()->setQuery("UPDATE #__kunena_users SET banned = '" . self::LIFETIME . "', moderator = 1 WHERE userid = " . self::MEMBER)->execute();
        $this->insertRow('#__kunena_user_categories', ['user_id' => self::MEMBER, 'category_id' => self::CATEGORY, 'role' => 1, 'subscribed' => 1, 'params' => '']);
        $this->insertRow('#__kunena_user_topics', ['user_id' => self::MEMBER, 'topic_id' => 1, 'category_id' => self::CATEGORY, 'subscribed' => 1, 'params' => '']);
    }

    /**
     * All the rows which the tasks change.
     */
    private function state(): array
    {
        $rows = [$this->deleted, $this->blockSaved, $this->loggedOut, $this->userState];

        foreach (['messages', 'topics', 'users', 'users_banned', 'user_categories', 'user_topics'] as $table) {
            $rows[$table] = $this->fetchAll("SELECT * FROM #__kunena_$table ORDER BY 1, 2");
        }

        return $rows;
    }

    public function testNoTaskRunsWithoutTheTokenOfTheForm(): void
    {
        $this->everything();
        $before = $this->state();

        foreach (self::TASKS as $task => $request) {
            foreach (['', 'wrong', 'get'] as $token) {
                $this->task($task, $request, $token);

                $this->assertOnlyMessage('COM_KUNENA_ERROR_TOKEN', 'error');
                $this->assertSame($before, $this->state(), "$task, token: $token");
            }
        }
    }

    public function testTheTasksWithoutAUserChangeNothing(): void
    {
        $this->everything();
        $before = $this->state();

        foreach (self::TASKS as $task => $request) {
            $this->task($task, ['cid' => []] + $request);

            $this->assertSame($before, $this->state(), $task);
        }
    }

    /**
     * A number which is no user gets no row, and the rows of the others stay. ("move" only keeps the choice for the next page.)
     */
    public function testTheTasksWithAnUnknownUserChangeNothing(): void
    {
        $this->everything();
        $before = $this->state();

        foreach (array_diff_key(self::TASKS, ['move' => 1]) as $task => $request) {
            $this->task($task, ['cid' => [99999999]] + $request);

            $this->assertSame($before, $this->state(), $task);
        }
    }

    public function testTheMessagesOfTheChosenUserAreTrashedAndNoOthers(): void
    {
        $this->posts();

        $this->task('trashusermessages', ['cid' => [self::SPAMMER]]);

        $this->assertSame([1 => 2, 2 => 0, 3 => 2, 4 => 0, 5 => 0], $this->holds());
        $this->assertOnlyMessage('COM_KUNENA_A_USERMES_TRASHED_DONE', 'success');
    }

    /**
     * A message which cannot be saved (an imported one without a subject) is named, and the other ones are trashed: the task stopped at it with
     * an error page, and the rest of the posts of the spammer stayed in the forum.
     */
    public function testAMessageWhichCannotBeTrashedDoesNotKeepTheOtherOnes(): void
    {
        $this->posts();
        $this->getDBDriver()->setQuery("UPDATE #__kunena_messages SET subject = '' WHERE id = 1")->execute();

        $this->task('trashusermessages', ['cid' => [self::SPAMMER]]);

        $this->assertSame([1 => 0, 2 => 0, 3 => 2, 4 => 0, 5 => 0], $this->holds());
        $this->assertOnlyMessage('COM_KUNENA_LIB_TABLE_MESSAGES_ERROR_NO_SUBJECT', 'error');
        $this->assertNotNull($this->redirect);
    }

    public function testAMoveKeepsTheChosenUsersForTheNextPage(): void
    {
        $this->posts();
        $before = $this->holds();

        $this->task('move', ['cid' => [self::SPAMMER, self::MEMBER]]);

        $this->assertSame(['kunena.usermove.userids' => [self::SPAMMER, self::MEMBER]], $this->userState);
        $this->assertStringContainsString('layout=move', (string) $this->redirect);
        $this->assertSame($before, $this->holds());
    }

    public function testTheChosenAccountsAreDeletedButNotAnOwnOneNorASuperUser(): void
    {
        $this->task('remove', ['cid' => [self::SPAMMER, self::MANAGER, self::SUPER_USER]]);

        $this->assertSame([self::SPAMMER], $this->deleted);
        $this->assertEqualsCanonicalizing(
            ['COM_KUNENA_USER_ERROR_CANNOT_DELETE_YOURSELF', 'COM_KUNENA_USER_ERROR_CANNOT_DELETE_ADMINS', 'COM_KUNENA_USER_DELETE_DONE_SUCCESSFULLY'],
            array_column($this->messages, 0),
        );
    }

    public function testEveryChosenUserIsLoggedOutButNotASuperUser(): void
    {
        $this->task('logout', ['cid' => [self::SPAMMER, self::SUPER_USER, self::MEMBER, self::SPAMMER]]);

        $this->assertSame([self::SPAMMER, self::MEMBER], $this->loggedOut);
    }

    /**
     * The right to manage Kunena is not the right to manage the users of the site.
     */
    public function testWithoutTheRightOfTheUsersNoAccountIsTouched(): void
    {
        $this->everything();
        $before       = $this->state();
        $this->rights = ['core.manage:com_kunena'];

        foreach (['remove', 'logout', 'ban', 'block', 'unban', 'unblock'] as $task) {
            $this->task($task, self::TASKS[$task]);

            $this->assertOnlyMessage('JERROR_ALERTNOAUTHOR', 'error');
            $this->assertSame($before, $this->state(), $task);
        }

        // Each right is for its own tasks.
        $this->rights = ['core.manage:com_kunena', 'core.edit.state:com_users'];
        $this->task('remove', self::TASKS['remove']);
        $this->assertSame([], $this->deleted);

        $this->rights = ['core.manage:com_kunena', 'core.delete:com_users'];
        $this->task('ban', self::TASKS['ban']);
        $this->assertSame($before, $this->state());
    }

    public function testAnOwnAccountAndASuperUserAreNotBannedOrBlocked(): void
    {
        foreach (['ban', 'block'] as $task) {
            $this->task($task, ['cid' => [self::MANAGER]]);
            $this->assertOnlyMessage('COM_KUNENA_LIB_USER_BAN_ERROR_YOURSELF', 'error');

            $this->task($task, ['cid' => [self::SUPER_USER]]);
            $this->assertOnlyMessage('COM_KUNENA_LIB_USER_BAN_ERROR_ADMIN', 'error');
        }

        $this->assertSame(0, $this->countRows('#__kunena_users_banned'));
        $this->assertSame([], $this->blockSaved);
    }

    /**
     * A ban is of the forum only, a block is of the account of Joomla too; each ends with its own task.
     */
    public function testABanAndABlockAreOfTheChosenUserOnly(): void
    {
        $none = $this->bans()[self::MEMBER];

        $this->task('ban', ['cid' => [self::SPAMMER]]);

        $this->assertOnlyMessage('COM_KUNENA_USER_BANNED_DONE', 'success');
        $this->assertSame([self::MANAGER => $none, self::SPAMMER => self::LIFETIME, self::MEMBER => $none, self::SUPER_USER => $none], $this->bans());
        $this->assertSame([], $this->blockSaved);

        $this->task('block', ['cid' => [self::MEMBER]]);

        $this->assertOnlyMessage('COM_KUNENA_USER_BLOCKED_DONE', 'success');
        $this->assertSame([self::MEMBER => 1], $this->blockSaved);
        $this->assertSame([self::SPAMMER => 0, self::MEMBER => 1], $this->column('#__kunena_users_banned', 'blocked', '1', 'userid'));

        // "Unblock" ends no ban.
        $this->task('unblock', ['cid' => [self::SPAMMER]]);

        $this->assertOnlyMessage('COM_KUNENA_USER_UNBLOCK_NOTHING', 'warning');
        $this->assertSame(self::LIFETIME, $this->bans()[self::SPAMMER]);

        // Once more the same task: the ban and the block stay, and there is one of each.
        $this->task('ban', ['cid' => [self::SPAMMER]]);
        $this->task('block', ['cid' => [self::MEMBER]]);
        $this->assertSame([self::SPAMMER => 0, self::MEMBER => 1], $this->column('#__kunena_users_banned', 'blocked', '1', 'userid'));
        $this->assertSame(2, $this->countRows('#__kunena_users_banned'));
        $this->assertSame(self::LIFETIME, $this->bans()[self::SPAMMER]);

        $this->task('unban', ['cid' => [self::SPAMMER]]);

        $this->assertOnlyMessage('COM_KUNENA_USER_UNBAN_DONE', 'success');
        $this->assertNotSame(self::LIFETIME, $this->bans()[self::SPAMMER]);
        $this->assertSame(self::LIFETIME, $this->bans()[self::MEMBER], 'The block of the other user stays.');
    }

    /**
     * Joomla refuses to save the account (its check refuses an old account, a user plugin says no): the block and its end are not
     * done and the administrator is told so. The forum said "User blocked" and kept the block while the user could still log in,
     * and the end of a block was "done" while the account stayed blocked.
     */
    public function testABlockWhichJoomlaRefusesIsNotDone(): void
    {
        $this->accountSaveRefused = true;

        $this->task('block', ['cid' => [self::MEMBER]]);

        $this->assertOnlyMessage('COM_KUNENA_LIB_USER_BAN_ERROR_BLOCK_ACCOUNT', 'error');
        $this->assertSame([], $this->column('#__kunena_users_banned', 'blocked', '1', 'userid'));

        $this->accountSaveRefused = false;
        $this->task('block', ['cid' => [self::MEMBER]]);
        $this->assertSame([self::MEMBER => 1], $this->blockSaved);

        // The account of Joomla is blocked now (the fake save of the tests does not write it).
        $this->getDBDriver()->setQuery('UPDATE #__users SET block = 1 WHERE id = ' . self::MEMBER)->execute();

        $this->accountSaveRefused = true;
        $this->task('unblock', ['cid' => [self::MEMBER]]);

        $this->assertOnlyMessage('COM_KUNENA_LIB_USER_BAN_ERROR_UNBLOCK_ACCOUNT', 'error');
        $this->assertSame(self::LIFETIME, $this->bans()[self::MEMBER], 'The block stays, as the account does.');
    }

    /**
     * A user of the site who never visited the forum has no profile: the ban and the rights make it.
     */
    public function testAUserWithoutAProfileGetsOneForTheBanAndTheRights(): void
    {
        $this->user(40, null);
        $this->user(41, null);

        $this->task('ban', ['cid' => [40]]);
        $this->assertOnlyMessage('COM_KUNENA_USER_BANNED_DONE', 'success');
        $this->assertSame(self::LIFETIME, $this->bans()[40]);

        $this->task('moderate', ['cid' => [41], 'catid' => [self::CATEGORY]]);
        $this->assertOnlyMessage('COM_KUNENA_USER_MODERATE_DONE', 'success');
        $this->assertSame(['41:' . self::CATEGORY => 1], $this->categories('role'));
        $this->assertArrayHasKey(41, $this->bans());
    }

    /**
     * "Moderate" gives the moderator exactly the chosen categories, "unmoderate" takes them all away, and the others keep theirs.
     */
    public function testTheModeratorRightsAreOfTheChosenUserAndCategoriesOnly(): void
    {
        $this->insertRows('#__kunena_user_categories', [
            ['user_id' => self::SPAMMER, 'category_id' => self::OTHER_CATEGORY, 'role' => 1, 'params' => ''],
            ['user_id' => self::MEMBER, 'category_id' => self::OTHER_CATEGORY, 'role' => 1, 'params' => ''],
        ]);

        $this->task('moderate', ['cid' => [self::SPAMMER], 'catid' => [self::CATEGORY, 99999999]]);

        $this->assertOnlyMessage('COM_KUNENA_USER_MODERATE_DONE', 'success');
        $this->assertSame([self::SPAMMER . ':' . self::CATEGORY => 1, self::MEMBER . ':' . self::OTHER_CATEGORY => 1], $this->categories('role'));
        $this->assertSame(1, $this->column('#__kunena_users', 'moderator', '1', 'userid')[self::SPAMMER]);

        $this->task('unmoderate', ['cid' => [self::SPAMMER]]);

        $this->assertOnlyMessage('COM_KUNENA_USER_UNMODERATE_DONE', 'success');
        $this->assertSame([self::MEMBER . ':' . self::OTHER_CATEGORY => 1], $this->categories('role'));
        $this->assertSame(0, $this->column('#__kunena_users', 'moderator', '1', 'userid')[self::SPAMMER]);
    }

    /**
     * The rights of a moderator group of a category are not the user's own: they stay, and "removed" was said.
     */
    public function testTheRightsOfAModeratorGroupAreNotRemoved(): void
    {
        $this->insertRow('#__kunena_user_categories', ['user_id' => self::SPAMMER, 'category_id' => self::OTHER_CATEGORY, 'role' => 1, 'params' => '']);
        $this->pluginRoles = [(object) ['user_id' => self::SPAMMER, 'category_id' => self::CATEGORY, 'role' => 1]];

        $this->task('unmoderate', ['cid' => [self::SPAMMER]]);

        $this->assertOnlyMessage('COM_KUNENA_USER_MODERATE_FAILED', 'error');
        $this->assertSame([], $this->categories('role'), 'His own right is gone.');
    }

    /**
     * Only an administrator of the forum gives and takes the role of a global moderator: not the administrator of one category, who
     * gives the rights of that category only.
     */
    public function testAnAdministratorOfOneCategoryGivesNoOtherRights(): void
    {
        $this->rights = [];
        $this->insertRows('#__kunena_user_categories', [
            ['user_id' => self::MANAGER, 'category_id' => self::CATEGORY, 'role' => 2, 'params' => ''],
            ['user_id' => self::MEMBER, 'category_id' => 0, 'role' => 1, 'params' => ''],
        ]);
        $start = [self::MANAGER . ':' . self::CATEGORY => 2, self::MEMBER . ':0' => 1];

        foreach ([[], [0], [0, self::CATEGORY]] as $catids) {
            $this->task('moderate', ['cid' => [self::SPAMMER], 'catid' => $catids]);

            $this->assertOnlyMessage('JERROR_ALERTNOAUTHOR', 'error');
            $this->assertSame($start, $this->categories('role'));
        }

        $this->task('unmoderate', ['cid' => [self::MEMBER]]);

        $this->assertOnlyMessage('JERROR_ALERTNOAUTHOR', 'error');
        $this->assertSame($start, $this->categories('role'));

        $this->task('batchmoderators', ['cid' => [self::SPAMMER], 'catid' => [0, self::CATEGORY, self::OTHER_CATEGORY]]);

        $this->assertOnlyMessage('COM_KUNENA_USER_MODERATE_FAILED', 'error');
        $this->assertSame([self::MANAGER . ':' . self::CATEGORY => 2, self::SPAMMER . ':' . self::CATEGORY => 1, self::MEMBER . ':0' => 1], $this->categories('role'));
    }

    public function testTheBatchGivesTheChosenUsersTheChosenCategoriesAndKeepsTheirOthers(): void
    {
        $this->insertRow('#__kunena_user_categories', ['user_id' => self::SPAMMER, 'category_id' => self::OTHER_CATEGORY, 'role' => 1, 'params' => '']);

        $this->task('batchmoderators', ['cid' => [self::SPAMMER, self::MEMBER], 'catid' => [self::CATEGORY]]);

        $this->assertOnlyMessage('COM_KUNENA_USERS_SET_MODERATORS_DONE', 'success');
        $this->assertSame(
            [self::SPAMMER . ':' . self::CATEGORY => 1, self::SPAMMER . ':' . self::OTHER_CATEGORY => 1, self::MEMBER . ':' . self::CATEGORY => 1],
            $this->categories('role'),
        );
    }

    public function testTheSubscriptionsOfTheChosenUsersAndCategoriesOnlyAreChanged(): void
    {
        $this->insertRow('#__kunena_user_categories', ['user_id' => self::MEMBER, 'category_id' => self::OTHER_CATEGORY, 'role' => 1, 'subscribed' => 1, 'params' => '']);

        $this->task('subscribeuserstocategories', ['cid' => [self::SPAMMER, self::MEMBER], 'subscribe_catid' => [self::CATEGORY, 99999999], 'catid' => [self::CLOSED_CATEGORY]]);

        $all = [self::SPAMMER . ':' . self::CATEGORY => 1, self::MEMBER . ':' . self::CATEGORY => 1, self::MEMBER . ':' . self::OTHER_CATEGORY => 1];
        $this->assertSame($all, $this->categories('subscribed'));

        $this->task('removecatsubscriptions', ['cid' => [self::MEMBER]]);

        $this->assertSame([self::SPAMMER . ':' . self::CATEGORY => 1], $this->categories('subscribed'));
        $this->assertSame([self::MEMBER . ':' . self::OTHER_CATEGORY => 1], $this->categories('role'), 'The moderator stays one.');
    }

    /**
     * A user of the site who never opened the forum (no profile of the forum, the list shows him) is subscribed too: the save of the
     * subscription refused a user without a profile, nobody was subscribed and the page showed the internal error. The other tasks
     * of the list make the profile first.
     */
    public function testAUserWithoutAProfileOfTheForumIsSubscribed(): void
    {
        $this->user(40, null);

        $this->task('subscribeuserstocategories', ['cid' => [40], 'subscribe_catid' => [self::CATEGORY]]);

        $this->assertSame(['40:' . self::CATEGORY => 1], $this->categories('subscribed'));
    }

    /**
     * The check of the others: each request of TASKS does change something when it has its token and its user.
     */
    public function testEachRequestDoesChangeSomething(): void
    {
        $this->everything();

        foreach (self::TASKS as $task => $request) {
            if ($task === 'unblock') {
                // The unban before it has ended the block of the member.
                $this->getDBDriver()->setQuery("UPDATE #__kunena_users_banned SET expiration = '" . self::LIFETIME . "' WHERE userid = " . self::MEMBER)->execute();
            }

            $before = $this->state();
            $this->task($task, $request);

            $this->assertNotSame($before, $this->state(), $task . ': ' . json_encode($this->messages));
        }
    }

    /**
     * A category which shows only the topics of other categories (its channels) has messages too: those of the user stayed there.
     */
    public function testTheMessagesOfACategoryWhichShowsOnlyOthersGoToo(): void
    {
        $this->posts();
        $this->getDBDriver()->setQuery('UPDATE #__kunena_categories SET channels = ' . self::OTHER_CATEGORY . ' WHERE id = ' . self::CATEGORY)->execute();

        $this->task('trashusermessages', ['cid' => [self::SPAMMER]]);

        $holds = $this->fetchAll('SELECT id FROM #__kunena_messages WHERE userid = ' . self::SPAMMER . ' AND hold < 2');
        $this->assertSame([], $holds);
    }

    /**
     * In the read-only mode no post was found, and the page said that all of them were trashed.
     */
    public function testTheMessagesAreTrashedInTheReadOnlyModeToo(): void
    {
        $this->posts();
        KunenaConfig::getInstance()->readOnly = 1;

        $this->task('trashusermessages', ['cid' => [self::SPAMMER]]);

        $this->assertSame([1 => 2, 2 => 0, 3 => 2, 4 => 0, 5 => 0], $this->holds());
    }
}
