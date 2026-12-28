<?php

/**
 * Kunena Component
 *
 * @package       Kunena.Framework
 * @subpackage    Controller
 *
 * @copyright     Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license       https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link          https://www.kunena.org
 **/

namespace Kunena\Forum\Libraries\Controller;

\defined('_JEXEC') or die();

use Exception;
use InvalidArgumentException;
use Joomla\CMS\Document\Document;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Uri\Uri;
use Kunena\Forum\Libraries\Cache\KunenaLayoutCache;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Exception\KunenaExceptionAuthorise;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicRedirect;
use Kunena\Forum\Libraries\Layout\KunenaBase;
use Kunena\Forum\Libraries\Layout\KunenaLayout;
use Kunena\Forum\Libraries\Profiler\KunenaProfiler;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Libraries\Seo\KunenaSocialMeta;
use Kunena\Forum\Libraries\Seo\KunenaStructuredData;
use Kunena\Forum\Libraries\Template\KunenaTemplate;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Throwable;

/**
 * Class KunenaControllerDisplay
 *
 * @since   Kunena 6.0
 */
abstract class KunenaControllerDisplay extends KunenaControllerBase
{
    /**
     * @var     null|KunenaLayout
     * @since   Kunena 6.0
     */
    public mixed $output = null;

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    public mixed $layout = 'default';

    public mixed $user = null;

    public mixed $headerText = null;

    public mixed $pagination = null;

    /**
     * @var     KunenaConfig
     * @since   Kunena 6.0
     */
    public mixed $config = null;

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    protected mixed $name = 'Empty';

    /**
     * @var     boolean
     * @since   Kunena 6.0
     */
    protected mixed $primary = false;

    /**
     * @var     Document
     * @since   Kunena 6.0
     */
    protected mixed $document = null;

    /**
     * The answer of before() when it was run by prepare(): null when it was not run yet.
     *
     * @var     boolean|null
     * @since   Kunena 8.0
     */
    protected ?bool $prepared = null;

    /**
     * The error of before() when it was run by prepare(): it is thrown when the view is made, as before() would have thrown it.
     *
     * @var     Throwable|null
     * @since   Kunena 8.0
     */
    protected ?Throwable $prepareError = null;

    /**
     * Run before() now and make the view later: a page with several lists (the tabs of a profile) prepares all of them, loads
     * what they need together, then makes them. before() runs once; its error waits for the making of the view.
     *
     * @return  void
     *
     * @since   Kunena 8.0
     */
    public function prepare(): void
    {
        if ($this->prepared !== null || $this->prepareError !== null) {
            return;
        }

        try {
            $this->prepared = $this->before() !== false;
        } catch (Throwable $e) {
            $this->prepareError = $e;
        }
    }

    /**
     * Forget the preparation: the next prepare() (or the making of the view) runs before() again. A page which surveyed its
     * lists (their finders gave nothing) prepares them again for real.
     *
     * @return  void
     *
     * @since   Kunena 8.0
     */
    public function resetPreparation(): void
    {
        $this->prepared     = null;
        $this->prepareError = null;
    }

    /**
     * The answer of before(): the one of prepare() when it ran, else before() is run now.
     *
     * @return  boolean  False when there is nothing to show.
     *
     * @throws  Throwable  The error of before().
     * @since   Kunena 8.0
     */
    protected function runBefore(): bool
    {
        if ($this->prepareError !== null) {
            throw $this->prepareError;
        }

        if ($this->prepared !== null) {
            return $this->prepared;
        }

        return $this->before() !== false;
    }

    /**
     * Return view as a string.
     *
     * @return  string
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public function __toString(): string
    {
        // A part of a page which may be kept in the cache (its controller says what it depends on): its copy, else it is made.
        if (!$this->primary) {
            $context = $this->getCacheContext();

            if ($context !== null) {
                return KunenaLayoutCache::render((string) $this->name, $context, fn (): string => $this->renderOutput());
            }
        }

        return $this->renderOutput();
    }

    /**
     * What the HTML of this part of a page depends on, for its copy in the cache (KunenaLayoutCache): null when it is not kept.
     * A part which shows the same to many users gives what tells them apart (KunenaLayoutCache::userType(), the id of the user...).
     *
     * @return  array|null
     *
     * @since   Kunena 8.0
     */
    protected function getCacheContext(): ?array
    {
        return null;
    }

