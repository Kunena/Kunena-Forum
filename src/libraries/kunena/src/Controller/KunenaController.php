<?php

/**
 * Kunena Component
 *
 * @package        Kunena.Framework
 *
 * @copyright      Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license        https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link           https://www.kunena.org
 **/

namespace Kunena\Forum\Libraries\Controller;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Router\Exception\RouteNotFoundException;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Uri\Uri;
use Joomla\Input\Input;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Event\KunenaDisplayEvent;
use Kunena\Forum\Libraries\Exception\KunenaException;
use Kunena\Forum\Libraries\Exception\KunenaExceptionAuthorise;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Forum\KunenaForum;
use Kunena\Forum\Libraries\Profiler\KunenaProfiler;
use Kunena\Forum\Libraries\Response\KunenaResponseJson;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Forum\Libraries\User\KunenaUserHelper;

/**
 * Class KunenaController
 *
 * @since   Kunena 6.0
 */
class KunenaController extends BaseController
{
    /**
     * @var     KunenaUser|null
     * @since   Kunena 6.0
     */
    public mixed $me = null;

    /**
     * @var     KunenaConfig|null
     * @since   Kunena 6.0
     */
    public mixed $config = null;

    /**
     * @var     KunenaProfiler
     * @since   Kunena 6.0
     */
    public mixed $profiler = null;

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    public mixed $format = null;

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    public mixed $db = null;

    /**
     * @var     CMSApplicationInterface
     * @since   Kunena 6.0
     */
    protected $app;

    /**
     * Tasks a visitor may run when the forum is for registered users only.
     *
     * @var     array
     * @since   Kunena 8.0
     */
    protected array $regOnlyGuestTasks = [];

    /**
     * Tasks which change the forum, refused in read-only mode ("Allow users only to read messages"): their buttons are hidden then
     * (isAuthorised() refuses all but reading), but the rights of the tasks (tryAuthorise()) do not look at the mode, so a request
     * with a token was done. In lower case; the opt-outs (unsubscribe, unfavorite) stay.
     *
     * @var     string[]
     * @since   Kunena 8.0
     */
    protected array $readOnlyRefusedTasks = [];

    /**
     * Constructor.
     *
     * @param   array                     $config   An optional associative array of configuration settings.
     *                                         Recognized key values include 'name', 'default_task', 'model_path', and
     *                                         'view_path' (this list is not meant to be comprehensive).
     * @param   MVCFactoryInterface|null  $factory  The factory.
     * @param   CMSApplication            $app      The Application for the dispatcher
     * @param   Input                     $input    Input
     *
     * @since   6.0
     */
    public function __construct($config = [], ?MVCFactoryInterface $factory = null, $app = null, $input = null)
    {
        $this->profiler = KunenaProfiler::instance('Kunena');
        $this->me       = KunenaUserHelper::getMyself();
        $this->app      = Factory::getApplication();
        $this->config   = KunenaFactory::getConfig();
        $this->db       = Factory::getContainer()->get('DatabaseDriver');

        // Save user profile if it didn't exist.
        if ($this->me->userid && !$this->me->exists()) {
            $this->me->save();
        }

        if (empty($this->input)) {
            $this->input = $this->app->getInput();
        }

        parent::__construct($config, $factory, $app, $input);
    }

