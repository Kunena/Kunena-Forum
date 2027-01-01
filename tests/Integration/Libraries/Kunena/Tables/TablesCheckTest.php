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

namespace Kunena\Tests\Integration\Libraries\Kunena\Tables;

use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Tables\KunenaTable;
use Kunena\Forum\Libraries\Tables\KunenaUserCategories;
use Kunena\Forum\Libraries\Tables\KunenaUserTopics;
use Kunena\Forum\Libraries\Tables\TableKunenaAnnouncements;
use Kunena\Forum\Libraries\Tables\TableKunenaAttachments;
use Kunena\Forum\Libraries\Tables\TableKunenaPrivate;
use Kunena\Tests\Integration\LibraryTestCase;
use RuntimeException;

/**
 * What the tables refuse to save: a row of a user or a topic which is not there, or without the texts it needs.
 */
final class TablesCheckTest extends LibraryTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->user(20);
        $this->insertRow('#__kunena_topics', ['id' => 1, 'category_id' => 2, 'subject' => 'Topic', 'first_post_id' => 5]);
    }

    /**
     * @return  ?KunenaTable  The table, null when it refused the row.
     */
    private function check(string $class, array $row): ?KunenaTable
    {
        $table = new $class($this->getDBDriver());

        foreach ($row as $name => $value) {
            $table->{$name} = $value;
        }

        try {
            return $table->check() ? $table : null;
        } catch (RuntimeException) {
            return null;
        }
    }

    public function testARowOfAUserAndATopic(): void
    {
        $table = $this->check(KunenaUserTopics::class, ['user_id' => 20, 'topic_id' => 1, 'category_id' => 99]);

        $this->assertSame(2, (int) $table->category_id, 'the category is the one of the topic');
        $this->assertNull($this->check(KunenaUserTopics::class, ['user_id' => 99, 'topic_id' => 1]));
        $this->assertNull($this->check(KunenaUserTopics::class, ['user_id' => 20, 'topic_id' => 99]));
    }

    public function testARowOfAUserAndACategory(): void
    {
        $this->assertInstanceOf(KunenaTable::class, $this->check(KunenaUserCategories::class, ['user_id' => 20, 'category_id' => 0]), 'all the categories');
        $this->assertNull($this->check(KunenaUserCategories::class, ['user_id' => 99, 'category_id' => 0]));
        $this->assertNull($this->check(KunenaUserCategories::class, ['user_id' => 20, 'category_id' => 99]));
    }

    public function testAnAnnouncementNeedsATitleAndAShortText(): void
    {
        $row   = ['created_by' => 20, 'title' => ' News ', 'sdescription' => ' Short '];
        $table = $this->check(TableKunenaAnnouncements::class, $row);

        $this->assertSame(['News', 'Short', ''], [$table->title, $table->sdescription, $table->description]);
        $this->assertNotEmpty($table->created);
        $this->assertNull($this->check(TableKunenaAnnouncements::class, ['title' => ' '] + $row));
        $this->assertNull($this->check(TableKunenaAnnouncements::class, ['sdescription' => ''] + $row));
        $this->assertNull($this->check(TableKunenaAnnouncements::class, ['created_by' => 99] + $row));
    }

    /**
     * An announcement which is there keeps its author when he is gone (his account deleted): it was refused at every save, so it
     * could not be edited, published or unpublished any more, only deleted.
     */
    public function testAnAnnouncementOfAUserWhoIsGoneIsStillSaved(): void
    {
        $row   = ['id' => 7, 'created_by' => 99, 'title' => 'News', 'sdescription' => 'Short'];
        $table = $this->check(TableKunenaAnnouncements::class, $row);

        $this->assertInstanceOf(KunenaTable::class, $table);
        $this->assertSame(99, (int) $table->created_by);
    }

    public function testAPrivatePartNeedsASubjectAndATextOrAFile(): void
    {
        $row = ['subject' => ' Re ', 'body' => 'Text', 'params' => new Registry(['a' => 1])];

        $table = $this->check(TableKunenaPrivate::class, $row);

        $this->assertSame(['Re', '{"a":1}'], [$table->subject, $table->params]);
        $this->assertNotEmpty($table->created_at);
        $this->assertInstanceOf(KunenaTable::class, $this->check(TableKunenaPrivate::class, ['body' => '', 'attachments' => 1] + $row));
        $this->assertNull($this->check(TableKunenaPrivate::class, ['body' => ''] + $row));
        $this->assertNull($this->check(TableKunenaPrivate::class, ['subject' => ' '] + $row));

        // The title of an edited message is as it was typed: the column has 255 bytes, 127 letters of Cyrillic.
        $this->assertSame(str_repeat('Ж', 127), $this->check(TableKunenaPrivate::class, ['subject' => str_repeat('Ж', 200)] + $row)->subject);
    }

    public function testAnAttachmentNeedsItsFile(): void
    {
        // A file which every site has.
        $row   = ['userid' => 20, 'mesid' => 0, 'folder' => '/libraries/', 'filename' => 'bootstrap.php'];
        $table = $this->check(TableKunenaAttachments::class, $row);

        $this->assertSame(['libraries', 'bootstrap.php', md5_file(JPATH_ROOT . '/libraries/bootstrap.php'), filesize(JPATH_ROOT . '/libraries/bootstrap.php')], [$table->folder, $table->filename_real, $table->hash, $table->size]);
        $this->assertNull($this->check(TableKunenaAttachments::class, ['filename' => 'missing.php'] + $row));
        $this->assertNull($this->check(TableKunenaAttachments::class, ['filename' => ''] + $row));
        $this->assertNull($this->check(TableKunenaAttachments::class, ['folder' => '/'] + $row));
        $this->assertNull($this->check(TableKunenaAttachments::class, ['userid' => 99] + $row));
        $this->assertInstanceOf(KunenaTable::class, $this->check(TableKunenaAttachments::class, ['id' => 7, 'userid' => 99] + $row), 'the file of a user who is gone');
    }
    /**
     * The form does not limit the title, the column has 255 bytes: a longer one (also a shorter one in letters of more bytes) was an
     * error of the database, and the announcement was not saved.
     */
    public function testALongTitleOfAnAnnouncementIsCutToItsColumn(): void
    {
        foreach ([str_repeat('a', 300) => 255, str_repeat('ж', 200) => 254] as $title => $bytes) {
            $table = $this->check(TableKunenaAnnouncements::class, ['created_by' => 20, 'title' => $title, 'sdescription' => 'Short', 'description' => '', 'published' => 1, 'publish_up' => '1000-01-01 00:00:00', 'publish_down' => '1000-01-01 00:00:00', 'ordering' => 0, 'showdate' => 1]);
            $this->assertInstanceOf(KunenaTable::class, $table);

            $this->assertTrue($table->store());

            $saved = (string) $this->fetchAll('SELECT title FROM #__kunena_announcement WHERE id = ' . (int) $table->id)[0]['title'];

            $this->assertSame($bytes, \strlen($saved));
            $this->assertStringStartsWith($saved, (string) $title);
        }
    }
}