    /**
     * The message of an error, as text in a page. The message of an exception can hold a value of the request (a database error
     * quotes the query, a message names what it did not find): printed as it was, a request with HTML in it put that HTML in the
     * page of the error.
     *
     * @param   Throwable  $e  The error.
     *
     * @return  string
     *
     * @since   Kunena 8.0
     */
    protected static function errorMessage(Throwable $e): string
    {
        return htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');
    }

    /**
     * The view as a string, without the cache.
     *
     * @return  string
     *
     * @since   Kunena 8.0
     *
     * @throws  Exception
     */
    protected function renderOutput(): string
    {
        try {
            $output = $this->execute();
        } catch (KunenaExceptionAuthorise $e) {
            if (!$this->primary) {
                return (string) KunenaLayout::factory('Empty');
            }

            $document = Factory::getApplication()->getDocument();
            $document->setTitle($e->getResponseStatus());
            Factory::getApplication()->setHeader('Status', $e->getResponseStatus(), true);
            Factory::getApplication()->sendHeaders();
            $output = KunenaLayout::factory('Misc/Default', 'pages')
                ->set('header', $e->getResponseStatus())
                ->set('body', $e->getMessage());
        } catch (Exception $e) {
            if (!$this->primary) {
                return "<div class=\"alert alert-danger\" role=\"alert\"><b>Exception</b> in layout <b>{$this->name}!</b>" . (JDEBUG ? '<br>' . self::errorMessage($e) : '') . '</div>';
            }

            $title    = '500 Internal Server Error';
            $document = Factory::getApplication()->getDocument();
            $document->setTitle($title);
            Factory::getApplication()->setHeader('Status', $title, true);
            Factory::getApplication()->sendHeaders();
            $output = KunenaLayout::factory('Misc/Default', 'pages')
                ->set('header', $title)
                ->set('body', self::errorMessage($e));
        }

        return (string) $output;
    }

    /**
     * Executed after display.
     *
     * @return  void
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    protected function after()
    {
        if ($this->primary) {
            $this->prepareDocument();
        }
    }

    /**
     * Sends a request without the Itemid to the address of the page with the menu item of the forum (the menu item which
     * KunenaRoute::fixMissingItemID() found). Not when that address is the address of the request: the router may not carry the
     * page with that menu item (a menu item of another view, with no home menu item of the forum which the visitor may see), and
     * the redirect went to the same address again, until the browser gave up.
     *
     * @param   array  $params  The variables of the page, with the Itemid.
     *
     * @return  void
     *
     * @since   Kunena 8.0
     *
     * @throws  Exception
     */
    protected function redirectToMenuItem(array $params): void
    {
        $target = KunenaRoute::_('index.php?' . http_build_query(KunenaRoute::keepQuery($params)), false);

        // The query encoded again: Uri writes it decoded, and a value with "&" was two of them.
        $uri = Uri::getInstance();

        if (!$target || KunenaController::isSameAddress($target, $uri->getPath() . '?' . http_build_query($uri->getQuery(true)))) {
            return;
        }

        $this->app->redirect($target, 301);
    }

    /**
     * Executed before display.
     *
     * @return  bool|void  false: the layout is not shown
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    protected function before()
    {
        $this->layout = $this->input->getCmd('layout', 'default');
        $this->config = KunenaConfig::getInstance();

        if ($this->primary) {
            $this->document = Factory::getApplication()->getDocument();
        }
    }

    /**
     * The pages which come out of the forum as a whole (the feeds) have to follow the options which close the forum: the forum is
     * offline, or it is only for registered users. The pages of the forum have this check in the layout of the page.
     *
     * @return  void
     *
     * @throws  KunenaExceptionAuthorise
     * @since   Kunena 8.0
     */
    protected function checkForumIsOpen(): void
    {
        $config = KunenaConfig::getInstance();
        $me     = KunenaUserHelper::getMyself();

        if ($config->boardOffline && !$me->isAdmin()) {
            throw new KunenaExceptionAuthorise(Text::_('COM_KUNENA_FORUM_IS_OFFLINE'), 503);
        }

        if ($config->regOnly && !$me->exists()) {
            throw new KunenaExceptionAuthorise(Text::_('COM_KUNENA_LOGIN_NOTIFICATION'), 403);
        }
    }

