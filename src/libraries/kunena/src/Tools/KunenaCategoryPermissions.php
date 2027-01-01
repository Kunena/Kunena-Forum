<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Framework
 * @subpackage      Tools
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Libraries\Tools;

\defined('_JEXEC') or die();

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Kunena\Forum\Libraries\Access\KunenaAccess;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Throwable;

/**
 * The access of one category given to others (tool "Copy category permissions"): who may read (the access level or the
 * groups of Joomla), and optionally its moderators, after a preview of what changes. The Access overview shows the
 * differences; this removes them without editing each category.
 *
 * @since   Kunena 8.0
 */
class KunenaCategoryPermissions
{
    /**
     * The fields of the access of a category.
     *
     * @since   Kunena 8.0
     */
    public const FIELDS = ['accesstype', 'access', 'pubAccess', 'pubRecurse', 'adminAccess', 'adminRecurse'];

    /**
     * The rights which are kept in the parameters of a category, by the start of the type of its access (the plugins Joomla and ACL): the
     * groups which may post and reply; the ranks. A category without a value has the default of the plugin.
     *
     * @since   Kunena 8.0
     */
    public const PARAMS = [
        'joomla.'     => ['access_post' => [2, 6, 8], 'access_reply' => [2, 6, 8]],
        'kunena.rank' => ['special_ranks' => [], 'post_rank' => 0, 'reply_rank' => 0],
    ];

    /**
     * The fields of a category which another one would get: field => [from, to].
     *
     * @param   array  $source  The category to copy.
     * @param   array  $target  The category which gets them.
     *
     * @return  array<string, array{from: string, to: string}>
     *
     * @since   Kunena 8.0
     */
    public static function differences(array $source, array $target): array
    {
        $changes = [];

        foreach (self::FIELDS as $field) {
            $from = (string) ($target[$field] ?? '');
            $to   = (string) ($source[$field] ?? '');

            if ($from !== $to) {
                $changes[$field] = ['from' => $from, 'to' => $to];
            }
        }

        // A section has no posts. (The groups which may post and the ranks were not copied, and the page said "the same access already".)
        if (isset($source['parentid'], $target['parentid']) && (int) $source['parentid'] > 0 && (int) $target['parentid'] > 0) {
            foreach (self::PARAMS as $type => $params) {
                if (str_starts_with((string) ($source['accesstype'] ?? ''), $type)) {
                    foreach ($params as $name => $default) {
                        $changes += self::paramChange($name, $source, $target, $default);
                    }
                }
            }
        }

        return $changes;
    }

    /**
     * The change of a parameter: ['params.<name>' => from and to, a list of ids or a number as JSON], or nothing.
     *
     * @param   string     $name     The parameter.
     * @param   array      $source   The row of the category to copy from.
     * @param   array      $target   The row of the category to copy to.
     * @param   int[]|int  $default  The value of a category without one.
     *
     * @since   Kunena 8.0
     */
    private static function paramChange(string $name, array $source, array $target, array|int $default): array
    {
        $value = static function (array $row) use ($name, $default): string {
            $params = json_decode((string) ($row['params'] ?? ''), true);
            $value  = \is_array($params) ? ($params[$name] ?? $default) : $default;

            if (!\is_array($default)) {
                return (string) (int) (\is_scalar($value) ? $value : 0);
            }

            $ids = array_values(array_unique(array_filter(array_map(intval(...), (array) $value))));
            sort($ids);

            return (string) json_encode($ids);
        };

        [$from, $to] = [$value($target), $value($source)];

        return $from === $to ? [] : ['params.' . $name => ['from' => $from, 'to' => $to]];
    }

