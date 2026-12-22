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

namespace Kunena\Tests\Unit\Codebase;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use SimpleXMLElement;

/**
 * The changes of the database of a new forum (the file of the tables) are in the file of the upgrade too.
 */
class UpgradeXmlTest extends UnitTestCase
{
    /**
     * The recipients of a queued notification are kept in a mediumtext: a text holds 64 KB, about 530 recipients, so the notification
     * of a topic with more subscribers was not queued (nobody got it, the author got an error). 7.1.2 was released with the text: its
     * forums get the change from a block with a later version.
     */
    public function testTheRecipientsOfAQueuedNotificationFitAMediumtext(): void
    {
        $install = Files::read('src/admin/sql/install/mysql/create_tables.utf8.sql');

        $this->assertSame(1, preg_match('/CREATE TABLE IF NOT EXISTS `#__kunena_notifications_mailsqueue`(.*?);/s', $install, $table));
        $this->assertMatchesRegularExpression('/`emailListJson`\s+mediumtext NOT NULL/', $table[1]);
        $this->assertMatchesRegularExpression('/`sentusers`\s+mediumtext NOT NULL/', $table[1]);

        $xml     = new SimpleXMLElement(Files::read('src/admin/install/kunena.install.upgrade.xml'));
        $queries = [];

        foreach ($xml->upgrade[0] as $version) {
            $number = (string) $version['version'];

            if ($number !== '@' . 'kunenaversion' . '@' && version_compare(strtolower($number), '7.1.2', '>')) {
                foreach ($version->query as $query) {
                    $queries[] = (string) $query;
                }
            }
        }

        $alter = 'ALTER TABLE `#__kunena_notifications_mailsqueue` MODIFY `emailListJson` mediumtext NOT NULL, MODIFY `sentusers` mediumtext NOT NULL';

        $this->assertContains($alter, $queries);
    }
}
