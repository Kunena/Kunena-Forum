<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Framework
 * @subpackage      Installer
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Libraries\Installer;

use UnexpectedValueException;

\defined('_JEXEC') or die();

/**
 * The extensions of kunena.org which fit this Kunena, from the JSON list of its extensions directory (view=releases), for the
 * page Kunena > Plugins > Install: one entry per extension, its newest release, and whether it is installed here.
 *
 * Only Kunena's own extensions (official=1) of the series of this Kunena: a release made for "7.1, 8.0" fits Kunena 8.0, and a
 * release without Kunena versions (the language package of 8.0) fits when its own version is of the series. Kunena itself
 * is left out: its update comes through the updates of Joomla.
 *
 * @since   Kunena 8.0
 */
final class KunenaExtensionCatalog
{
    /**
     * The list of kunena.org: the newest release of each of Kunena's own extensions.
     *
     * @since   Kunena 8.0
     */
    public const string FEED_URL = 'https://www.kunena.org/index.php?option=com_kunenaextensions&view=releases&format=json&official=1&latest=1&limit=100';

    /**
     * The types the installer of Joomla installs from an address (Kunena > Plugins > Install). A template of Kunena is not one of
     * them: the template manager of Kunena lists and installs those (Kunena > Templates).
     *
     * @since   Kunena 8.0
     */
    public const array INSTALLABLE = ['component', 'module', 'plugin', 'package', 'language', 'library', 'file'];

    /**
     * The order of the types in the list.
     *
     * @since   Kunena 8.0
     */
    private const array TYPE_ORDER = ['plugin' => 1, 'module' => 2, 'component' => 3, 'package' => 4, 'language' => 5, 'library' => 6, 'file' => 7, 'template' => 8];

    /**
     * The extensions of the list which fit this Kunena, by type, then by title.
     *
     * Each entry: id, title, summary, type, element, folder, version, stability, security, date, page (its address on
     * kunena.org), thumbnail (the address of its picture on kunena.org, '' without one or on another host), download (the
     * address of its file, '' when it may not be installed from here: a paid extension, an address on another host than the
     * list) and paid. The list of the plugins keeps the types of INSTALLABLE, the template manager
     * the templates.
     *
     * @param   string  $json     The answer of the list.
     * @param   string  $series   The series of this Kunena: '8.0'.
     * @param   string  $feedUrl  The address of the list: a file is taken only from its host, over https.
     *
     * @return  array<int, array<string, mixed>>
     *
     * @since   Kunena 8.0
     */
    public static function parse(string $json, string $series, string $feedUrl = self::FEED_URL): array
    {
        $data = json_decode($json, true);

        if (!\is_array($data) || !\is_array($data['releases'] ?? null)) {
            throw new UnexpectedValueException('The list of the extensions of kunena.org could not be read.');
        }

        $host    = strtolower((string) parse_url($feedUrl, PHP_URL_HOST));
        $entries = [];

        foreach ($data['releases'] as $release) {
            $extension = \is_array($release) && \is_array($release['extension'] ?? null) ? $release['extension'] : null;

            if (!$extension || empty($extension['official'])) {
                continue;
            }

            $id      = (int) ($extension['id'] ?? 0);
            $element = (string) ($extension['element'] ?? '');
            $type    = (string) ($extension['type'] ?? '');
            $version = (string) ($release['version'] ?? '');

            if ($id <= 0 || $version === '' || $element === 'pkg_kunena') {
                continue;
            }

            if (!self::fits((string) ($release['kunena'] ?? ''), $version, $series)) {
                continue;
            }

            // The newest release of the extension: the list gives one with latest=1, an older list gave all of them.
            if (isset($entries[$id]) && version_compare($entries[$id]['version'], $version, '>=')) {
                continue;
            }

            $paid     = !empty($extension['paid']);
            $download = (string) ($release['download'] ?? '');

            if ($paid || !self::isOnHost($download, $host)) {
                $download = '';
            }

            $page      = (string) ($release['url'] ?? '');
            $thumbnail = (string) ($extension['thumbnail'] ?? '');

            $entries[$id] = [
                'id'        => $id,
                'title'     => (string) ($extension['title'] ?? ''),
                'summary'   => (string) ($extension['summary'] ?? ''),
                'type'      => $type,
                'element'   => $element,
                'folder'    => (string) ($extension['folder'] ?? ''),
                'version'   => $version,
                'stability' => (string) ($release['stability'] ?? 'stable'),
                'security'  => !empty($release['security']),
                'date'      => (string) ($release['date'] ?? ''),
                'page'      => self::isOnHost($page, $host) ? $page : '',
                'thumbnail' => self::isOnHost($thumbnail, $host) ? $thumbnail : '',
                'download'  => $download,
                'paid'      => $paid,
            ];
        }

        $entries = array_values($entries);

        usort(
            $entries,
            static fn (array $a, array $b): int => [self::TYPE_ORDER[$a['type']] ?? 9, strtolower($a['title'])]
                <=> [self::TYPE_ORDER[$b['type']] ?? 9, strtolower($b['title'])]
        );

        return $entries;
    }

