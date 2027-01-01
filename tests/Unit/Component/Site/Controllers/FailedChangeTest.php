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

namespace Kunena\Tests\Unit\Component\Site\Controllers;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * A delete, restore or approval which could not be saved returns false: it was told as done, written in the moderation log and its mails were
 * sent. (The tasks need a whole site: their code is read.)
 */
final class FailedChangeTest extends UnitTestCase
{
    public static function controllers(): array
    {
        return [
            ['src/site/src/Controllers/Topic/TopicModerationTrait.php'],
            ['src/site/src/Controllers/TopicsController.php'],
            ['src/admin/src/Controller/TrashsController.php'],
        ];
    }

    #[DataProvider('controllers')]
    public function testTheResultIsRead(string $file): void
    {
        $this->assertSame(0, preg_match_all('/^ +\$(topic|message|target)->(publish|delete)\(.*\);/m', Files::read($file), $found), implode("\n", $found[0]));
    }

    public function testAFailedDeleteForGoodGoesBack(): void
    {
        $source = Files::read('src/site/src/Controllers/Topic/TopicModerationTrait.php');

        $this->assertSame(1, preg_match('/function permdelete\(\)(.*?)function approve\(\)/s', $source, $m));
        $this->assertMatchesRegularExpression('/isset\(\$url\) \? .* : \$this->setRedirectBack\(\);/', $m[1]);
    }
}
