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

use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Forum\KunenaForum;
use ReflectionMethod;
use Throwable;

/**
 * The settings of the forum which differ from the defaults (tool "Settings snapshot"): seen at once, saved to a file and put
 * on another site (from a test site to the live one) after a preview of what changes. The keys and passwords of services
 * and the e-mail address of the forum stay on their site: they are never in the file and never taken from one.
 *
 * @since   Kunena 8.0
 */
class KunenaSettingsSnapshot
{
    /**
     * The settings which stay on their site: their name matches this pattern, or they are in SITE. The Cert ID of eBay is its client
     * secret (it was shown, downloaded and kept in the history in clear).
     *
     * @since   Kunena 8.0
     */
    public const SECRET = '/key|secret|password|token|certid/i';

    /**
     * The settings of the site itself.
     *
     * @since   Kunena 8.0
     */
    public const SITE = ['email'];

    /**
     * The largest file which is read (bytes).
     *
     * @since   Kunena 8.0
     */
    public const MAX_FILE = 512 * 1024;

    /**
     * Does a setting stay on its site?
     *
     * @param   string  $name  The setting.
     *
     * @return  boolean
     *
     * @since   Kunena 8.0
     */
    public static function isPrivate(string $name): bool
    {
        return \in_array($name, self::SITE, true) || preg_match(self::SECRET, $name) === 1;
    }

    /**
     * A value as it is compared: the settings keep "1", 1 and true for the same.
     *
     * @param   mixed  $value  The value.
     *
     * @return  string
     *
     * @since   Kunena 8.0
     */
    public static function normal(mixed $value): string
    {
        if (\is_bool($value)) {
            return $value ? '1' : '0';
        }

        // The choices of a list with several choices (latestCategory, rssIncludedCategories...): their default is "0", the value
        // ["0"] was "changed" in every export.
        if (self::isList($value)) {
            return implode(',', array_map(static fn ($item) => trim((string) $item), $value));
        }

        if (\is_array($value) || \is_object($value)) {
            return (string) json_encode($value);
        }

        return trim((string) $value);
    }

    /**
     * The settings which differ from their default, the private ones left out.
     *
     * @param   array  $current   name => value.
     * @param   array  $defaults  name => default.
     *
     * @return  array<string, array{value: mixed, default: string}>
     *
     * @since   Kunena 8.0
     */
    public static function changed(array $current, array $defaults): array
    {
        $changed = [];

        foreach ($defaults as $name => $default) {
            $name = (string) $name;

            if (!\array_key_exists($name, $current) || self::isPrivate($name)) {
                continue;
            }

            if (self::normal($current[$name]) !== self::normal($default)) {
                $changed[$name] = ['value' => $current[$name], 'default' => (string) $default];
            }
        }

        ksort($changed);

        return $changed;
    }