    /**
     * Method to display a view.
     *
     * @param   boolean     $cachable   If true, the view output will be cached
     * @param   array|bool  $urlparams  An array of safe url parameters and their variable types, for valid values see
     *                                  {@link \Joomla\CMS\Filter\InputFilter::clean()}.
     *
     * @return  $this  The controller, to support chaining.
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function display($cachable = false, $urlparams = false)
    {
        KunenaProfiler::enabled() ? $this->profiler->mark('beforeDisplay') : null;
        KunenaProfiler::enabled() ? KunenaProfiler::instance()->start('function ' . __CLASS__ . '::' . __FUNCTION__ . '()') : null;

        // Get the document object.
        $document = Factory::getApplication()->getDocument();

        // Set the default view name and format from the Request.
        $vName   = Factory::getApplication()->getInput()->getWord('view', $this->app->isClient('administrator') ? 'cpanel' : 'home');
        $lName   = Factory::getApplication()->getInput()->getWord('layout', 'default');
        $vFormat = $document->getType();

        if ($this->app->isClient('site')) {
            $menu   = $this->app->getMenu();
            $active = $menu->getActive();

            // Check if menu item was correctly routed
            $routed = $menu->getItem(KunenaRoute::getItemID());

            if ($vFormat == 'html' && !empty($routed->id) && (empty($active->id) || $active->id != $routed->id)) {
                // Routing has been changed, redirect
                $route    = KunenaRoute::_(null, false);
                $current  = Uri::getInstance()->toString(['path', 'query']);
                $activeId = !empty($active->id) ? $active->id : 0;

                // A redirect to the address of this page would come back here, again and again until the browser stops it (the
                // menu item found for the page makes the same address as the item Joomla chose for it): the page is shown.
                if (!self::isSameAddress($route, $current)) {
                    Log::add("Redirect from {$current} ({$activeId}) to {$route} ($routed->id)", Log::DEBUG, 'kunena');
                    // Permanent: the address of the page is the address of its menu item (a 303 is a redirect for this time only).
                    $this->app->redirect($route, 301);
                }
            }

            // The language of the menu item and of the page: the plugin "System - Language Filter" of Joomla redirects to the
            // address of the language, Kunena does not do it a second time.
        }

        $config              = [];
        $config['base_path'] = $this->basePath;
        $config['layout']    = $lName;

        try {
            $view = $this->getView($vName, $vFormat, 'site', $config);
        } catch (Exception $e) {
            if ($e->getMessage() !== Text::sprintf('JLIB_APPLICATION_ERROR_VIEW_NOT_FOUND', $vName, $vFormat, 'site')) {
                throw $e;
            }

            // No previous exception: the error page of a site in debug mode would show its "View not found" text.
            throw new RouteNotFoundException(Text::_('JERROR_LAYOUT_REQUESTED_RESOURCE_WAS_NOT_FOUND'), 404);
        }

        // The view cannot show a layout without its display method (see KunenaView::displayLayout()).
        if ($view && !method_exists($view, 'display' . ucfirst($lName))) {
            throw new RouteNotFoundException(Text::_('JERROR_LAYOUT_REQUESTED_RESOURCE_WAS_NOT_FOUND'), 404);
        }

        // A template with pages (HMVC) has a page for every layout of the site; an HTML layout without one which comes here is a
        // helper of the old views (layout=message, threadhistory, view=common...), which needs data of a page and gave an error
        // 500: it is no page.
        if ($view && $this->app->isClient('site') && $vFormat == 'html' && KunenaFactory::getTemplate()->isHmvc()) {
            throw new RouteNotFoundException(Text::_('JERROR_LAYOUT_REQUESTED_RESOURCE_WAS_NOT_FOUND'), 404);
        }

        if ($view) {
            if ($this->app->isClient('site') && $vFormat == 'html') {
                $common = $this->getView('common', $vFormat, 'site', $config);
                $model  = $this->getModel('common');
                $common->setModel($model, true);
                $view->ktemplate = $common->ktemplate = KunenaFactory::getTemplate();
                $view->common    = $common;
            }

            // Set the view layout.
            $view->setLayout($lName);

            // Get the appropriate model for the view.
            $model = $this->getModel($vName);

            // Push the model into the view (as default).
            $view->setModel($model, true);

            // Push document object into the view.
            $view->document = $document;

            // Render the view.
            if ($vFormat == 'html') {
                PluginHelper::importPlugin('kunena');
                $displayEvent = new KunenaDisplayEvent('onKunenaDisplay', ['type' => 'start', 'view' => $view]);
                Factory::getApplication()->getDispatcher()->dispatch('onKunenaDisplay', $displayEvent);

                $view->displayAll();
                $displayEvent->setType('end');
                Factory::getApplication()->getDispatcher()->dispatch('onKunenaDisplay', $displayEvent);
            } else {
                $view->displayLayout();
            }
        }

        KunenaProfiler::enabled() ? KunenaProfiler::instance()->stop('function ' . __CLASS__ . '::' . __FUNCTION__ . '()') : null;

        return $this;
    }

    /**
     * Escapes a value for output in a view script.
     *
     * @param   string  $var  The output to escape.
     *
     * @return  string The escaped value.
     *
     * @since   Kunena 6.0
     */
    public function escape(string $var): string
    {
        return htmlspecialchars($var, ENT_COMPAT, 'UTF-8');
    }

