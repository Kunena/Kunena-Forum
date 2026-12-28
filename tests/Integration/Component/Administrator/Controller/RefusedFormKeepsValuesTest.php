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

namespace Kunena\Tests\Integration\Component\Administrator\Controller;

use Kunena\Forum\Administrator\Controller\RankController;
use Kunena\Forum\Administrator\Controller\SmiliesController;
use Kunena\Forum\Administrator\Model\RankModel;
use Kunena\Forum\Administrator\Model\SmileyModel;
use Kunena\Tests\Integration\Component\ControllerTestCase;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * A rank or an emoticon whose save was refused: the form went to the list, and everything had to be typed again.
 */
class RefusedFormKeepsValuesTest extends ControllerTestCase
{
    protected array $rights = ['core.manage:com_kunena'];

    private string $class = RankController::class;

    protected function controller(): string
    {
        return $this->class;
    }

    /**
     * What the form of an item shows, by its model.
     */
    private function form(string $model, int $id): ?object
    {
        $item = new $model(['ignore_request' => true]);
        $item->setDatabase($this->getDBDriver());
        $item->setState($item->getName() . '.id', $id);
        $first = $item instanceof RankModel ? $item->getRank() : $item->getSmiley();
        // Twice: the list of the images asks it too.
        $this->assertEquals($first, $item instanceof RankModel ? $item->getRank() : $item->getSmiley());

        return $first;
    }

    #[TestWith([0, 'layout=add'])]
    #[TestWith([5, 'layout=edit&id=5'])]
    public function testARankKeepsWhatWasTyped(int $id, string $address): void
    {
        $this->user(10);
        $this->insertRow('#__kunena_ranks', ['rankId' => 5, 'rankTitle' => 'Fresh', 'rankMin' => 3, 'rankSpecial' => 0, 'rankImage' => 'rank1.gif']);
        $this->runTask('save', 10, ['rankid' => $id, 'rankTitle' => 'Expert', 'rankImage' => 'rank2.gif', 'rankMin' => '1.000', 'rankSpecial' => 1, 'rankGroup' => 8], 'post', 'administrator');

        $this->assertStringContainsString('view=rank&' . $address, (string) $this->redirect);
        $rank = $this->form(RankModel::class, $id);
        $this->assertSame(['Expert', '1.000', 'rank2.gif', 1, 8], [$rank->rankTitle, $rank->rankMin, $rank->rankImage, $rank->rankSpecial, $rank->rankGroup]);
        // Once: the form which is opened later has the stored values.
        $this->assertSame($id ? 'Fresh' : null, $this->form(RankModel::class, $id)?->rankTitle);
    }

    public function testTheValuesOfARankAreNotInTheFormOfAnother(): void
    {
        $this->user(10);
        $this->insertRow('#__kunena_ranks', ['rankId' => 5, 'rankTitle' => 'Fresh', 'rankMin' => 3, 'rankSpecial' => 0, 'rankImage' => 'rank1.gif']);
        $this->runTask('save', 10, ['rankid' => 0, 'rankTitle' => 'Expert', 'rankImage' => 'rank2.gif', 'rankMin' => 'x'], 'post', 'administrator');

        $this->assertSame('Fresh', $this->form(RankModel::class, 5)->rankTitle);
        $this->assertNull($this->form(RankModel::class, 0));
    }

    public function testAnEmoticonKeepsWhatWasTyped(): void
    {
        $this->class = SmiliesController::class;
        $this->user(10);
        $this->runTask('save', 10, ['smileyCode' => ':a-code-too-long:', 'smiley_url' => 'media/kunena/emoticons/smile.png', 'smileyEmoticonBar' => 1], 'post', 'administrator');

        $this->assertStringContainsString('view=smiley&layout=add', (string) $this->redirect);
        $smiley = $this->form(SmileyModel::class, 0);
        $this->assertSame([':a-code-too-long:', 'smile.png', 1], [$smiley->code, $smiley->location, $smiley->emoticonbar]);
        $this->assertSame([], $this->fetchAll("SELECT id FROM #__kunena_smileys WHERE location = 'smile.png' AND code LIKE ':a-code%'"));
    }
}
