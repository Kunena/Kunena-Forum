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
use Kunena\Tests\Integration\Component\ControllerTestCase;
use Kunena\Tests\Integration\Component\TaskEnded;

/**
 * The tasks of the category list of the backend, which change, move or delete several categories at once: each changes the chosen
 * categories only, and only those which the user administers, with the token of the form.
 *
 * The user of the tests administers one category (CATEGORY), or the whole forum with the right to manage Kunena ($rights).
 */
final class CategoriesControllerTasksTest extends ControllerTestCase
{
    private const int ADMIN = 10;

    private const int OTHER_ADMIN = 11;

    private const int CHILD = 5;

    private const int SECOND_SECTION = 6;

    private const int UNDER_MINE = 7;

    /**
     * The tasks which set a column of the category: the column, the value before and the value after.
     */
    private const array TOGGLES = [
        'lock'           => ['locked', 0, 1],
        'unlock'         => ['locked', 1, 0],
        'review'         => ['review', 0, 1],
        'unreview'       => ['review', 1, 0],
        'allowanonymous' => ['allowAnonymous', 0, 1],
        'denyanonymous'  => ['allowAnonymous', 1, 0],
        'allowpolls'     => ['allowPolls', 0, 1],
        'denypolls'      => ['allowPolls', 1, 0],
        'publish'        => ['published', 0, 1],
        'unpublish'      => ['published', 1, 0],
        'archive'        => ['published', 1, 2],
        'trash'          => ['published', 1, -2],
    ];

    protected array $rights = ['core.manage:com_kunena'];

    protected function controller(): string
    {
        return CategoriesController::class;
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->user(self::ADMIN);
        $this->user(self::OTHER_ADMIN);
        $this->insertRow('#__kunena_user_categories', ['user_id' => self::ADMIN, 'category_id' => self::CATEGORY, 'role' => 2, 'params' => '']);

        // The tags of the topics of Joomla, which go with a deleted category.
        $this->getDBDriver()->setQuery("CREATE TABLE IF NOT EXISTS #__contentitem_tag_map (type_alias varchar(255) NOT NULL DEFAULT '', content_item_id int NOT NULL DEFAULT 0, tag_id int NOT NULL DEFAULT 0)")->execute();

        // A category under OTHER_CATEGORY, and an empty section.
        $this->insertRows('#__kunena_categories', [
            ['id' => self::CHILD, 'parentid' => self::OTHER_CATEGORY, 'name' => 'Child', 'alias' => '5-child', 'ordering' => 1] + self::category(),
            ['id' => self::SECOND_SECTION, 'parentid' => 0, 'name' => 'Empty', 'alias' => '6-empty', 'ordering' => 2] + self::category(),
        ]);
        $this->insertRows('#__kunena_aliases', [
            ['alias' => '5-child', 'type' => 'catid', 'item' => self::CHILD],
            ['alias' => '6-empty', 'type' => 'catid', 'item' => self::SECOND_SECTION],
        ]);
    }

    protected function tearDown(): void
    {
        $this->getDBDriver()->setQuery('DROP TABLE IF EXISTS #__contentitem_tag_map')->execute();

        parent::tearDown();
    }

    private function task(string $task, array $request, string $token = 'post'): void
    {
        $this->runTask($task, self::ADMIN, $request, $token, 'administrator');
    }

    private function values(string $column): array
    {
        return $this->column('#__kunena_categories', $column);
    }

    /**
     * All that the tasks change.
     */
    private function state(): array
    {
        return array_map(fn (string $table): array => $this->fetchAll("SELECT * FROM #__kunena_$table ORDER BY 1, 2"), ['categories', 'aliases', 'user_categories', 'topics', 'messages']);
    }

    /**
     * Another administrator edits the category.
     */
    private function checkOut(int $id): void
    {
        $this->getDBDriver()->setQuery('UPDATE #__kunena_categories SET checked_out = ' . self::OTHER_ADMIN . ", checked_out_time = '" . gmdate('Y-m-d H:i:s') . "' WHERE id = $id")->execute();
    }