    /**
     * Calls a task and creates HTML or JSON response from it.
     *
     * If response is in HTML, we just redirect and enqueue message if there's an exception.
     * NOTE: legacy display task is a special case and reverts to original Joomla behavior.
     *
     * If response is in JSON, we return JSON response, which follows Joomla\CMS\Response\JsonResponse with some extra
     * data:
     *
     * Default:   {code, location=null, success, message, messages, data={step, location, html}}
     * Redirect:  {code, location=[string], success, message, messages=null, data}
     * Exception: {code, location=[null|string], success=false, message, messages, data={exceptions=[{code,
     * message}...]}}
     *
     * code = [int]: Usually HTTP status code, but can also error code from the exception (informal only).
     * location = [null|string]: If set, JavaScript should always redirect to another page.
     * success = [bool]: Determines whether the request (or action) was successful. Can be false without being an
     * error.
     * message = [string|null]: The main response message.
     * messages = [array|null]: Array of enqueued messages.
     * data = [mixed]: The response data.
     *
     * @param   string  $task  Task to be run.
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function execute($task)
    {
        if (!$task) {
            $task = 'display';
        }

        // The rules below are for the task which is run: "topic.post" runs post (executeTask() takes the name after the dot). The
        // name with its view in front of it was compared with the lists, so "topic.post" was no refused task and the read only
        // mode did not stop it.
        $dot  = strpos((string) $task, '.');
        $name = strtolower($dot ? substr((string) $task, $dot + 1) : (string) $task);

        $app          = Factory::getApplication();
        $this->format = $this->input->getWord('format', 'html');

        try {
            if ($name != 'display') {
                // Make sure that Kunena is online before running any tasks (doesn't affect admins).
                if (!KunenaForum::enabled(true)) {
                    throw new KunenaExceptionAuthorise(Text::_('COM_KUNENA_FORUM_IS_OFFLINE'), 503);
                }

                // If forum is for registered users only, prevent guests from accessing tasks.
                if ($this->config->regOnly && !$this->me->exists() && !$this->isRegOnlyGuestTask($name)) {
                    throw new KunenaExceptionAuthorise(Text::_('COM_KUNENA_LOGIN_NOTIFICATION'), 403);
                }

                if ($this->config->readOnly && \in_array($name, $this->readOnlyRefusedTasks, true)) {
                    throw new KunenaExceptionAuthorise(Text::_('COM_KUNENA_WARNING_READONLY'), 403);
                }
            }

            // Execute the task.
            $content = static::executeTask($task);
        } catch (Exception $e) {
            $content = $e;
        }

        // Legacy view support.
        if ($task == 'display') {
            if ($content instanceof Exception) {
                throw $content;
            }

            return;
        }

        // Create HTML redirect.
        if ($this->format == 'html') {
            if ($content instanceof Exception) {
                $app->enqueueMessage($content->getMessage(), 'error');

                if (!$this->redirect) {
                    // On exceptions always return back to the referrer page.
                    $this->setRedirect(KunenaRoute::getReferrer());
                }
            }

            // The following code gets only called for successful tasks.
            if (!$this->redirect) {
                $return = '';

                // If controller didn't set a new redirect, try if request has return url in it.
                if (!empty($app->getInput()->getBase64('return'))) {
                    $return = base64_decode($app->getInput()->getBase64('return'));
                }

                // Only allow internal urls to be used.
                if ($return && KunenaRoute::isInternal($return)) {
                    $redirect = Route::_($return, false);
                } else {
                    // Otherwise return back to the referrer.
                    $redirect = KunenaRoute::getReferrer();
                }

                $this->setRedirect($redirect);
            }

            return;
        }

        // Otherwise tell the browser that our response is in JSON.
        header('Content-type: application/json', true);

        // Create JSON response and set the redirect.
        $response           = new KunenaResponseJson($content, null, false, !empty($this->redirect));
        $response->location = $this->redirect;

        // In case of an error we want to set HTTP error code.
        if ($content instanceof Exception) {
            // We want to wrap the exception to be able to display correct HTTP status code.
            $exception = new KunenaExceptionAuthorise($content->getMessage(), $content->getCode(), $content);
            header('HTTP/1.1 ' . $exception->getResponseStatus(), true);
        }

        echo json_encode($response);

        // It's much faster and safer to exit now than let Joomla send the response.
        Factory::getApplication()->close();
    }

    /**
     * Whether a visitor may run the task when the forum is for registered users only.
     *
     * @param   string  $task  Task to be run.
     *
     * @return  boolean
     *
     * @since   Kunena 8.0
     */
    protected function isRegOnlyGuestTask(string $task): bool
    {
        return \in_array($task, $this->regOnlyGuestTasks, true);
    }

