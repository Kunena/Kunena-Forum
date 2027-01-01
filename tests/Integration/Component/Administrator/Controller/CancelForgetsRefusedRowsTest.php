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

use Kunena\Forum\Administrator\Controller\BadgesController;
use Kunena\Forum\Administrator\Controller\SocialsController;
use Kunena\Tests\Integration\Component\ControllerTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Close of the pages Badges and Socials forgets the rows of a refused save, as Close of the configuration does: the page showed them the
 * next time as if they were the saved ones, and the next save stored them.
 */
final class CancelForgetsRefusedRowsTest extends ControllerTestCase
{
    private const int ADMIN = 10;

    private string $class = BadgesController::class;

    protected function controller(): string
    {
        return $this->class;
    }

    public static function pages(): array
    {
        return ['badges' => [BadgesController::class, 'com_kunena.edit.badges.data'], 'socials' => [SocialsController::class, 'com_kunena.edit.socials.data']];
    }

    #[DataProvider('pages')]
    public function testCloseForgetsTheRows(string $class, string $key): void
    {
        $this->class = $class;
        $this->user(self::ADMIN);
        $this->userState[$key] = ['rows' => [['title' => 'refused']]];

        $this->runTask('cancel', self::ADMIN, [], 'post', 'administrator');

        $this->assertNull($this->userState[$key]);
    }
}
