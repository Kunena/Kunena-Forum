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

use Kunena\Forum\Administrator\Controller\RanksController;
use Kunena\Forum\Administrator\Controller\SmiliesController;
use Kunena\Tests\Integration\Component\ControllerTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The delete of the ranks and of the emoticons without a chosen one: nothing is deleted, and the message says so (it said that the
 * rank or the emoticon was deleted).
 */
final class RemoveWithoutSelectionTest extends ControllerTestCase
{
    private string $class = RanksController::class;

    protected function setUp(): void
    {
        parent::setUp();

        // The groups of the ranks are in the parameters of the component.
        $this->getDBDriver()->setQuery("CREATE TABLE IF NOT EXISTS #__extensions (extension_id int NOT NULL AUTO_INCREMENT PRIMARY KEY, type varchar(20) NOT NULL DEFAULT '', element varchar(100) NOT NULL DEFAULT '', params text NOT NULL)")->execute();
    }

    protected function tearDown(): void
    {
        if (\defined('JVERSION')) {
            $this->getDBDriver()->setQuery('DROP TABLE IF EXISTS #__extensions')->execute();
        }

        parent::tearDown();
    }

    protected function controller(): string
    {
        return $this->class;
    }

    public static function lists(): array
    {
        return [
            'ranks'     => [RanksController::class, 'COM_KUNENA_A_NO_RANKS_SELECTED'],
            'emoticons' => [SmiliesController::class, 'COM_KUNENA_A_NO_SMILEYS_SELECTED'],
        ];
    }

    #[DataProvider('lists')]
    public function testNothingIsSaidToBeDeleted(string $class, string $message): void
    {
        $this->user(10);
        $this->class = $class;

        $this->runTask('remove', 10, [], 'post', 'administrator');

        $this->assertOnlyMessage($message, 'notice');
        $this->assertNotNull($this->redirect);
    }

    public static function rows(): array
    {
        return [
            'ranks'     => [RanksController::class, '#__kunena_ranks', 'rankId', 'COM_KUNENA_RANK_DELETED', ['rankTitle' => 'T', 'rankMin' => 0, 'rankSpecial' => 1, 'rankImage' => 'rank1.gif']],
            'emoticons' => [SmiliesController::class, '#__kunena_smileys', 'id', 'COM_KUNENA_SMILEY_DELETED', ['code' => ':t:', 'location' => 'smile.png', 'emoticonbar' => 0]],
        ];
    }

    /**
     * A guard: the chosen one is still deleted, the others stay.
     */
    #[DataProvider('rows')]
    public function testTheChosenOneIsDeleted(string $class, string $table, string $key, string $message, array $row): void
    {
        $this->user(10);
        $this->class = $class;
        $this->insertRow($table, [$key => 901] + $row);
        $this->insertRow($table, [$key => 902] + $row);

        $this->runTask('remove', 10, ['cid' => [901]], 'post', 'administrator');

        $this->assertOnlyMessage($message, 'success');
        $this->assertSame([902], array_map(intval(...), array_column($this->fetchAll("SELECT $key FROM $table WHERE $key IN (901, 902)"), $key)));
    }
}
