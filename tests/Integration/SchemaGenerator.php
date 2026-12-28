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

namespace Kunena\Tests\Integration;

use RuntimeException;

/**
 * The tables of Kunena for the tests of the database: the statements which the installer runs (src/admin/sql/install/mysql/create_tables.utf8.sql),
 * so the tests have the tables of a new forum, with the same types and lengths. They were made from schema/install.xml, which no installer
 * reads since Kunena 6: 32 columns had another type there.
 */
abstract class SchemaGenerator
{
    /**
     * The file of the tables, relative to the root of the project.
     */
    public const SCHEMA = 'src/admin/sql/install/mysql/create_tables.utf8.sql';

    /**
     * The statements of the tables.
     *
     * @return  array<string,string>  The statement of each table (with the prefix #__), by the name of the table without the prefix
     *                                (kunena_messages).
     */
    public static function tables(): array
    {
        static $tables = null;

        if ($tables === null) {
            $sql    = str_replace("\r\n", "\n", (string) file_get_contents(\dirname(__DIR__, 2) . '/' . self::SCHEMA));
            $tables = [];

            preg_match_all('/^CREATE TABLE IF NOT EXISTS `#__(\w+)`\s*\(.*?^\)[^;]*;/ms', $sql, $matches, PREG_SET_ORDER);

            foreach ($matches as [$statement, $name]) {
                $tables[$name] = rtrim($statement, ';');
            }

            // A table which is written in another way would be left out without a word.
            if (!$tables || \count($tables) !== preg_match_all('/^\s*CREATE\s+TABLE\b/mi', $sql)) {
                throw new RuntimeException('Not every table of ' . self::SCHEMA . ' is read.');
            }
        }

        return $tables;
    }

    /**
     * The columns of a table.
     *
     * @param   string  $table  The statement of the table.
     *
     * @return  string[]
     */
    public static function columns(string $table): array
    {
        preg_match_all('/^\s*`(\w+)`\s/m', substr($table, (int) strpos($table, '(')), $columns);

        return $columns[1];
    }

    /**
     * The columns of the primary key of a table.
     *
     * @param   string  $table  The statement of the table.
     *
     * @return  string[]
     */
    public static function primaryKey(string $table): array
    {
        if (preg_match('/^\s*PRIMARY KEY\s*\(([^\n]*)\)/mi', $table, $match)) {
            return array_map(static fn ($column): string => trim((string) preg_replace('/\(\d+\)/', '', $column), ' `'), explode(',', $match[1]));
        }

        return preg_match('/^\s*`(\w+)`[^\n]*PRIMARY KEY/mi', $table, $match) ? [$match[1]] : [];
    }
}