    /**
     * The title of a field on the page.
     *
     * @param   string  $field  A field of FIELDS, or params.<name>.
     *
     * @since   Kunena 8.0
     */
    public static function title(string $field): string
    {
        $key = match ($field) {
            'params.access_post'     => 'PLG_KUNENA_JOOMLA_ACCESS_GROUPS_POST_TITLE',
            'params.access_reply'    => 'PLG_KUNENA_JOOMLA_ACCESS_GROUPS_REPLY_TITLE',
            'params.special_ranks'   => 'PLG_KUNENA_ACL_SPECIAL_TITLE',
            'params.post_rank'       => 'PLG_KUNENA_ACL_POST_TITLE',
            'params.reply_rank'      => 'PLG_KUNENA_ACL_REPLY_TITLE',
            'params.moderatorGroups' => 'COM_KUNENA_CATEGORY_MODERATOR_GROUPS',
            default                  => 'COM_KUNENA_TOOLS_COPYPERMS_FIELD_' . strtoupper($field),
        };

        // The texts of the form of the category, which are of the plugins.
        if (str_starts_with($key, 'PLG_')) {
            $plugin   = str_starts_with($key, 'PLG_KUNENA_ACL_') ? 'acl' : 'joomla';
            $language = Factory::getApplication()->getLanguage();

            foreach (['', '.sys'] as $file) {
                $language->load('plg_kunena_' . $plugin . $file, JPATH_ADMINISTRATOR)
                    || $language->load('plg_kunena_' . $plugin . $file, JPATH_PLUGINS . '/kunena/' . $plugin);
            }
        }

        return rtrim(Text::_($key), ':');
    }

    /**
     * The moderators which a category gets and loses.
     *
     * @param   int[]  $source  The moderators of the category to copy.
     * @param   int[]  $target  The moderators of the category which gets them.
     *
     * @return  array{add: int[], remove: int[]}
     *
     * @since   Kunena 8.0
     */
    public static function moderatorChanges(array $source, array $target): array
    {
        $source = array_values(array_unique(array_map(intval(...), $source)));
        $target = array_values(array_unique(array_map(intval(...), $target)));

        return ['add' => array_values(array_diff($source, $target)), 'remove' => array_values(array_diff($target, $source))];
    }

    /**
     * The names of the access levels and the user groups of this site, and of users, to show the values.
     *
     * @param   int[]  $users  The users to name.
     *
     * @return  array{levels: array<int, string>, groups: array<int, string>, users: array<int, string>}
     *
     * @since   Kunena 8.0
     */
    public static function namesOnSite(array $users): array
    {
        $db     = Factory::getContainer()->get('DatabaseDriver');
        $levels = (array) $db->setQuery($db->createQuery()->select($db->quoteName(['id', 'title']))->from($db->quoteName('#__viewlevels')))->loadAssocList('id', 'title');
        $groups = (array) $db->setQuery($db->createQuery()->select($db->quoteName(['id', 'title']))->from($db->quoteName('#__usergroups')))->loadAssocList('id', 'title');
        $names  = [];
        $users  = array_values(array_filter(array_map(intval(...), $users)));

        if ($users !== []) {
            $query = $db->createQuery()->select($db->quoteName(['id', 'username']))->from($db->quoteName('#__users'))->whereIn($db->quoteName('id'), $users);
            $names = (array) $db->setQuery($query)->loadAssocList('id', 'username');
        }

        $ranks = array_map(
            static fn ($title) => Text::_((string) $title),
            (array) $db->setQuery($db->createQuery()->select($db->quoteName(['rankId', 'rankTitle']))->from($db->quoteName('#__kunena_ranks')))->loadAssocList('rankId', 'rankTitle'),
        );

        return ['levels' => $levels, 'groups' => $groups, 'users' => $names, 'ranks' => $ranks];
    }

    /**
     * The value of a field of the access as people read it.
     *
     * @param   string                             $field  The field (FIELDS).
     * @param   string                             $value  The value.
     * @param   array<string, array<int, string>>  $names  namesOnSite().
     *
     * @since   Kunena 8.0
     */
    public static function label(string $field, string $value, array $names): string
    {
        $list = static fn (array $titles): string => implode(', ', array_map(static fn ($id): string => (string) ($titles[(int) $id] ?? '#' . $id), (array) json_decode($value, true))) ?: '—';

        return match ($field) {
            'params.access_post', 'params.access_reply', 'params.moderatorGroups' => $list((array) ($names['groups'] ?? [])),
            'params.special_ranks', 'params.post_rank', 'params.reply_rank'       => (int) $value === 0 && $value === '0' ? '—' : $list((array) ($names['ranks'] ?? [])),
            'access'                                                              => (string) ($names['levels'][(int) $value] ?? '#' . $value),
            'pubAccess', 'adminAccess'                                            => (int) $value > 0 ? (string) ($names['groups'][(int) $value] ?? '#' . $value) : '—',
            'pubRecurse', 'adminRecurse'                                          => (int) $value ? '✓' : '✗',
            default                                                               => $value,
        };
    }