    private function set(string $column, int $value): void
    {
        $this->getDBDriver()->setQuery("UPDATE #__kunena_categories SET $column = $value")->execute();
    }

    public function testEachToggleChangesItsColumnOfTheChosenCategoriesOnly(): void
    {
        foreach (self::TOGGLES as $task => [$column, $before, $after]) {
            $this->set('published', 1);
            $this->set($column, $before);
            $rest = $this->fetchAll('SELECT * FROM #__kunena_categories ORDER BY id');

            $this->task($task, ['cid' => [self::CATEGORY, self::CHILD, 99999999]]);

            $this->assertOnlyMessage('COM_KUNENA_A_CATEGORIES_SAVED', 'success');

            foreach ($rest as &$row) {
                if (\in_array((int) $row['id'], [self::CATEGORY, self::CHILD], true)) {
                    $row[$column] = $after;
                }
            }

            unset($row);

            $this->assertEquals($rest, $this->fetchAll('SELECT * FROM #__kunena_categories ORDER BY id'), $task);
        }
    }

    public function testAToggleNeedsTheAdministratorOfTheCategory(): void
    {
        $this->rights = [];

        foreach (self::TOGGLES as $task => [$column, $before, $after]) {
            $this->set('published', 1);
            $this->set($column, $before);
            $expected                 = $this->values($column);
            $expected[self::CATEGORY] = $after;

            $this->task($task, ['cid' => [self::OTHER_CATEGORY, self::CATEGORY]]);

            $this->assertSame($expected, $this->values($column), $task);
        }
    }

    public function testACategoryWhichAnotherAdministratorEditsStaysAsItIs(): void
    {
        $this->checkOut(self::CATEGORY);
        $before = $this->state();

        $this->task('lock', ['cid' => [self::CATEGORY]]);
        $this->assertOnlyMessage('COM_KUNENA_A_CATEGORY_X_CHECKED_OUT', 'notice');

        $this->task('delete', ['cid' => [self::CATEGORY]]);
        $this->assertOnlyMessage('COM_KUNENA_A_CATEGORY_X_CHECKED_OUT', 'notice');

        $this->task('saveOrder', ['cid' => [self::CATEGORY], 'order' => [self::CATEGORY => 9]]);
        $this->assertOnlyMessage('COM_KUNENA_A_CATEGORY_X_CHECKED_OUT', 'notice');

        $this->task('orderdown', ['cid' => [self::CATEGORY]]);
        $this->assertOnlyMessage('COM_KUNENA_A_CATEGORY_X_CHECKED_OUT', 'notice');

        $this->assertSame($before, $this->state());
    }

    /**
     * The edit form which is closed gives the category free: only the own one, and only for its administrator.
     */
    public function testOnlyTheOwnCheckedOutCategoryIsGivenFree(): void
    {
        $editors = fn (): array => $this->values('checked_out');
        $this->set('checked_out', self::ADMIN);
        $this->checkOut(self::OTHER_CATEGORY);
        $before       = $editors();
        $this->rights = [];

        $this->task('cancel', ['catid' => self::CATEGORY], 'wrong');
        $this->assertOnlyMessage('COM_KUNENA_ERROR_TOKEN', 'error');

        $this->task('cancel', ['catid' => self::CLOSED_CATEGORY]);
        $this->assertOnlyMessage('COM_KUNENA_A_CATEGORY_NO_ADMIN', 'error');

        $this->rights = ['core.manage:com_kunena'];
        $this->task('cancel', ['catid' => self::OTHER_CATEGORY]);
        $this->assertOnlyMessage('COM_KUNENA_A_CATEGORY_X_CHECKED_OUT', 'notice');
        $this->assertSame($before, $editors());

        $this->task('cancel', ['catid' => self::CATEGORY]);
        $this->assertSame([self::CATEGORY => 0] + $before, [self::CATEGORY => $editors()[self::CATEGORY]] + $editors());
    }