    /**
     * The address of the canonical link: only the named variables of the current address, and the first item of the page.
     * Tracking parameters and the other variables of the request are left out.
     *
     * @param   array  $names       The variables to keep.
     * @param   int    $limitstart  The first item of the page (0 for the first page).
     *
     * @return  Uri
     *
     * @since   Kunena 8.0
     */
    protected function getCanonicalUri(array $names, int $limitstart): Uri
    {
        $uri = new Uri('index.php');

        foreach ($names as $name) {
            $value = KunenaRoute::$current->getVar($name);

            if ($value !== null) {
                $uri->setVar($name, $value);
            }
        }

        if ($limitstart > 0) {
            $uri->setVar('limitstart', $limitstart);
        }

        return $uri;
    }

    /**
     * The robots of the page: the ones of the menu item, else the ones of the site ("noindex" of a site which is closed for the search
     * engines). Joomla only gives the value: the component writes the tag.
     *
     * @return  void
     *
     * @since   Kunena 8.0
     */
    protected function setRobots(): void
    {
        $item   = $this->app->getMenu()->getActive();
        // Without a menu item of the forum the active one is the home page of the site, whose choice is not for the forum.
        $robots = $item && $item->component === 'com_kunena' ? (string) $item->getParams()->get('robots', '') : '';

        $this->setMetaData('robots', $robots ?: ((string) $this->app->get('robots') ?: 'index, follow'));
    }

    /**
     * Set the canonical link of the page: the canonical links added before are removed, so that only one is left.
     *
     * @param   HtmlDocument  $doc  The document.
     * @param   string        $url  The address of the canonical link.
     *
     * @return  void
     *
     * @since   Kunena 8.0
     */
    protected function setCanonicalLink(HtmlDocument $doc, string $url): void
    {
        foreach ($doc->_links as $key => $value) {
            if (\is_array($value) && ($value['relation'] ?? null) === 'canonical') {
                unset($doc->_links[$key]);
            }
        }

        $doc->addHeadLink($url, 'canonical');
    }

    /**
     * Initialize and display the layout.
     *
     * @return  KunenaBase|KunenaLayout
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    protected function display()
    {
        // Display layout with given parameters.
        return KunenaLayout::factory($this->name)
            ->setProperties($this->getProperties())
            ->setOptions($this->getOptions());
    }

    /**
     * @see     KunenaControllerBase::execute()
     *
     * @return  KunenaLayout|null
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public function execute()
    {
        KunenaProfiler::enabled() ? KunenaProfiler::instance()->start('function ' . \get_class($this) . '::' . __FUNCTION__ . '()') : null;

        try {
            // Run before executing action (or take its answer when prepare() ran it).
            $result = $this->runBefore();

            if ($result === false) {
                KunenaProfiler::enabled() ? KunenaProfiler::instance()->stop('function ' . \get_class($this) . '::' . __FUNCTION__ . '()') : null;

                return KunenaLayout::factory('Empty')->setOptions($this->getOptions());
            }

            // Display layout with given parameters.
            $this->output = $this->display();

            // Run after executing action.
            $this->after();
        } catch (KunenaExceptionAuthorise $e) {
            if ($this->primary) {
                KunenaProfiler::enabled() ? KunenaProfiler::instance()->stop('function ' . \get_class($this) . '::' . __FUNCTION__ . '()') : null;
                throw $e;
            }
            $this->output = KunenaLayout::factory('Empty')->setOptions($this->getOptions());
        }

        KunenaProfiler::enabled() ? KunenaProfiler::instance()->stop('function ' . \get_class($this) . '::' . __FUNCTION__ . '()') : null;

        return $this->output;
    }

    /**
     * Method to get the view layout.
     *
     * @return  string  The layout name.
     *
     * @since   Kunena 6.0
     */
    public function getLayout(): string
    {
        $layout = preg_replace('/[^a-z0-9_]/', '', strtolower($this->layout));

        return $layout ? $layout : 'default';
    }

