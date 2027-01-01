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

namespace Kunena\Tests\Unit\Libraries\Kunena\Tools;

use Kunena\Forum\Libraries\Tools\KunenaCategoryPermissions as P;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The tool "Copy category permissions" changes only the fields of the access which differ, and the moderators which differ.
 */
final class KunenaCategoryPermissionsTest extends UnitTestCase
{
    public function testOnlyTheFieldsOfTheAccessWhichDiffer(): void
    {
        $source = ['name' => 'A', 'accesstype' => 'joomla.level', 'access' => 2, 'pubAccess' => 1, 'pubRecurse' => 1, 'adminAccess' => 0, 'adminRecurse' => 1];
        $target = ['name' => 'B', 'accesstype' => 'joomla.level', 'access' => 1, 'pubAccess' => 1, 'pubRecurse' => 1, 'adminAccess' => 0, 'adminRecurse' => 1];

        $this->assertSame(['access' => ['from' => '1', 'to' => '2']], P::differences($source, $target));
        $this->assertSame([], P::differences($source, $source));
    }

    public function testTheModeratorsWhichChange(): void
    {
        $this->assertSame(['add' => [7], 'remove' => [9]], P::moderatorChanges([5, 7], [5, 9]));
        $this->assertSame(['add' => [], 'remove' => []], P::moderatorChanges([5], ['5']));
    }

    public function testACategoryIsNotCopiedToItself(): void
    {
        $rows = [1 => ['accesstype' => 'joomla.level', 'access' => 2], 2 => ['accesstype' => 'joomla.level', 'access' => 1]];

        $this->assertSame([2], array_keys(P::previewOnSite($rows, 1, [1, 2, 99], false)));
        $this->assertSame([], P::previewOnSite($rows, 99, [1, 2], false));
    }

    /**
     * Who may post and reply, the ranks and the moderator groups are in the parameters: they were not copied, and the page said that the
     * categories had the same access already.
     */
    public function testTheRightsInTheParametersAreCopied(): void
    {
        $row    = ['parentid' => 1, 'accesstype' => 'joomla.level', 'access' => 1, 'pubAccess' => 1, 'pubRecurse' => 1, 'adminAccess' => 0, 'adminRecurse' => 1];
        $source = $row + ['params' => '{"access_post":["8"],"access_reply":["2","6","8"],"moderatorGroups":[4],"teaser":"1"}'];
        $target = $row + ['params' => '{}'];

        // The groups of the plugin when there is none (2, 6 and 8), whatever their order.
        $this->assertSame(['params.access_post' => ['from' => '[2,6,8]', 'to' => '[8]']], P::differences($source, $target));
        // Nobody: the form stores an empty value.
        $this->assertSame('[]', P::differences(['params' => '{"access_post":[""]}'] + $row, $target)['params.access_post']['to']);
        // A section has no posts.
        $this->assertSame([], P::differences($source, ['parentid' => 0] + $target));

        $rank = ['accesstype' => 'kunena.rank'] + $row;
        $this->assertSame(
            ['params.special_ranks' => ['from' => '[]', 'to' => '[11]'], 'params.post_rank' => ['from' => '0', 'to' => '3']],
            P::differences($rank + ['params' => '{"special_ranks":["11"],"post_rank":"3","access_post":["8"]}'], $rank + ['params' => '']),
        );

        $names = ['groups' => [8 => 'Super Users'], 'ranks' => [3 => 'Expert']];
        $this->assertSame('Super Users', P::label('params.access_post', '[8]', $names));
        $this->assertSame('—', P::label('params.access_post', '[]', $names));
        $this->assertSame('Expert', P::label('params.post_rank', '3', $names));
        $this->assertSame('—', P::label('params.post_rank', '0', $names));
    }
}