    /**
     * Requests which do change something with their token and their categories (the tests below show it).
     */
    private static function requests(): array
    {
        return array_fill_keys(array_keys(self::TOGGLES), ['cid' => [self::CATEGORY]]) + [
            'delete'          => ['cid' => [self::CATEGORY]],
            'saveOrder'       => ['cid' => [self::CATEGORY], 'order' => [self::CATEGORY => 9]],
            'orderdown'       => ['cid' => [self::CATEGORY]],
            'orderup'         => ['cid' => [self::OTHER_CATEGORY]],
            'batchcategories' => ['cid' => [self::CATEGORY], 'batch_catid_target' => self::SECOND_SECTION],
        ];
    }

    public function testNoTaskRunsWithoutTheTokenOfTheForm(): void
    {
        // The half of the toggles have nothing to change: the message tells that they were refused.
        $before = $this->state();

        foreach (self::requests() as $task => $request) {
            foreach (['', 'wrong', 'get'] as $token) {
                $this->task($task, $request, $token);

                $this->assertOnlyMessage('COM_KUNENA_ERROR_TOKEN', 'error');
                $this->assertSame($before, $this->state(), "$task, token: $token");
            }
        }
    }

    public function testNoCategoryOrAnUnknownOneChangesNothing(): void
    {
        $before = $this->state();

        // The arrows of a row and the batch have tests of their own.
        foreach (array_diff_key(self::requests(), ['orderup' => 1, 'orderdown' => 1, 'batchcategories' => 1]) as $task => $request) {
            foreach ([[], [0], ['x'], [99999999]] as $cid) {
                $this->task($task, ['cid' => $cid] + $request);

                $this->assertSame($before, $this->state(), $task . ' ' . json_encode($cid));
                $this->assertNotContains('success', array_column($this->messages, 1), $task . ' ' . json_encode($cid));
            }
        }
    }

    /**
     * Back to the list with a reason: "archive" and "trash" without a chosen category gave an empty page.
     */
    public function testATaskOfNoCategoryGoesBackToTheListWithAReason(): void
    {
        foreach (array_keys(self::TOGGLES) as $task) {
            $this->task($task, ['cid' => []]);

            $this->assertOnlyMessage('COM_KUNENA_A_NO_CATEGORIES_SELECTED', 'notice');
            $this->assertNotNull($this->redirect, $task);
        }
    }

    /**
     * Each chosen category goes with its topics and messages, the other ones keep theirs.
     */
    public function testDeleteTakesTheChosenCategoriesWithTheirPosts(): void
    {
        foreach ([1 => self::CATEGORY, 2 => self::OTHER_CATEGORY, 3 => self::CHILD] as $id => $category) {
            $this->insertRow('#__kunena_topics', ['id' => $id, 'category_id' => $category, 'subject' => "Topic $id", 'first_post_id' => $id, 'last_post_id' => $id, 'posts' => 1]);
            $this->insertRow('#__kunena_messages', ['id' => $id, 'thread' => $id, 'catid' => $category, 'subject' => "Topic $id", 'time' => 1000]);
            $this->insertRow('#__kunena_messages_text', ['mesid' => $id, 'message' => "Message $id"]);
        }

        $this->task('delete', ['cid' => [self::CATEGORY, self::CHILD]]);

        $this->assertOnlyMessage('COM_KUNENA_A_CATEGORIES_DELETED', 'success');
        $this->assertSame([self::SECTION, self::OTHER_CATEGORY, self::CLOSED_CATEGORY, self::SECOND_SECTION], array_keys($this->values('parentid')));
        $this->assertSame([2 => self::OTHER_CATEGORY], $this->column('#__kunena_topics', 'category_id'));
        $this->assertSame([2 => self::OTHER_CATEGORY], $this->column('#__kunena_messages', 'catid'));
        $this->assertSame(1, $this->countRows('#__kunena_messages_text'));
    }

