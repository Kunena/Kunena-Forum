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
 * A rank without a title: only the browser refused it. It was saved, and the list of the ranks had no link to repair it.
 */
final class RankControllerEmptyTitleTest extends ControllerTestCase
{
    protected array $rights = ['core.manage:com_kunena'];

    protected function controller(): string
    {
        return RankController::class;
    }

    #[TestWith([0, ''])]
    #[TestWith([0, '   '])]
    #[TestWith([5, ' '])]
    public function testARankWithoutATitleIsRefused(int $id, string $title): void
    {
        $this->user(10);
        $this->insertRow('#__kunena_ranks', ['rankId' => 5, 'rankTitle' => 'Fresh', 'rankMin' => 0, 'rankSpecial' => 0, 'rankImage' => 'rank1.gif']);

        $this->runTask('save', 10, ['rankid' => $id, 'rankTitle' => $title, 'rankImage' => 'rank2.gif', 'rankMin' => 7], 'post', 'administrator');

        $this->assertSame('error', $this->messages[0][1] ?? null);
        $this->assertCount(1, $this->messages);
        $this->assertSame([['rankTitle' => 'Fresh', 'rankImage' => 'rank1.gif']], $this->fetchAll('SELECT rankTitle, rankImage FROM #__kunena_ranks'));
    }
}