    /**
     * The file of a snapshot.
     *
     * @param   array   $settings  name => value.
     * @param   string  $version   The version of Kunena.
     * @param   string  $date      The date.
     *
     * @return  string  JSON.
     *
     * @since   Kunena 8.0
     */
    public static function export(array $settings, string $version, string $date): string
    {
        $settings = array_filter($settings, static fn ($name) => !self::isPrivate((string) $name), ARRAY_FILTER_USE_KEY);
        ksort($settings);

        return (string) json_encode(['kunena' => $version, 'date' => $date, 'settings' => $settings], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * The settings of a file of a snapshot.
     *
     * @param   string  $json  The file.
     *
     * @return  array|null  name => value, null when it is no snapshot.
     *
     * @since   Kunena 8.0
     */
    public static function read(string $json): ?array
    {
        if (\strlen($json) > self::MAX_FILE) {
            return null;
        }

        $data = json_decode($json, true);

        if (!\is_array($data) || !isset($data['kunena']) || !\is_array($data['settings'] ?? null)) {
            return null;
        }

        // Plain values, and the lists of plain values of the settings with several choices (an export has them: they were dropped
        // without a word, neither changed nor "ignored").
        return array_filter($data['settings'], static fn ($value) => \is_scalar($value) || $value === null || self::isList($value));
    }

    /**
     * A list of plain values: the value of a setting with several choices.
     *
     * @param   mixed  $value  The value.
     *
     * @return  boolean
     *
     * @since   Kunena 8.0
     */
    public static function isList(mixed $value): bool
    {
        return \is_array($value) && array_is_list($value) && $value === array_filter($value, 'is_scalar');
    }

    /**
     * What a snapshot changes: the settings of this site which it gives another value, and the names it gives which this
     * site does not know or keeps private.
     *
     * @param   array  $import   name => value of the file.
     * @param   array  $current  name => value of this site.
     * @param   array  $ranges   name => [min, max] of the number fields (rangesOf()): a value which does not fit is ignored.
     *
     * @return  array{changes: array<string, array{from: mixed, to: mixed}>, ignored: string[]}
     *
     * @since   Kunena 8.0
     */
    public static function preview(array $import, array $current, array $ranges = []): array
    {
        $changes = [];
        $ignored = [];

        foreach ($import as $name => $value) {
            $name = (string) $name;

            if (!\array_key_exists($name, $current) || self::isPrivate($name) || !self::inRange($value, $ranges[$name] ?? null) || self::isMissingTemplate($name, $value)) {
                $ignored[] = $name;

                continue;
            }

            if (self::normal($current[$name]) !== self::normal($value)) {
                $changes[$name] = ['from' => $current[$name], 'to' => $value];
            }
        }

        ksort($changes);
        sort($ignored);

        return ['changes' => $changes, 'ignored' => $ignored];
    }

    /**
     * Whether the value is a default template which this site does not have: the forum fell back to Agora, its own template was no longer
     * used, and the list of the templates had no default (the button there refuses such a template too).
     *
     * @param   string  $name   The setting.
     * @param   mixed   $value  The value of the file.
     *
     * @return  boolean
     *
     * @since   Kunena 8.0
     */
    public static function isMissingTemplate(string $name, mixed $value): bool
    {
        return $name === 'template'
            && (!\is_string($value) || preg_match('/^[\w\-]+$/', $value) !== 1 || !is_file(KPATH_SITE . "/template/$value/config/template.xml"));
    }

    /**
     * Whether the value fits the number field of its setting ([min, max], null for no number field): a snapshot is not checked
     * by the form, so a text for a number ("thankYouMax": "abc") was saved and every page of a topic was an error, and a list
     * ([5]) went into a LIMIT.
     *
     * @param   mixed       $value  The value of the snapshot.
     * @param   array|null  $range  [min, max] of the field (null when it has none).
     *
     * @return  boolean
     *
     * @since   Kunena 8.0
     */
    public static function inRange(mixed $value, ?array $range): bool
    {
        if ($range === null) {
            return true;
        }

        if (!\is_scalar($value) || !is_numeric((string) $value)) {
            return false;
        }

        [$min, $max] = $range;

        return ($min === null || $value + 0 >= $min) && ($max === null || $value + 0 <= $max);
    }

    /**
     * The ranges of the number fields of the settings: name => [min, max] (null where the field has none).
     *
     * @param   string|null  $path  The config.xml (the one of the site when null).
     *
     * @return  array<string, array{0: float|null, 1: float|null}>
     *
     * @since   Kunena 8.0
     */
    public static function rangesOf(?string $path = null): array
    {
        $path   = $path ?? JPATH_ADMINISTRATOR . '/components/com_kunena/config.xml';
        $xml    = is_file($path) ? simplexml_load_string((string) file_get_contents($path)) : false;
        $ranges = [];

        foreach ($xml ? $xml->xpath('//field[@type="number"]') : [] as $field) {
            $min = isset($field['min']) && is_numeric((string) $field['min']) ? (float) $field['min'] : null;
            $max = isset($field['max']) && is_numeric((string) $field['max']) ? (float) $field['max'] : null;

            $ranges[(string) $field['name']] = [$min, $max];
        }

        return $ranges;
    }

    /**
     * The defaults of the settings of this site (config.xml of Kunena).
     *
     * @return  array<string, string>
     *
     * @since   Kunena 8.0
     */
    public static function defaultsOnSite(): array
    {
        try {
            // The reader of the configuration itself: one list of the defaults.
            $method = new ReflectionMethod(KunenaConfig::class, 'getXmlDefaults');

            return (array) $method->invoke(null, JPATH_ADMINISTRATOR . '/components/com_kunena/config.xml');
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * The settings of this site.
     *
     * @return  array
     *
     * @since   Kunena 8.0
     */
    public static function currentOnSite(): array
    {
        return KunenaConfig::getInstance()->toArray();
    }

    /**
     * The file of the settings of this site which differ from the defaults.
     *
     * @return  string
     *
     * @since   Kunena 8.0
     */
    public static function exportOnSite(): string
    {
        $changed = self::changed(self::currentOnSite(), self::defaultsOnSite());

        return self::export(array_map(static fn ($c) => $c['value'], $changed), (string) KunenaForum::version(), gmdate('Y-m-d H:i:s'));
    }

    /**
     * Gives this site the settings of a snapshot (only the ones of the preview: known, not private, different).
     *
     * @param   array  $import  name => value.
     *
     * @return  integer  The settings changed.
     *
     * @since   Kunena 8.0
     */
    public static function importOnSite(array $import): int
    {
        $config  = KunenaConfig::getInstance();
        $changes = self::preview($import, $config->toArray(), self::rangesOf())['changes'];

        foreach ($changes as $name => $change) {
            $config->$name = $change['to'];
        }

        if ($changes) {
            $config->save();
        }

        return \count($changes);
    }
}