    /**
     * Whether a release fits the series of this Kunena.
     *
     * @param   string  $kunenaVersions  The Kunena versions of the release: '7.1, 8.0', '8.x', '6.x' or ''.
     * @param   string  $version         The version of the release, for a release without Kunena versions.
     * @param   string  $series          The series of this Kunena: '8.0' (a longer version is cut to it).
     *
     * @return  boolean
     *
     * @since   Kunena 8.0
     */
    public static function fits(string $kunenaVersions, string $version, string $series): bool
    {
        if (!preg_match('/^(\d+)\.(\d+)/', $series, $m)) {
            return false;
        }

        // $m: the matches of preg_match(), an array.
        /** @noinspection SuspiciousAssignmentsInspection */
        [, $major, $minor] = $m;
        $tokens            = preg_split('/[\s,\/;]+/', strtolower(trim($kunenaVersions)), -1, PREG_SPLIT_NO_EMPTY);

        if (!$tokens) {
            return (bool) preg_match('/^' . $major . '\.' . $minor . '(\.|-|$)/', $version);
        }

        foreach ($tokens as $token) {
            // 8.0, 8.0.x, 8.0.2, 8.x, 8
            if (preg_match('/^' . $major . '(\.x|\.' . $minor . '(\.[\dx]+)?)?$/', $token)) {
                return true;
            }
        }

        return false;
    }

    /**
     * What the list offers for an extension: 'install' (not here), 'update' (an older version here) or 'installed'.
     *
     * @param   string|null  $installed  The version installed here, null when the extension is not installed.
     * @param   string       $latest     The version of the list.
     *
     * @return  string
     *
     * @since   Kunena 8.0
     */
    public static function status(?string $installed, string $latest): string
    {
        if ($installed === null) {
            return 'install';
        }

        return version_compare(self::comparable($installed), self::comparable($latest), '<') ? 'update' : 'installed';
    }

    /**
     * The key under which an extension is found among the extensions of Joomla: the element, and the group of a plugin.
     *
     * @param   string  $type     The type of the list (a language package is a package of Joomla).
     * @param   string  $element  The element.
     * @param   string  $folder   The group of a plugin.
     *
     * @return  string
     *
     * @since   Kunena 8.0
     */
    public static function key(string $type, string $element, string $folder = ''): string
    {
        return strtolower($type === 'plugin' ? 'plugin:' . $folder . ':' . $element : $element);
    }

    /**
     * A version as version_compare() orders it: "8.0.0-DEV" is older than "8.0.0-BETA1", and "1.0" the same as "1.0.0".
     *
     * @param   string  $version  The version.
     *
     * @return  string
     *
     * @since   Kunena 8.0
     */
    private static function comparable(string $version): string
    {
        $version = strtolower(trim($version));

        // A number of two parts gets its third: version_compare('1.0', '1.0.0') says older.
        $version = preg_replace('/^(\d+\.\d+)(?=$|[^\d.])/', '$1.0', $version);

        return $version;
    }

    /**
     * Whether a file may be installed from an address: one on the host of the list, over https. The template manager checks the
     * address it is sent with it.
     *
     * @param   string  $url      The address of the file.
     * @param   string  $feedUrl  The address of the list.
     *
     * @return  boolean
     *
     * @since   Kunena 8.0
     */
    public static function allowsDownload(string $url, string $feedUrl = self::FEED_URL): bool
    {
        return self::isOnHost($url, strtolower((string) parse_url($feedUrl, PHP_URL_HOST)));
    }

    /**
     * Whether an address is on the host of the list, over https.
     *
     * @param   string  $url   The address.
     * @param   string  $host  The host of the list.
     *
     * @return  boolean
     *
     * @since   Kunena 8.0
     */
    private static function isOnHost(string $url, string $host): bool
    {
        $parts = parse_url($url);

        return $host !== '' && \is_array($parts) && strtolower($parts['scheme'] ?? '') === 'https'
            && strtolower($parts['host'] ?? '') === $host && !isset($parts['user']) && !isset($parts['pass']);
    }
}
