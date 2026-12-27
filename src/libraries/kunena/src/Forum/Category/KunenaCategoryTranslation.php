<?php

/**
 * Kunena Component
 *
 * @package       Kunena.Framework
 * @subpackage    Forum.Category
 *
 * @copyright     Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license       https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link          https://www.kunena.org
 **/

namespace Kunena\Forum\Libraries\Forum\Category;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Multilanguage;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Throwable;

/**
 * The translations of the name and the descriptions of the categories, one row per category and language.
 *
 * @since   Kunena 8.0
 */
abstract class KunenaCategoryTranslation
{
    /**
     * The fields of a category which can be translated.
     *
     * @since   Kunena 8.0
     */
    public const array FIELDS = ['name', 'description', 'headerdesc'];

    /**
     * Remove the translations of a category.
     *
     * @param   int  $categoryId  The category.
     *
     * @return  void
     *
     * @since   Kunena 8.0
     */
    public static function delete(int $categoryId): void
    {
        $db    = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->createQuery()
            ->delete($db->quoteName('#__kunena_categories_translations'))
            ->where($db->quoteName('category_id') . ' = :id')
            ->bind(':id', $categoryId, ParameterType::INTEGER);

        try {
            $db->setQuery($query)->execute();
        } catch (Exception) {
            // The table is not there yet.
        }
    }

    /**
     * All the translations of a category.
     *
     * @param   int  $categoryId  The category.
     *
     * @return  array  Rows (name, description, headerdesc) by language code.
     *
     * @since   Kunena 8.0
     */
    public static function getAll(int $categoryId): array
    {
        $db    = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->createQuery()
            ->select($db->quoteName(['language', 'name', 'description', 'headerdesc']))
            ->from($db->quoteName('#__kunena_categories_translations'))
            ->where($db->quoteName('category_id') . ' = :id')
            ->bind(':id', $categoryId, ParameterType::INTEGER);

        try {
            return (array) $db->setQuery($query)->loadObjectList('language');
        } catch (Exception) {
            return [];
        }
    }

    /**
     * Show a category in a language, for an e-mail to a reader of that language: the category has the texts of the page, so the e-mail had
     * the name in the language of the author of the post. Without a translation it has its own texts.
     *
     * @param   KunenaCategory  $category  The category.
     * @param   string          $language  The language code.
     *
     * @return  void
     *
     * @since   Kunena 8.0
     */
    public static function show(KunenaCategory $category, string $language): void
    {
        static $translations = [];

        // The task which sends the queue runs outside of the site too: there KunenaMultilanguage::isEnabled() is off.
        try {
            $enabled = Multilanguage::isEnabled();
        } catch (Throwable) {
            $enabled = false;
        }

        if (!$enabled) {
            return;
        }

        $translations[$language] ??= self::loadLanguage($language);
        $category->removeTranslation();
        $category->applyTranslation($translations[$language][(int) $category->id] ?? null);
    }

    /**
     * The translations in a language, of all the categories.
     *
     * @param   string  $language  The language code.
     *
     * @return  array  Rows (name, description, headerdesc) by category id.
     *
     * @since   Kunena 8.0
     */
    public static function loadLanguage(string $language): array
    {
        $db    = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->createQuery()
            ->select($db->quoteName(['category_id', 'name', 'description', 'headerdesc']))
            ->from($db->quoteName('#__kunena_categories_translations'))
            ->where($db->quoteName('language') . ' = :language')
            ->bind(':language', $language);

        try {
            return (array) $db->setQuery($query)->loadObjectList('category_id');
        } catch (Exception) {
            // The table is not there yet (the extension was not updated).
            return [];
        }
    }

    /**
     * Save the translations of a category: a language with nothing filled in has no row.
     *
     * @param   int    $categoryId     The category.
     * @param   array  $translations   Posted values, by language code: name, description and headerdesc.
     * @param   array  $languages      The language codes which may be saved (the content languages).
     *
     * @return  void
     *
     * @since   Kunena 8.0
     */
    public static function save(int $categoryId, array $translations, array $languages): void
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);

        foreach ($languages as $language) {
            $row = (array) ($translations[$language] ?? []);

            $values = [];

            foreach (self::FIELDS as $field) {
                $values[$field] = trim((string) ($row[$field] ?? ''));
            }

            // A TINYTEXT column (255 bytes), cut at a character as the name of the category: the strict database refused a longer
            // name after the old translation was deleted, so the language lost it and the languages after it were not saved.
            if (\strlen($values['name']) > 255) {
                $values['name'] = mb_strcut($values['name'], 0, 255, 'UTF-8');
            }

            $delete = $db->createQuery()
                ->delete($db->quoteName('#__kunena_categories_translations'))
                ->where($db->quoteName('category_id') . ' = :id')
                ->where($db->quoteName('language') . ' = :language')
                ->bind(':id', $categoryId, ParameterType::INTEGER)
                ->bind(':language', $language);
            $db->setQuery($delete)->execute();

            if ($values['name'] === '' && $values['description'] === '' && $values['headerdesc'] === '') {
                continue;
            }

            $insert = $db->createQuery()
                ->insert($db->quoteName('#__kunena_categories_translations'))
                ->columns($db->quoteName(['category_id', 'language', 'name', 'description', 'headerdesc']))
                ->values(':id, :language, :name, :description, :headerdesc')
                ->bind(':id', $categoryId, ParameterType::INTEGER)
                ->bind(':language', $language)
                ->bind(':name', $values['name'])
                ->bind(':description', $values['description'])
                ->bind(':headerdesc', $values['headerdesc']);
            $db->setQuery($insert)->execute();
        }
    }
}
