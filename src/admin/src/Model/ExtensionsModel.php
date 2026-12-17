<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Administrator
 * @subpackage      Models
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Administrator\Model;

\defined('_JEXEC') or die();

use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Cache\Controller\OutputController;
use Joomla\CMS\Factory;
use Joomla\CMS\MVC\Model\BaseDatabaseModel;
use Joomla\CMS\Version;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomla\Http\HttpFactory;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Forum\KunenaForum;
use Kunena\Forum\Libraries\Installer\KunenaExtensionCatalog;
use Throwable;
use UnexpectedValueException;

/**
 * The extensions of kunena.org for Kunena > Plugins > Install: the list of its extensions directory, kept 15 minutes in the cache
 * of Joomla, with the version of each one installed here.
 *
 * @since   Kunena 8.0
 */
class ExtensionsModel extends BaseDatabaseModel
{
    /**
     * The component of the model. Joomla reads it from the namespace of the class (what follows "\Component\"), which the namespace
     * of Kunena has not: it made "com_m" of it.
     *
     * @var    string
     * @since  Kunena 8.0
     */
    protected $option = 'com_kunena';

    /**
     * The cache group and the minutes the list is kept.
     *
     * @since   Kunena 8.0
     */
    private const string CACHE_GROUP = 'com_kunena_extensions';

    private const int CACHE_MINUTES = 15;

    /**
     * The message of the last failure of the list, '' when it was read.
     *
     * @var    string
     * @since  Kunena 8.0
     */
    private string $failure = '';

    /**
     * The extensions of kunena.org which fit this Kunena and which the installer of Joomla installs (Kunena > Plugins >
     * Install), each with installed (the version here, or null) and status (install, update or installed). An empty list when
     * kunena.org could not be read: getFailure() says why.
     *
     * @param   boolean  $refresh  Read the list again, not from the cache.
     *
     * @return  array<int, array<string, mixed>>
     *
     * @since   Kunena 8.0
     */
    public function getItems(bool $refresh = false): array
    {
        $items = array_values(array_filter(
            $this->catalog($refresh),
            static fn (array $item): bool => \in_array($item['type'], KunenaExtensionCatalog::INSTALLABLE, true)
        ));

        $installed = $this->installedVersions($items);

        foreach ($items as &$item) {
            $item['installed'] = $installed[KunenaExtensionCatalog::key($item['type'], $item['element'], $item['folder'])] ?? null;
            $item['status']    = KunenaExtensionCatalog::status($item['installed'], $item['version']);
        }

        return $items;
    }

    /**
     * The templates of kunena.org which fit this Kunena (Kunena > Templates), each with installed and status as getItems() gives
     * them: a template is installed when a template of Kunena has its element as folder.
     *
     * @param   array<string, string>  $installed  The versions of the templates here, by their folder.
     * @param   boolean                $refresh    Read the list again, not from the cache.
     *
     * @return  array<int, array<string, mixed>>
     *
     * @since   Kunena 8.0
     */
    public function getTemplates(array $installed, bool $refresh = false): array
    {
        $installed = array_change_key_case($installed);
        $items     = array_values(array_filter($this->catalog($refresh), static fn (array $item): bool => $item['type'] === 'template'));

        foreach ($items as &$item) {
            $item['installed'] = $item['element'] !== '' ? ($installed[strtolower($item['element'])] ?? null) : null;
            $item['status']    = KunenaExtensionCatalog::status($item['installed'], $item['version']);
        }

        return $items;
    }

    /**
     * The extensions of kunena.org which fit this Kunena, of every type.
     *
     * @param   boolean  $refresh  Read the list again, not from the cache.
     *
     * @return  array<int, array<string, mixed>>
     *
     * @since   Kunena 8.0
     */
    private function catalog(bool $refresh): array
    {
        $json = $this->fetch($refresh);

        if ($json === null) {
            return [];
        }

        try {
            return KunenaExtensionCatalog::parse($json, KunenaForum::versionMajor() ?: '8.0');
        } catch (UnexpectedValueException $e) {
            $this->failure = $e->getMessage();
            $this->cache()->clean(self::CACHE_GROUP);

            return [];
        }
    }

    /**
     * Why the list could not be read, '' when it was.
     *
     * @return  string
     *
     * @since   Kunena 8.0
     */
    public function getFailure(): string
    {
        return $this->failure;
    }

    /**
     * The answer of kunena.org, from the cache when it has it.
     *
     * @param   boolean  $refresh  Skip the cache.
     *
     * @return  string|null  Null when it could not be read.
     *
     * @since   Kunena 8.0
     */
    private function fetch(bool $refresh): ?string
    {
        $cache = $this->cache();
        $id    = md5(KunenaExtensionCatalog::FEED_URL);

        if ($refresh) {
            $cache->clean(self::CACHE_GROUP);
        } elseif (\is_string($cached = $cache->get($id, self::CACHE_GROUP)) && $cached !== '') {
            return $cached;
        }

        try {
            $response = (new HttpFactory())->getHttp(['timeout' => 10, 'userAgent' => (new Version())->getUserAgent('Joomla', true, false)])->get(KunenaExtensionCatalog::FEED_URL, ['Accept' => 'application/json'], 10);
        } catch (Throwable $e) {
            $this->failure = $e->getMessage();

            return null;
        }

        if ($response->getStatusCode() !== 200) {
            $this->failure = 'HTTP ' . $response->getStatusCode();

            return null;
        }

        $body = (string) $response->getBody();
        $cache->store($body, $id, self::CACHE_GROUP);

        return $body;
    }

    /**
     * The versions of the extensions of the list which are installed here, by KunenaExtensionCatalog::key().
     *
     * @param   array<int, array<string, mixed>>  $items  The extensions of the list.
     *
     * @return  array<string, string>
     *
     * @since   Kunena 8.0
     */
    private function installedVersions(array $items): array
    {
        $elements = array_values(array_unique(array_filter(array_column($items, 'element'))));

        if (!$elements) {
            return [];
        }

        $db    = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->getQuery(true)
            ->select($db->quoteName(['type', 'element', 'folder', 'manifest_cache']))
            ->from($db->quoteName('#__extensions'))
            ->whereIn($db->quoteName('element'), $elements, ParameterType::STRING);

        $versions = [];

        foreach ($db->setQuery($query)->loadObjectList() as $row) {
            $version = (string) (new Registry($row->manifest_cache))->get('version', '');
            $key     = KunenaExtensionCatalog::key((string) $row->type, (string) $row->element, (string) $row->folder);

            // A language package is a package of Joomla: its key is its element, as for any type but a plugin.
            $versions[$key] = $version !== '' ? $version : '0';
        }

        return $versions;
    }

    /**
     * The cache of the list: Joomla's, for 15 minutes, used even when the cache of the site is off.
     *
     * @return  OutputController
     *
     * @since   Kunena 8.0
     */
    private function cache()
    {
        $cache = Factory::getContainer()->get(CacheControllerFactoryInterface::class)
            ->createCacheController('output', ['defaultgroup' => self::CACHE_GROUP, 'lifetime' => self::CACHE_MINUTES]);
        $cache->setCaching(true);

        return $cache;
    }
}