    /**
     * The moderators of categories of this site (not the global ones): category => user ids.
     *
     * @param   int[]  $ids  The categories.
     *
     * @return  array<int, int[]>
     *
     * @since   Kunena 8.0
     */
    public static function moderatorsOnSite(array $ids): array
    {
        $ids = array_values(array_filter(array_map(intval(...), $ids)));

        if ($ids === []) {
            return [];
        }

        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->createQuery()
            ->select($db->quoteName(['category_id', 'user_id']))
            ->from($db->quoteName('#__kunena_user_categories'))
            ->where($db->quoteName('role') . ' = 1')
            ->whereIn($db->quoteName('category_id'), $ids);
        $list = array_fill_keys($ids, []);

        foreach ((array) $db->setQuery($query)->loadAssocList() as $row) {
            $list[(int) $row['category_id']][] = (int) $row['user_id'];
        }

        return $list;
    }

    /**
     * What copying a category to others changes on this site.
     *
     * @param   array  $rows        The categories (KunenaCategoryTransfer::rowsOnSite()), by id.
     * @param   int    $source      The category to copy.
     * @param   int[]  $targets     The categories which get its access.
     * @param   bool   $moderators  Copy the moderators too.
     *
     * @return  array<int, array{fields: array, add: int[], remove: int[]}>  Only the categories which change.
     *
     * @since   Kunena 8.0
     */
    public static function previewOnSite(array $rows, int $source, array $targets, bool $moderators): array
    {
        if (!isset($rows[$source])) {
            return [];
        }

        $targets = array_values(array_filter(array_unique(array_map(intval(...), $targets)), static fn (int $id): bool => $id !== $source && isset($rows[$id])));
        $mods    = $moderators ? self::moderatorsOnSite(array_merge([$source], $targets)) : [];
        $preview = [];

        foreach ($targets as $id) {
            $fields  = self::differences($rows[$source], $rows[$id]);

            // The members of these groups moderate the category, as the chosen users.
            if ($moderators) {
                $fields += self::paramChange('moderatorGroups', $rows[$source], $rows[$id], []);
            }

            $changes = $moderators ? self::moderatorChanges($mods[$source] ?? [], $mods[$id] ?? []) : ['add' => [], 'remove' => []];

            if ($fields || $changes['add'] || $changes['remove']) {
                $preview[$id] = ['fields' => $fields] + $changes;
            }
        }

        return $preview;
    }

    /**
     * Copies the access of a category of this site to others.
     *
     * @param   int    $source      The category to copy.
     * @param   int[]  $targets     The categories which get its access.
     * @param   bool   $moderators  Copy the moderators too.
     *
     * @return  array{changed: int, failed: int}
     *
     * @since   Kunena 8.0
     */
    public static function copyOnSite(int $source, array $targets, bool $moderators): array
    {
        $rows    = array_column(KunenaCategoryTransfer::rowsOnSite(), null, 'id');
        $preview = self::previewOnSite($rows, $source, $targets, $moderators);
        $access  = KunenaAccess::getInstance();
        $result  = ['changed' => 0, 'failed' => 0];

        foreach ($preview as $id => $change) {
            try {
                $category = KunenaCategoryHelper::get($id);

                // Another administrator has it open: the save of his form would put the old access back.
                if ($category->isCheckedOut((int) KunenaUserHelper::getMyself()->userid)) {
                    $result['failed']++;

                    continue;
                }

                foreach ($change['fields'] as $field => $values) {
                    if (str_starts_with($field, 'params.')) {
                        // Nobody is a list with an empty value, as the form of the category stores it.
                        $value = json_decode($values['to'], true);
                        $category->params->set(substr($field, 7), $value === [] ? [''] : $value);

                        continue;
                    }

                    $category->{$field} = $values['to'];
                }

                $ok = !$change['fields'] || $category->save();

                foreach ($change['add'] as $user) {
                    $ok = $access->setModerator($category, $user, true) && $ok;
                }

                foreach ($change['remove'] as $user) {
                    $ok = $access->setModerator($category, $user, false) && $ok;
                }
            } catch (Throwable) {
                $ok = false;
            }

            $result[$ok ? 'changed' : 'failed']++;
        }

        $access->clearCache();

        return $result;
    }
}