    public function testDeleteNeedsTheAdministratorOfTheCategory(): void
    {
        $this->rights = [];

        $this->task('delete', ['cid' => [self::OTHER_CATEGORY, self::SECOND_SECTION]]);

        $this->assertSame([['COM_KUNENA_A_CATEGORY_NO_ADMIN', 'error'], ['COM_KUNENA_A_CATEGORY_NO_ADMIN', 'error']], $this->messages);
        $this->assertSame([1, 2, 3, 4, 5, 6], array_keys($this->values('parentid')));
    }

    /**
     * A section with categories is refused: they became sections, and their topics could not be reached.
     */
    public function testASectionIsDeletedOnlyWhenItHasNoCategories(): void
    {
        $this->task('delete', ['cid' => [self::SECTION, self::SECOND_SECTION]]);

        $this->assertEqualsCanonicalizing([['COM_KUNENA_A_CATEGORY_SECTION_NOT_EMPTY', 'error'], ['COM_KUNENA_A_CATEGORY_DELETED', 'success']], $this->messages);
        $this->assertSame([1, 2, 3, 4, 5], array_keys($this->values('parentid')));
    }

    public function testTheBatchMovesTheChosenCategoriesWithTheirChildren(): void
    {
        $this->task('batchcategories', ['cid' => [self::OTHER_CATEGORY], 'batch_catid_target' => self::SECOND_SECTION]);

        $this->assertOnlyMessage('COM_KUNENA_CATEGORIES_LABEL_BATCH_MOVE_SUCCESS', 'success');
        $this->assertSame(
            [self::SECTION => 0, self::CATEGORY => 1, self::OTHER_CATEGORY => self::SECOND_SECTION, self::CLOSED_CATEGORY => 1, self::CHILD => self::OTHER_CATEGORY, self::SECOND_SECTION => 0],
            $this->values('parentid'),
        );
    }

    /**
     * Nothing is moved when one of the chosen categories may not be moved: not the first ones of the list either.
     */
    public function testTheBatchNeedsTheAdministratorOfTheTargetAndOfEachParent(): void
    {
        // The user administers the parent of this one.
        $this->rights = [];
        $this->insertRow('#__kunena_categories', ['id' => self::UNDER_MINE, 'parentid' => self::CATEGORY, 'name' => 'Under mine', 'alias' => '7-under-mine', 'ordering' => 1] + self::category());
        $before = $this->state();

        $requests = [
            'neither of them'            => [[self::CATEGORY], self::SECOND_SECTION],
            'the parent, not the target' => [[self::UNDER_MINE], self::SECOND_SECTION],
            'the target, not the parent' => [[self::CHILD], self::CATEGORY],
            'not the parent of the last' => [[self::UNDER_MINE, self::CHILD], self::CATEGORY],
        ];

        foreach ($requests as $what => [$cid, $target]) {
            $this->task('batchcategories', ['cid' => $cid, 'batch_catid_target' => $target]);

            $this->assertOnlyMessage('COM_KUNENA_A_CATEGORY_NO_ADMIN', 'error');
            $this->assertSame($before, $this->state(), $what);
        }
    }

    public function testTheBatchWithoutACategoryOrWithoutAChoiceChangesNothing(): void
    {
        $before = $this->state();

        foreach ([['batch_catid_target' => self::SECOND_SECTION], ['cid' => [self::CATEGORY]], ['cid' => [self::CATEGORY], 'batch_catid_target' => 0]] as $request) {
            $this->task('batchcategories', $request);

            $this->assertOnlyMessage('COM_KUNENA_CATEGORIES_LABEL_BATCH_NOT_SELECTED', 'notice');
            $this->assertSame($before, $this->state());
        }
    }

