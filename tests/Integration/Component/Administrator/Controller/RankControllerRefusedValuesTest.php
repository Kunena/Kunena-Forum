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

use Kunena\Forum\Administrator\Controller\RankController;
use Kunena\Tests\Integration\Component\ControllerTestCase;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * "1.000" posts were saved as 1, the name of an image was changed without a word, and a rank which was deleted meanwhile was told as saved.
 */
final class RankControllerRefusedValuesTest extends ControllerTestCase
{
    protected array $rights = ['core.manage:com_kunena'];

    protected function controller(): string
    {
        return RankController::class;
    }

    #[TestWith([5, '1.000', 'rank2.gif'])]
    #[TestWith([5, '1,000', 'rank2.gif'])]
    #[TestWith([5, '-3', 'rank2.gif'])]
    #[TestWith([5, 'abc', 'rank2.gif'])]
    #[TestWith([5, '16777216', 'rank2.gif'])]
    #[TestWith([5, '7', 'rank+vip.gif'])]
    #[TestWith([6, '7', 'rank2.gif'])]
    public function testTheRankIsRefused(int $id, string $min, string $image): void
    {
        $this->assertSame([['rankMin' => '3', 'rankImage' => 'rank1.gif']], $this->saved($id, $min, $image));
        $this->assertSame(['error'], array_column($this->messages, 1));
    }

    public function testAnEmptyNumberIsNone(): void
    {
        $this->assertSame([['rankMin' => '0', 'rankImage' => 'rank2.gif']], $this->saved(5, '', 'rank2.gif'));
    }

    private function saved(int $id, string $min, string $image): array
    {
        $this->user(10);
        $this->insertRow('#__kunena_ranks', ['rankId' => 5, 'rankTitle' => 'Fresh', 'rankMin' => 3, 'rankSpecial' => 0, 'rankImage' => 'rank1.gif']);

        $this->runTask('save', 10, ['rankid' => $id, 'rankTitle' => 'Fresh', 'rankImage' => $image, 'rankMin' => $min], 'post', 'administrator');

        return array_map(static fn (array $row): array => array_map(strval(...), $row), $this->fetchAll('SELECT rankMin, rankImage FROM #__kunena_ranks'));
    }
    /**
     * The column has 255 characters: the error of the database was the message, and the form of a new rank was empty.
     */
    #[TestWith([0])]
    #[TestWith([5])]
    public function testATooLongTitleIsRefusedAndStaysInTheForm(int $id): void
    {
        $this->user(10);
        $this->insertRow('#__kunena_ranks', ['rankId' => 5, 'rankTitle' => 'Fresh', 'rankMin' => 3, 'rankSpecial' => 0, 'rankImage' => 'rank1.gif']);

        $title = str_repeat('é', 256);
        $this->runTask('save', 10, ['rankid' => $id, 'rankTitle' => $title, 'rankImage' => 'rank2.gif', 'rankMin' => '7'], 'post', 'administrator');

        $this->assertSame(['error'], array_column($this->messages, 1));
        $this->assertStringNotContainsString('Data too long', $this->messages[0][0]);
        $this->assertSame($title, $this->userState['com_kunena.edit.rank.data']['rankTitle'] ?? null);
        $this->assertCount(1, $this->fetchAll("SELECT rankId FROM #__kunena_ranks WHERE rankTitle = 'Fresh'"));
    }
}
