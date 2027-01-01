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

namespace Kunena\Tests\Unit\Libraries\Kunena\Forum;

use Joomla\CMS\Factory;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\DatabaseQuery;
use Joomla\DI\Container;
use Kunena\Forum\Libraries\Forum\KunenaDiagnostics;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\Stub;
use ReflectionClass;

/**
 * The backend shows the rows of a failed check (issue #6245): the name of the check comes from the request, so only the names
 * of getList() are accepted, and at most ITEMS_LIMIT rows are loaded.
 */
final class KunenaDiagnosticsTest extends UnitTestCase
{
    public function testIsCheckAcceptsEveryCheckOfTheList(): void
    {
        foreach (KunenaDiagnostics::getList() as $name) {
            $this->assertTrue(KunenaDiagnostics::isCheck($name), $name);
        }
    }

    /**
     * Every method of a check belongs to a check of the list. A check which left the list kept its methods: the repair of
     * "ownerOrphaned" (replaced by topicsOwnersOrphaned) was a copy of the repair of the categories without a channel.
     */
    public function testEveryMethodOfACheckBelongsToACheckOfTheList(): void
    {
        $checks = KunenaDiagnostics::getList();

        foreach ((new ReflectionClass(KunenaDiagnostics::class))->getMethods() as $method) {
            if (preg_match('/^(?:query|fields|fix|repair|notice|delete)_(\w+)$/', $method->getName(), $match)) {
                $this->assertContains($match[1], $checks, $method->getName());
            }
        }
    }

    public static function notChecks(): array
    {
        return [
            'empty'            => [''],
            'unknown'          => ['nonsense'],
            'another case'     => ['AttachmentOrphaned'],
            'a query method'   => ['query_attachmentOrphaned'],
            'a fields method'  => ['fields_attachmentOrphaned'],
            'a delete method'  => ['delete_attachmentOrphaned'],
            'a path'           => ['../attachmentOrphaned'],
            'sql characters'   => ["attachmentOrphaned' OR 1=1 --"],
            'a trailing space' => ['attachmentOrphaned '],
        ];
    }

    #[DataProvider('notChecks')]
    public function testIsCheckRejectsAnyOtherName(string $name): void
    {
        $this->assertFalse(KunenaDiagnostics::isCheck($name));
    }

    public function testTheLimitOfTheItemsIsPositive(): void
    {
        $this->assertGreaterThan(0, KunenaDiagnostics::ITEMS_LIMIT);
    }

    public static function limits(): array
    {
        return [
            'the limit of the page' => [KunenaDiagnostics::ITEMS_LIMIT, KunenaDiagnostics::ITEMS_LIMIT],
            'another limit'         => [5, 5],
            'no limit'              => [null, 0],
        ];
    }

    /**
     * getItems() gives its limit to the database, and asks for all the rows without one.
     */
    #[DataProvider('limits')]
    public function testGetItemsAsksTheDatabaseForAtMostTheLimit(?int $limit, int $expected): void
    {
        $this->requireJoomla();

        $query = $this->createStub(DatabaseQuery::class);

        foreach (['select', 'from', 'leftJoin', 'where'] as $method) {
            $query->method($method)->willReturnSelf();
        }

        $limits = [];
        $db     = $this->createStub(DatabaseDriver::class);
        $db->method('createQuery')->willReturn($query);
        $db->method('setQuery')->willReturnCallback(
            function ($query, $offset = 0, $limit = 0) use (&$limits, $db): Stub {
                $limits[] = [$offset, $limit];

                return $db;
            },
        );
        $db->method('loadAssocList')->willReturn([['id' => 1, 'mesid' => 999999901]]);

        $saved              = Factory::$container;
        Factory::$container = (new Container())->set(DatabaseInterface::class, $db)->set('DatabaseDriver', $db);

        try {
            $rows = $limit === null
                ? KunenaDiagnostics::getItems('attachmentOrphaned')
                : KunenaDiagnostics::getItems('attachmentOrphaned', $limit);
        } finally {
            Factory::$container = $saved;
        }

        $this->assertSame([['id' => 1, 'mesid' => 999999901]], $rows);
        $this->assertSame([[0, $expected]], $limits);
    }

    public function testEveryCheckIsInOneGroupOfThePage(): void
    {
        $grouped = array_merge(...array_values(KunenaDiagnostics::getGroups()));

        $this->assertSame([], array_values(array_diff(KunenaDiagnostics::getList(), $grouped)), 'A check without a group.');
        $this->assertSame([], array_values(array_diff($grouped, KunenaDiagnostics::getList())), 'A group names a check which is not in the list.');
        $this->assertCount(\count($grouped), array_unique($grouped), 'A check is in two groups.');
    }

    public static function titleKeys(): array
    {
        return [
            'two words'           => ['categoryOrphaned', 'COM_KUNENA_DIAGNOSTICS_CHECK_CATEGORY_ORPHANED'],
            'four words'          => ['messageBodyMissingMessage', 'COM_KUNENA_DIAGNOSTICS_CHECK_MESSAGE_BODY_MISSING_MESSAGE'],
            'a word in lowercase' => ['thankyouOrphaned', 'COM_KUNENA_DIAGNOSTICS_CHECK_THANKYOU_ORPHANED'],
        ];
    }

    #[DataProvider('titleKeys')]
    public function testTheTitleKeyIsTheNameInCapitals(string $check, string $key): void
    {
        $this->assertSame($key, KunenaDiagnostics::titleKey($check));
    }

    public function testEveryCheckAndGroupHasItsText(): void
    {
        $strings = Files::languageFolder('src/admin/language/en-GB');

        foreach (KunenaDiagnostics::getList() as $check) {
            $this->assertArrayHasKey(KunenaDiagnostics::titleKey($check), $strings, "The title of the check $check.");
        }

        foreach (array_keys(KunenaDiagnostics::getGroups()) as $heading) {
            $this->assertArrayHasKey($heading, $strings, "The heading $heading.");
        }
    }

    public function testEveryCheckHasItsQuery(): void
    {
        foreach (KunenaDiagnostics::getList() as $check) {
            $this->assertTrue(method_exists(KunenaDiagnostics::class, 'query_' . $check), "The query of the check $check.");
        }
    }

    public function testACheckWhichIsCountedAgainCanBeFixed(): void
    {
        // A counter is fixed by Kunena's recount (repair_), not by one statement (fix_).
        foreach (['topicWrongCounts', 'categoryWrongCounts', 'userWrongPosts', 'topicShownEmpty'] as $check) {
            $this->assertTrue(KunenaDiagnostics::canFix($check), $check);
            $this->assertFalse(KunenaDiagnostics::canDelete($check), $check);
        }

        // A loop in the categories is for the administrator to undo: which parent is wrong is not known.
        $this->assertFalse(KunenaDiagnostics::canFix('categoryLoop'));
        $this->assertFalse(KunenaDiagnostics::canDelete('categoryLoop'));
    }
}
