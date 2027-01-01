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

namespace Kunena\Tests\Unit\Plugin\Kunena\Acl;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The last special rank of a section can be taken away: the list sends an empty value when nothing is chosen, else the save takes the plugin
 * for switched off and keeps the old ranks, and their members could still read the section. (The list needs the forms of Joomla: its code is read.)
 */
final class KunenaAccessAclNoSpecialRankTest extends UnitTestCase
{
    public function testTheListSendsAnEmptyValue(): void
    {
        $this->assertMatchesRegularExpression(
            '/\'<input type="hidden" name="params-kunena-rank\[special_ranks\]\[\]" value="">\' \. HTMLHelper::_\(\s*\'select\.genericlist\',\s*\$special,/',
            Files::read('src/plugins/plg_kunena_acl/src/Helper/KunenaAccessAcl.php'),
        );
    }
}