    /**
     * Returns an associative array of public object properties.
     *
     * @return  array
     *
     * @since   Kunena 6.0
     */
    public function getProperties(): array
    {
        $properties = (array) $this;
        $list       = [];

        foreach ($properties as $property => $value) {
            if ($property[0] != "\0") {
                $list[$property] = $value;
            }
        }

        return $list;
    }

    /**
     * Prepare title, description, breadcrumb etc.
     *
     * @return  boolean|void
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    protected function prepareDocument()
    {
        $app    = Factory::getApplication();
        $format = $app->getInput()->getCmd('format');

        if (!empty($format) && $format != 'html') {
            return false;
        }
    }

    /**
     * The "Browser Page Title" of the active menu item, when the item is of this page. A page without an item of its own has the item of the
     * forum (or of a list) as the active one: with the title of that item every category, profile and announcement had the same title.
     *
     * @param   ?object                             $item   The active menu item.
     * @param   array<string, string|int|string[]>  $query  The variables of the page: the value, or the values which mean this page.
     *
     * @return  string  Empty when there is none.
     *
     * @since   Kunena 8.0
     */
    protected static function getMenuItemTitle(?object $item, array $query): string
    {
        if (!$item) {
            return '';
        }

        foreach (['option' => 'com_kunena'] + $query as $name => $values) {
            // Not case-sensitive: the menu item of the credits has the name of its folder (view=Credits).
            if (!\in_array(strtolower((string) ($item->query[$name] ?? '')), array_map('strval', (array) $values), true)) {
                return '';
            }
        }

        return (string) $item->getParams()->get('page_title', '');
    }

    /**
     * Shortcut for $this->input->set()
     *
     * @param   mixed  $key    key
     * @param   mixed  $value  value
     *
     * @return  $this
     *
     * @since   Kunena 6.0
     */
    public function set($key, $value): KunenaControllerDisplay
    {
        $this->input->set($key, $value);

        return $this;
    }

    /**
     * @param   string  $description  description
     *
     * @return  void
     *
     * @since   Kunena 6.0
     */
    protected function setDescription(string $description): void
    {
        $this->document->setMetadata('description', $description);
    }

    /**
     * Method to set the view layout.
     *
     * @param   string  $layout  The layout name.
     *
     * @return  KunenaControllerDisplay
     *
     * @since   Kunena 6.0
     */
    public function setLayout(string $layout)
    {
        if (!$layout) {
            $layout = 'default';
        }

        $this->layout = $layout;

        return $this;
    }

    /**
     * A meta tag of the page. The Open Graph and X card tags (og:, twitter:, article:, profile:) are left out when the option
     * "Open Graph and X card tags" of the configuration is off.
     *
     * @param   string  $name       name
     * @param   string  $content    content
     * @param   string  $attribute  attribute
     *
     * @return  void
     *
     * @since   Kunena 6.0
     */
    protected function setMetaData(string $name, $content, $attribute = 'name'): void
    {
        if (KunenaSocialMeta::isSocialTag($name) && !(KunenaConfig::getInstance()->socialMetaTags ?? 1)) {
            return;
        }

        $this->document->setMetaData($name, $content, $attribute);
    }

    /**
     * The Open Graph and X card tags of the page (KunenaSocialMeta::tags()).
     *
     * @param   array  $page  The values of the page.
     *
     * @return  void
     *
     * @since   Kunena 8.0
     */
    protected function setSocialMetaData(array $page): void
    {
        foreach (KunenaSocialMeta::tags($page) as [$name, $content, $attribute]) {
            $this->setMetaData($name, $content, $attribute);
        }
    }

    /**
     * The structured data of the page (JSON-LD), in a script element of its own (Joomla keeps each declaration apart, and the
     * same data once). Nothing when the option "Structured data for the search engines" of the configuration is off.
     *
     * @param   array  $data  The data (KunenaStructuredData).
     *
     * @return  void
     *
     * @since   Kunena 8.0
     */
    protected function setStructuredData(array $data): void
    {
        if (!$data || !(KunenaConfig::getInstance()->structuredData ?? 1)) {
            return;
        }

        KunenaTemplate::getInstance()->addScriptDeclaration(KunenaStructuredData::encode($data), 'application/ld+json');
    }

