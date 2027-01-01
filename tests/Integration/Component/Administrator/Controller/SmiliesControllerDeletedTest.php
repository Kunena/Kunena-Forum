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

use Kunena\Forum\Administrator\Controller\SmiliesController;
use Kunena\Tests\Integration\Component\ControllerTestCase;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * The form of a smiley which another administrator deleted meanwhile: it was told as saved, and nothing was there.
 */
final class SmiliesControllerDeletedTest extends ControllerTestCase
{
    protected array $rights = ['core.manage:com_kunena'];

    protected function controller(): string
    {
        return SmiliesController::class;
    }

    #[TestWith([5, 'success', ':new:'])]
    #[TestWith([6, 'error', ':old:'])]
    public function testOnlyASmileyWhichIsThereIsSaved(int $id, string $type, string $code): void
    {
        $this->user(10);
        $this->insertRow('#__kunena_smileys', ['id' => 5, 'code' => ':old:', 'location' => 'a.png', 'emoticonbar' => 1, 'ordering' => 1]);

        $this->runTask('save', 10, ['smileyId' => $id, 'smileyCode' => ':new:', 'smiley_url' => 'a.png', 'smileyEmoticonBar' => 1], 'post', 'administrator');

        $this->assertSame([$type], array_column($this->messages, 1));
        $this->assertSame([['code' => $code]], $this->fetchAll('SELECT code FROM #__kunena_smileys'));
    }
}
