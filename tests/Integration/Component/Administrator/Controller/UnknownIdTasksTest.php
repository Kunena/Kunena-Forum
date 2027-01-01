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

use Kunena\Forum\Administrator\Controller\CategoriesController;
use Kunena\Forum\Administrator\Controller\UserController;
use Kunena\Forum\Administrator\Controller\UsersController;
use Kunena\Tests\Integration\Component\ControllerTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The tasks of the backend for an unknown user or category (a text in the request is the id 0): nothing changes, and a message says
 * why. The id 0 trashed or moved the messages of all the users.
 */
final class UnknownIdTasksTest extends ControllerTestCase
{
    private string $class = UsersController::class;

    protected array $rights = ['core.manage:com_kunena', 'core.manage:com_users', 'core.edit.state:com_users'];

    protected function controller(): string
    {
        return $this->class;
    }

    private function posts(): void
    {
        foreach ([10, 20, 21] as $id) {
            $this->user($id);
        }

        foreach ([1 => 20, 2 => 21] as $id => $userid) {
            $this->insertRow('#__kunena_topics', ['id' => $id, 'category_id' => 2, 'subject' => 'T', 'posts' => 1, 'first_post_id' => $id, 'first_post_time' => time(), 'first_post_userid' => $userid, 'last_post_id' => $id, 'last_post_time' => time(), 'last_post_userid' => $userid, 'language' => '*']);
            $this->insertRow('#__kunena_messages', ['id' => $id, 'thread' => $id, 'catid' => 2, 'userid' => $userid, 'name' => 'N', 'subject' => 'T', 'time' => time(), 'ip' => '']);
            $this->insertRow('#__kunena_messages_text', ['mesid' => $id, 'message' => 'M']);
        }
    }

    public function testTrashOfNoUserTrashesNothing(): void
    {
        $this->posts();

        $this->runTask('trashusermessages', 10, ['cid' => ['abc']], 'post', 'administrator');

        $this->assertSame([1 => 0, 2 => 0], $this->column('#__kunena_messages', 'hold'), json_encode($this->messages));
    }

    public function testMoveOfNoUserMovesNothing(): void
    {
        $this->posts();
        $this->class                                = UserController::class;
        $this->userState['kunena.usermove.userids'] = [0];

        $this->runTask('movemessages', 10, ['catid' => 3], 'post', 'administrator');

        $this->assertSame([1 => 2, 2 => 2], $this->column('#__kunena_messages', 'catid'), json_encode($this->messages));
    }

    /**
     * The page of user 20 is sent after the page of user 21 was opened in another tab: the messages of 21 were moved.
     */
    public function testTheMessagesOfTheUsersOfThePageAreMoved(): void
    {
        $this->posts();
        $this->superUsers                           = [10];
        $this->class                                = UserController::class;
        $this->userState['kunena.usermove.userids'] = [21];
        $this->insertRow('#__kunena_user_categories', ['user_id' => 10, 'category_id' => 0, 'role' => 2, 'params' => '']);

        $this->runTask('movemessages', 10, ['catid' => self::OTHER_CATEGORY, 'cid' => ['20']], 'post', 'administrator');

        $this->assertSame([1 => self::OTHER_CATEGORY, 2 => self::CATEGORY], $this->column('#__kunena_messages', 'catid'), json_encode($this->messages));
        // The page sends them.
        $this->assertStringContainsString('name="cid[]" value="<?php echo (int) $user->id; ?>"', (string) file_get_contents(\dirname(__DIR__, 5) . '/src/admin/tmpl/user/move.php'));
    }

    /**
     * The profile of no user: back to the list of the users with the reason. "Apply" gave an empty page, "Save" the list without a word.
     */
    public function testTheProfileOfNoUserIsNotSaved(): void
    {
        $this->user(10);
        $this->class = UserController::class;

        foreach (['applychanges', 'save'] as $task) {
            $this->runTask($task, 10, ['uid' => 'abc'], 'post', 'administrator');

            $this->assertOnlyMessage('COM_KUNENA_PROFILE_NO_USER', 'error');
            $this->assertStringContainsString('view=users', (string) $this->redirect, $task);
        }
    }

    public static function requests(): array
    {
        return [
            'batch, unknown target'        => ['batchcategories', ['cid' => [2], 'batch_catid_target' => 99999999]],
            'batch, unknown category'      => ['batchcategories', ['cid' => [99999999], 'batch_catid_target' => 1]],
            'orderup without a category'   => ['orderup', []],
            'orderdown without a category' => ['orderdown', []],
        ];
    }

    #[DataProvider('requests')]
    public function testARequestWithoutAKnownCategoryIsNoFatalError(string $task, array $request): void
    {
        $this->posts();
        $this->class = CategoriesController::class;
        $this->runTask($task, 10, $request, 'post', 'administrator');

        $this->assertNotNull($this->redirect);
    }
}