    /**
     * Keeps a thin page (an empty list, a profile without a post) out of the index of the search engines: its links are still
     * followed, unless the robots of the page (of the site or of the menu item) already say "nofollow".
     *
     * @return  void
     *
     * @since   Kunena 8.0
     */
    protected function keepOutOfIndex(): void
    {
        $this->setMetaData('robots', self::robotsOutOfIndex((string) $this->document->getMetaData('robots')));
    }

    /**
     * The robots of a page kept out of the index: "noindex", with the "nofollow" of the robots it had.
     *
     * @param   string  $robots  The robots of the page, as "index, follow".
     *
     * @return  string
     *
     * @since   Kunena 8.0
     */
    public static function robotsOutOfIndex(string $robots): string
    {
        return preg_match('/\bnofollow\b/i', $robots) ? 'noindex, nofollow' : 'noindex, follow';
    }

    /**
     * @internal
     *
     * @return  KunenaControllerDisplay
     *
     * @since   Kunena 6.0
     */
    public function setPrimary()
    {
        $this->primary = true;

        return $this;
    }

    /**
     * Set the object properties based on a named array/hash.
     *
     * @see     set()
     *
     * @param   mixed  $properties  Either an associative array or another object.
     *
     * @return  KunenaControllerDisplay  Method supports chaining.
     *
     * @since   Kunena 6.0
     *
     * @throws  InvalidArgumentException
     */
    public function setProperties($properties): KunenaControllerDisplay
    {
        if (!\is_array($properties) && !\is_object($properties)) {
            throw new InvalidArgumentException('Parameter should be either array or an object.');
        }

        foreach ((array) $properties as $k => $v) {
            // Use the set function which might be overridden.
            if ($k[0] != "\0") {
                $this->$k = $v;
            }
        }

        return $this;
    }

    /**
     * @param   int  $code  code
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function setResponseStatus($code = 404): void
    {
        // The address of a deleted topic which the administrator sends to another page.
        if (\in_array((int) $code, [401, 403, 404], true) && ($target = KunenaTopicRedirect::getTarget()) !== '') {
            Factory::getApplication()->redirect($target, 301);
        }

        // A topic which was deleted is gone for the search engines (a redirect with the status 410 Gone), not just missing.
        if (\in_array((int) $code, [401, 403, 404], true) && KunenaTopicRedirect::isGone()) {
            $code = 410;
        }

        switch ((int) $code) {
            case 400:
                Factory::getApplication()->setHeader('Status', '400 Bad Request', true);
                break;
            case 401:
                Factory::getApplication()->setHeader('Status', '401 Unauthorized', true);
                break;
            case 403:
                Factory::getApplication()->setHeader('Status', '403 Forbidden', true);
                break;
            case 404:
                Factory::getApplication()->setHeader('Status', '404 Not Found', true);
                break;
            case 410:
                Factory::getApplication()->setHeader('Status', '410 Gone', true);
                break;
            case 503:
                Factory::getApplication()->setHeader('Status', '503 Service Temporarily Unavailable', true);
                break;
            case 500:
            default:
                Factory::getApplication()->setHeader('Status', '500 Internal Server Error', true);
        }

        Factory::getApplication()->sendHeaders();
    }

    /**
     * @param   mixed  $title    title
     * @param   bool   $replace  replace
     *
     * @return  void
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    protected function setTitle($title, $replace = false): void
    {
        if (!$replace) {
            // Obey Joomla configuration.
            if ($this->app->get('sitename_pagetitles', 0) == 1) {
                $title = Text::sprintf('JPAGETITLE', $this->app->get('sitename'), $title . ' - ' . $this->config->boardTitle);
            } elseif ($this->app->get('sitename_pagetitles', 0) == 2) {
                if ($this->config->boardTitle == $this->app->get('sitename')) {
                    $title = Text::sprintf('JPAGETITLE', $title, $this->app->get('sitename'));
                } else {
                    $title = Text::sprintf('JPAGETITLE', $title . ' - ' . $this->config->boardTitle, $this->app->get('sitename'));
                }
            } else {
                $title = $title . ' - ' . $this->config->boardTitle;
            }
        }

        // Plain text, which Joomla escapes: strip_tags() cut the title at a "<" (the subject "I <3 this forum"), with the name of the
        // board behind it.
        $this->document->setTitle((string) $title);
    }
}