    /**
     * Are the two addresses of the site the same page? The path (decoded, without a slash at its end) and the variables of the
     * query in any order; the scheme and the host are not compared.
     *
     * @param   string  $a  An address (/forum/topic?start=10, or a full one).
     * @param   string  $b  The other address.
     *
     * @return  boolean
     *
     * @since   Kunena 8.0
     */
    public static function isSameAddress(string $a, string $b): bool
    {
        $read = static function (string $url): array {
            $parts = parse_url(html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?: [];
            $query = [];
            parse_str($parts['query'] ?? '', $query);
            ksort($query);

            return [rtrim(rawurldecode($parts['path'] ?? ''), '/'), $query];
        };

        return $read($a) == $read($b);
    }

    /**
     * Execute task (slightly modified from Joomla).
     *
     * @param   string  $task  task
     *
     * @return  mixed
     *
     * @throws Exception
     * @since   Kunena 6.0
     */
    protected function executeTask(string $task)
    {
        $dot        = strpos($task, '.');
        $this->task = $dot ? substr($task, $dot + 1) : $task;

        $task = strtolower($this->task);

        if (isset($this->taskMap[$this->task])) {
            $doTask = $this->taskMap[$this->task];
        } elseif (isset($this->taskMap['__default'])) {
            $doTask = $this->taskMap['__default'];
        } else {
            throw new Exception(Text::sprintf('JLIB_APPLICATION_ERROR_TASK_NOT_FOUND', $task), 404);
        }

        // Record the actual task being fired
        $this->doTask = $doTask;

        return $this->$doTask();
    }

    /**
     * Method to get the appropriate controller.
     *
     * @param   string  $prefix  prefix
     * @param   mixed   $config  config
     *
     * @return  mixed
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public static function getInstance($prefix = 'Kunena', $config = [])
    {
        static $instance = null;

        if (!empty($instance) && !isset($instance->home)) {
            return $instance;
        }

        $input = Factory::getApplication()->getInput();

        $app     = Factory::getApplication();
        $command = $input->getCmd('task', 'display');

        // Check for a controller.task command.
        if (strpos($command, '.') !== false) {
            // Explode the controller.task command.
            list($view, $task) = explode('.', $command);

            // Reset the task without the controller context.
            $input->set('task', $task);
        } else {
            // Base controller.
            $view = strtolower($input->getWord('view', $app->isClient('administrator') ? 'cpanel' : 'home'));
        }

        // Set the name for the controller and instantiate it.
        if ($app->isClient('administrator')) {
            $class = 'Kunena\Forum\Administrator\Controller\\' . ucfirst($view) . 'Controller';
        } else {
            $class = 'Kunena\Forum\Site\Controllers\\' . ucfirst($view) . 'Controller';
        }

        if (class_exists($class)) {
            $instance = new $class();
            static::useComponentFactory($instance);
        } else {
            throw new KunenaException(Text::sprintf('COM_KUNENA_INVALID_CONTROLLER_CLASS', $class), 404);
        }

        return $instance;
    }

    /**
     * Give a controller the MVC factory of Kunena, so that it finds the namespaced views and models (the constructors of the
     * controllers pass no factory on, and Joomla then falls back to its LegacyFactory).
     *
     * @param   BaseController  $controller  The controller.
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    protected static function useComponentFactory(BaseController $controller): void
    {
        $controller->factory = Factory::getApplication()->bootComponent('com_kunena')->getMVCFactory();
    }

    /**
     * @return  string
     *
     * @since   Kunena 6.0
     */
    public function getMessage(): string
    {
        return $this->message;
    }

    /**
     * @return  string
     *
     * @since   Kunena 6.0
     */
    public function getMessageType(): string
    {
        return $this->messageType;
    }

    /**
     * @return  string
     *
     * @since   Kunena 6.0
     */
    public function getRedirect(): string
    {
        return $this->redirect;
    }

    /**
     * Redirect back to the referrer page.
     *
     * If there's no referrer or it's external, Kunena will return to the default page.
     * Also redirects back to tasks are prevented.
     *
     * @param   string  $default  default
     * @param   string  $anchor   anchor
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    protected function setRedirectBack($default = null, $anchor = null): void
    {
        $this->setRedirect(KunenaRoute::getReferrer($default, $anchor));
    }

    /**
     * The text of a field of the form as it was posted (a list in the request, subject[]=x, is no text). Not with the filter of a string,
     * which takes a "<" for a tag: "I <3 cats" was saved as "I cats". It is escaped where it is shown.
     *
     * @param   string  $name  Name of the field.
     *
     * @return  string
     *
     * @since   Kunena 8.0
     */
    protected function postedText(string $name): string
    {
        $value = $this->app->getInput()->post->get($name, '', 'raw');

        return \is_array($value) ? '' : (string) $value;
    }
}
