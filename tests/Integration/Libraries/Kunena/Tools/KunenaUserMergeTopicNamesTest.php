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

namespace Kunena\Tests\Integration\Libraries\Kunena\Tools;

use Kunena\Forum\Libraries\Tools\KunenaUserMerge;
use Kunena\Tests\Integration\LibraryTestCase;

/**
 * The topics keep the name of the author of their first and last post beside his id, as the messages do: a merge changed the name of
 * the messages only, so the topics kept the name of the account which was merged away. The topic manager found them under it, and
 * the lists showed it once the other account was deleted.
 */
final class KunenaUserMergeTopicNamesTest extends LibraryTestCase
{
    protected array $settings = ['username' => 1];

    public function testTheTopicsGetTheNameOfTheOtherAccountToo(): void
    {
        $this->user(101);
        $this->user(102);
        $this->user(103);
        $this->insertRows('#__kunena_topics', [
            ['id' => 7, 'category_id' => 2, 'subject' => 'A', 'first_post_id' => 70, 'first_post_userid' => 101, 'first_post_guest_name' => 'user101', 'last_post_id' => 71, 'last_post_userid' => 103, 'last_post_guest_name' => 'user103'],
            ['id' => 8, 'category_id' => 2, 'subject' => 'B', 'first_post_id' => 80, 'first_post_userid' => 103, 'first_post_guest_name' => 'user103', 'last_post_id' => 81, 'last_post_userid' => 101, 'last_post_guest_name' => 'user101'],
        ]);
        $this->insertRow('#__kunena_messages', ['id' => 70, 'thread' => 7, 'catid' => 2, 'subject' => 'A', 'userid' => 101, 'name' => 'user101']);

        KunenaUserMerge::merge(101, 102);

        $this->assertSame('user102', $this->fetchAll('SELECT name FROM #__kunena_messages WHERE id = 70')[0]['name']);
        $this->assertSame(
            [['user102', 'user103'], ['user103', 'user102']],
            array_map(array_values(...), $this->fetchAll('SELECT first_post_guest_name, last_post_guest_name FROM #__kunena_topics ORDER BY id')),
        );
    }

    /**
     * A name of Joomla has room for more letters than the name on a message (255 bytes): the merge into such an account failed.
     */
    public function testALongNameIsCutAsTheOneOfANewPost(): void
    {
        $this->user(101);
        $this->user(102);
        $this->getDBDriver()->setQuery("UPDATE #__users SET username = '" . str_repeat('Ж', 150) . "' WHERE id = 102")->execute();
        $this->insertRow('#__kunena_messages', ['id' => 70, 'thread' => 7, 'catid' => 2, 'subject' => 'A', 'userid' => 101, 'name' => 'user101']);

        // As Joomla connects; the tests do not refuse a too long value.
        $mode = $this->fetchAll('SELECT @@SESSION.sql_mode AS m')[0]['m'];
        $this->getDBDriver()->setQuery("SET SESSION sql_mode = 'STRICT_TRANS_TABLES'")->execute();

        try {
            KunenaUserMerge::merge(101, 102);
        } finally {
            $this->getDBDriver()->setQuery("SET SESSION sql_mode = '$mode'")->execute();
        }

        $this->assertSame(str_repeat('Ж', 127), $this->fetchAll('SELECT name FROM #__kunena_messages WHERE id = 70')[0]['name']);
    }
}