    public function testACategoryIsNotMovedUnderItselfOrItsChild(): void
    {
        $before = $this->values('parentid');

        foreach ([self::OTHER_CATEGORY, self::CHILD] as $target) {
            $this->task('batchcategories', ['cid' => [self::OTHER_CATEGORY], 'batch_catid_target' => $target]);

            $this->assertContains(['COM_KUNENA_CATEGORIES_LABEL_BATCH_MOVE_INTO_CHILD', 'error'], $this->messages);
            $this->assertSame($before, $this->values('parentid'));
        }
    }

    /**
     * The form of the other administrator would put back what the batch changed: the category is left out, the others are done.
     */
    public function testTheBatchLeavesOutACategoryWhichAnotherAdministratorEdits(): void
    {
        $this->checkOut(self::CATEGORY);
        $this->getDBDriver()->setQuery('CREATE TABLE IF NOT EXISTS #__viewlevels (id int NOT NULL PRIMARY KEY)')->execute();

        try {
            $this->getDBDriver()->setQuery('INSERT INTO #__viewlevels (id) VALUES (2)')->execute();
            $levels = $this->values('access');

            $this->task('batchcategories', ['cid' => [self::CATEGORY], 'batch' => ['assetgroup_id' => '9']]);
            $this->assertOnlyMessage('COM_KUNENA_CATEGORIES_LABEL_BATCH_ACCESS_INVALID', 'error');
            $this->assertSame($levels, $this->values('access'));

            $this->task('batchcategories', ['cid' => [self::CATEGORY, self::CHILD], 'batch' => ['assetgroup_id' => '2']]);
            $this->assertContains(['COM_KUNENA_A_CATEGORY_X_CHECKED_OUT', 'notice'], $this->messages);
            $this->assertSame([1 => 1, 2 => 1, 3 => 1, 4 => 3, 5 => 2, 6 => 1], $this->values('access'));
            $this->assertContains(['COM_KUNENA_CATEGORIES_LABEL_BATCH_ACCESS_SUCCESS', 'success'], $this->messages);

            // It has the level now: nothing is changed, which is no success.
            $this->task('batchcategories', ['cid' => [self::CHILD], 'batch' => ['assetgroup_id' => '2']]);
            $this->assertOnlyMessage('COM_KUNENA_CATEGORIES_LABEL_BATCH_ACCESS_SUCCESS', 'notice');
        } finally {
            $this->getDBDriver()->setQuery('DROP TABLE IF EXISTS #__viewlevels')->execute();
        }

        $this->task('batchcategories', ['cid' => [self::CATEGORY, self::CHILD], 'batch_catid_target' => self::SECOND_SECTION]);
        $this->assertContains(['COM_KUNENA_A_CATEGORY_X_CHECKED_OUT', 'notice'], $this->messages);
        $this->assertSame([1 => 0, 2 => self::SECTION, 3 => 1, 4 => 1, 5 => self::SECOND_SECTION, 6 => 0], $this->values('parentid'));
    }

    /**
     * The access level decides who reads the category: the administrator of one category does not set it.
     */
    public function testTheAdministratorOfOneCategoryDoesNotSetItsAccess(): void
    {
        $this->rights = [];
        $before       = $this->state();

        $this->task('batchcategories', ['cid' => [self::CATEGORY], 'batch' => ['assetgroup_id' => '1']]);

        $this->assertOnlyMessage('COM_KUNENA_CATEGORIES_LABEL_BATCH_ACCESS_NO_ADMIN', 'error');
        $this->assertSame($before, $this->state());
    }

