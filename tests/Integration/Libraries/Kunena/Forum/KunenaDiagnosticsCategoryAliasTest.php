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

namespace Kunena\Tests\Integration\Libraries\Kunena\Forum;

use Kunena\Forum\Libraries\Forum\KunenaDiagnostics;
use Kunena\Tests\Integration\LibraryTestCase;
use ReflectionMethod;

/**
 * Diagnostics, "Categories whose alias points to something else": a category named "Inbox" of before the forum had an inbox. Its address
 * opens the inbox, and the check did not find it.
 */
final class KunenaDiagnosticsCategoryAliasTest extends LibraryTestCase
{
    public function testAnAliasWhichIsThePageOfTheForumIsFound(): void
    {
        foreach ([11 => 'inbox', 12 => 'Create', 13 => 'news', 14 => 'taken', 15 => 'no-row'] as $id => $alias) {
            $this->insertRow('#__kunena_categories', ['id' => $id, 'parentid' => 0, 'name' => $alias, 'alias' => $alias, 'icon' => '', 'description' => '', 'headerdesc' => '', 'topictemplate' => '', 'params' => '{}', 'channels' => 'THIS', 'accesstype' => 'joomla.level']);
        }

        foreach ([['inbox', 'catid', 11], ['Create', 'catid', 12], ['news', 'catid', 13], ['taken', 'catid', 99]] as [$alias, $type, $item]) {
            $this->insertRow('#__kunena_aliases', ['alias' => $alias, 'type' => $type, 'item' => $item, 'state' => 1]);
        }

        $query = (new ReflectionMethod(KunenaDiagnostics::class, 'query_categoryWrongAlias'))->invoke(null)->select('a.id')->where('a.id > 10')->order('a.id');

        $this->assertSame([11, 12, 14], array_map(intval(...), $this->getDBDriver()->setQuery($query)->loadColumn()));
    }
}