    /**
     * The order is given by the id of the category: the one which is not chosen keeps its place.
     */
    public function testTheOrderOfTheChosenCategoriesIsSaved(): void
    {
        $this->task('saveOrder', ['cid' => [self::CATEGORY], 'order' => [self::CATEGORY => 3, self::CHILD => 7]]);

        $this->assertOnlyMessage('COM_KUNENA_NEW_ORDERING_SAVED', 'success');
        $this->assertSame([self::OTHER_CATEGORY, self::CATEGORY, self::CLOSED_CATEGORY], $this->order(self::SECTION));
        $this->assertSame(1, $this->values('ordering')[self::CHILD]);

        $this->task('orderup', ['cid' => [self::CATEGORY]]);
        $this->assertSame([self::CATEGORY, self::OTHER_CATEGORY, self::CLOSED_CATEGORY], $this->order(self::SECTION));

        $this->task('orderdown', ['cid' => [self::OTHER_CATEGORY]]);
        $this->assertSame([self::CATEGORY, self::CLOSED_CATEGORY, self::OTHER_CATEGORY], $this->order(self::SECTION));
    }

    /**
     * The places of the categories are a matter of their parent: the administrator of one of them does not change them.
     */
    public function testTheOrderNeedsTheAdministratorOfTheParent(): void
    {
        $this->rights = [];
        $before       = $this->state();

        $this->task('saveOrder', ['cid' => [self::CATEGORY], 'order' => [self::CATEGORY => 3]]);
        $this->assertOnlyMessage('COM_KUNENA_A_CATEGORY_NO_ADMIN', 'error');

        $this->task('orderdown', ['cid' => [self::CATEGORY]]);
        $this->assertOnlyMessage('COM_KUNENA_A_CATEGORY_NO_ADMIN', 'error');

        $this->assertSame('', $this->ajax([self::CATEGORY, self::OTHER_CATEGORY], [2, 1]));

        $this->assertSame($before, $this->state());
    }

    public function testTheOrderOfTheDraggedListIsSaved(): void
    {
        $before = $this->state();

        $this->assertSame('', $this->ajax([self::CATEGORY, self::OTHER_CATEGORY], [2, 1], 'wrong'));
        $this->assertSame('', $this->ajax([self::CATEGORY, 99999999], [2, 1]));
        $this->assertSame('', $this->ajax([], []));
        $this->assertSame($before, $this->state());

        $this->assertSame('1', $this->ajax([self::OTHER_CATEGORY, self::CATEGORY], [1, 2]));
        $this->assertSame([self::OTHER_CATEGORY, self::CATEGORY, self::CLOSED_CATEGORY], $this->order(self::SECTION));
    }

    /**
     * The ids of the categories of a parent, in their order.
     */
    private function order(int $parent): array
    {
        return array_map(intval(...), array_column($this->fetchAll("SELECT id FROM #__kunena_categories WHERE parentid = $parent ORDER BY ordering, id"), 'id'));
    }

    /**
     * What "saveorderajax" answers.
     *
     * @param   int[]  $order
     */
    private function ajax(array $cid, array $order, string $token = 'post'): string
    {
        ob_start();

        try {
            $this->task('saveorderajax', ['cid' => $cid, 'order' => $order], $token);
            $this->fail('The task ends the request.');
        } catch (TaskEnded) {
            return (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }
    }

    /**
     * The database refuses to delete a category, as when another request holds its row for too long: the list said that it was deleted.
     */
    public function testADeleteWhichTheDatabaseRefusesIsNotTold(): void
    {
        $db    = $this->getDBDriver();
        $table = $db->replacePrefix('#__kunena_categories');
        $db->getConnection()->query("CREATE TRIGGER kunena_test_refuse BEFORE DELETE ON `$table` FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Refused'");

        try {
            $this->task('delete', ['cid' => [self::CATEGORY]]);
        } finally {
            $db->getConnection()->query('DROP TRIGGER kunena_test_refuse');
        }

        $this->assertContains(self::CATEGORY, array_map(intval(...), $this->values('id')));
        $this->assertSame(['error'], array_column($this->messages, 1), print_r($this->messages, true));
    }
}
