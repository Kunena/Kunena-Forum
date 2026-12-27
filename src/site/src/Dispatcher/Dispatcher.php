<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Site
 * @subpackage      Dispatcher
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Site\Dispatcher;

use Joomla\CMS\Dispatcher\ComponentDispatcher;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Uri\Uri;
use Joomla\Event\DispatcherInterface;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Controller\KunenaController;
use Kunena\Forum\Libraries\Controller\KunenaControllerApplication;
use Kunena\Forum\Libraries\Email\KunenaEmailUnsubscribe;
use Kunena\Forum\Libraries\Error\KunenaError;
use Kunena\Forum\Libraries\Event\KunenaAfterRenderEvent;
use Kunena\Forum\Libraries\Event\KunenaBeforeRenderEvent;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Forum\KunenaForum;
use Kunena\Forum\Libraries\Icons\KunenaSvgIcons;
use Kunena\Forum\Libraries\Profiler\KunenaProfiler;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Forum\Libraries\User\KunenaUserSocials;

\defined('_JEXEC') or die;

/**
 * ComponentDispatcher class for com_kunena
 *
 * @since  6.0.0
 */
class Dispatcher extends ComponentDispatcher
{
    /**
     * The URL option for the component.
     *
     * @var    string
     */
    public $option = 'com_kunena';

    /**
     * The parameters of the request which have one value (never a list).
     *
     * @var    string[]
     * @since  Kunena 8.0
     */
    protected static array $singleValues = ['view', 'layout', 'task', 'func', 'mode', 'catid', 'id', 'mesid', 'userid', 'topic_id', 'parentid', 'draftid', 'return', 'limit', 'limitstart', 'start', 'sel', 'search', 'query', 'type', 'sig', 'uid',
        'subject', 'authorname', 'email', 'modified_reason', 'reason_public', 'reason_private', 'comment', 'searchuser', 'searchatdate',
        'fq', 'fauthor', 'fstatus', 'ftag', 'flang', 'fop', 'fcat', 'fuser'];

    /**
     * Dispatch a controller task. Redirecting the user if appropriate.
     *
     * @return  void
     *
     * @throws \Exception
     * @since   6.0.0
     */
    public function dispatch()
    {
        $this->checkIfInstalled();

        // Display time it took to create the entire page in the footer.
        $kunena_profiler = KunenaProfiler::instance('Kunena');
        $kunena_profiler->start('Total Time');
        KunenaProfiler::enabled() ? $kunena_profiler->mark('afterLoad') : null;

        $this->checkAccess();

        // Initialize Kunena Framework.
        KunenaForum::setup();

        // Initialize custom error handlers.
        KunenaError::initialize();

        // Initialize session. A request which a page of the forum makes in the background (the refresh of the lists, the poll of
        // the notifications: X-Kunena-Background) is no visit: every 30 seconds it moved the time of the visit, so a member who left
        // a page open never had a new visit, and "since your last visit" stayed at the visit of days before.
        $background = Factory::getApplication()->getInput()->server->getString('HTTP_X_KUNENA_BACKGROUND', '') === '1';
        $ksession   = KunenaFactory::getSession(!$background);

        if ($ksession->userid > 0) {
            // Create user if it does not exist
            $kuser = KunenaUserHelper::getMyself();

            if (!$kuser->exists()) {
                $kuser->save();
            }

            // Save session
            if (!$background && !$ksession->save()) {
                Factory::getApplication()->enqueueMessage(Text::_('COM_KUNENA_ERROR_SESSION_SAVE_FAILED'), 'error');
            }
        }

        // The profiler records the rest of the request only for the staff, when it is on: it timed every request of every visitor.
        KunenaProfiler::setEnabled(KunenaForum::showsProfiler());
        KunenaProfiler::enabled() ? $kunena_profiler->watchQueries() : null;

        KunenaUserSocials::addSocialsParams();

        $app   = Factory::getApplication();
        $input = $app->getInput();

        // A list in the request (id[]=1) is no value for a parameter of one value: models and controllers get the default.
        foreach ([$input, $input->get, $input->post] as $source) {
            foreach (static::$singleValues as $name) {
                if (\is_array($source->get($name, null, 'raw'))) {
                    $source->set($name, null);
                }
            }
        }

        // The variables of the menu item which are not of the page of the address (layout=list of the index for a topic).
        foreach (KunenaRoute::inheritedVariables($app->getMenu()->getActive()->query ?? [], $input->get->getArray([])) as $name) {
            $input->set($name, $input->post->get($name, null, 'raw'));
        }

        $input->set('limitstart', $input->getInt('limitstart', $input->getInt('start')));
        $view    = $input->getWord('func', $input->getWord('view', 'home'));
        $subview = $input->getWord('layout', 'default');
        $task    = $input->getCmd('task', 'display');

        // A feed asked without layout=feed (older links, the addresses kept by feed readers) is made by the feed of its view: only
        // that layout has a controller for a feed, the others ended in "View not found". layout=posts was the feed of the posts.
        if (
            $app->getDocument()->getType() === 'feed' && $subview !== 'feed'
            && class_exists('Kunena\Forum\Site\Controller\Application\\' . ucfirst($view) . '\Feed\\' . ucfirst($view) . ucfirst($task))
        ) {
            if ($subview === 'posts' && !$input->getWord('mode')) {
                $input->set('mode', 'posts');
            }

            $subview = 'feed';
            $input->set('layout', 'feed');
        }

        // Import plugins and event listeners.
        PluginHelper::importPlugin('kunena');

        // Get HMVC controller and if exists, execute it.
        $controller = KunenaControllerApplication::getInstance($view, $subview, $task, $input, $app);

        if ($controller) {
            $contents = $controller->execute();
        } elseif (class_exists('Kunena\Forum\Site\Controllers\\' . ucfirst($view) . 'Controller')) {
            // Execute old MVC.
            // Legacy support: If the content layout doesn't exist on HMVC, load and execute the old controller.
            $controller = KunenaController::getInstance();
            ob_start();
            $controller->execute($task);
            $contents = ob_get_clean();
            $controller->redirect();
        } else {
            // Legacy URL support.
            $uri = KunenaRoute::current(true);

            if ($uri) {
                // The address of the view without the menu item of this page (it was kept: the menu item of another view, a
                // wrong one): the router chooses the menu item of the view. An old view which becomes this same address is not
                // found (a redirect to it came back here).
                $uri = clone $uri;
                $uri->delVar('Itemid');
                $target = KunenaRoute::_($uri, false);

                if ($target && !KunenaController::isSameAddress($target, Uri::getInstance()->toString(['path', 'query']))) {
                    Factory::getApplication()->redirect($target);
                }
            }

            throw new \Exception("Kunena view '{$view}' not found", 404);
        }

        // Prepare and display the output.
        $dispatcher = Factory::getContainer()->get(DispatcherInterface::class);
        $dispatcher->dispatch(
            'onKunenaBeforeRender',
            new KunenaBeforeRenderEvent(
                'onKunenaBeforeRender',
                ['context' => "com_kunena.{$view}",
                'content'  => &$contents]
            )
        );
        $contents = (string) $contents;
        $dispatcher->dispatch(
            'onKunenaAfterRender',
            new KunenaAfterRenderEvent(
                'onKunenaAfterRender',
                ['context' => "com_kunena.{$view}",
                'content'  => &$contents]
            )
        );
        // The icons which are on the page more than once are defined once (see KunenaSvgIcons::spritesPage()).
        if (KunenaSvgIcons::spritesPage($app->getDocument()->getType(), $app->getInput()->server->getString('HTTP_X_REQUESTED_WITH', ''))) {
            $contents = KunenaSvgIcons::sprite($contents);
        }

        echo $contents;

        // Remove custom error handlers.
        KunenaError::cleanup();

        // Display profiler information.
        if (KunenaProfiler::enabled()) {
            $kunena_profiler->stop('Total Time');

            // The profiler is HTML: it would corrupt JSON, raw and feed responses. It has the queries of the page: for the staff only.
            if (Factory::getApplication()->getDocument()->getType() !== 'html' || !KunenaForum::showsProfiler()) {
                return;
            }

            echo $kunena_profiler->render();
        }
    }

    /**
     * Method to check if component is compatible and is installed
     *
     * @return  void
     *
     * @throws \Exception
     * @since   6.0.0
     */
    protected function checkIfInstalled()
    {
        // Display offline message if Kunena hasn't been fully installed.
        if (!KunenaForum::isCompatible('7.1') || !KunenaForum::installed()) {
            $lang = Factory::getApplication()->getLanguage();
            $lang->load('com_kunena.install', JPATH_ADMINISTRATOR . '/components/com_kunena', 'en-GB');
            $lang->load('com_kunena.install', JPATH_ADMINISTRATOR . '/components/com_kunena');
            Factory::getApplication()->setHeader('Status', '503 Service Temporarily Unavailable', true);
            Factory::getApplication()->sendHeaders();

            ?>
            <h2><?php echo Text::_('COM_KUNENA_INSTALL_OFFLINE_TOPIC') ?></h2>
            <div><?php echo Text::_('COM_KUNENA_INSTALL_OFFLINE_DESC') ?></div>
            <?php

                        return;
        }
    }

    /**
     * Load the language of the forum: the file of the component, and the one of a language pack over it. Joomla reads the
     * file of the component only when the language folder of the site has none, so the pack of an older Kunena hid every new
     * text of the forum (a topic showed COM_KUNENA_TOPIC_NEW_REPLIES).
     *
     * @return  void
     *
     * @since   Kunena 8.0
     */
    protected function loadLanguage(): void
    {
        KunenaFactory::loadLanguage('com_kunena', 'site');
    }

    /**
     * Method to check component access permission
     *
     * @return  void
     *
     * @throws \Exception
     * @since   6.0.0
     */
    protected function checkAccess()
    {
        // Prevent direct access to the component if the option has been disabled.
        // Not for the links to unsubscribe in the e-mails: they have no menu item, so every one of them ended in a 404.
        if (!KunenaConfig::getInstance()->accessComponent && !KunenaEmailUnsubscribe::isLink(Factory::getApplication()->getInput())) {
            $active = Factory::getApplication()->getMenu()->getActive();

            if (!$active) {
                // Prevent access without using a menu item.
                Log::add("Kunena: Direct access denied: " . Uri::getInstance()->toString(['path', 'query']), Log::WARNING, 'kunena');
                throw new \Exception(Text::_('JLIB_APPLICATION_ERROR_COMPONENT_NOT_FOUND'), 404);
            }

            if ($active->type != 'component' || $active->component != 'com_kunena') {
                // Prevent spoofed access by using random menu item.
                Log::add("Kunena: spoofed access denied: " . Uri::getInstance()->toString(['path', 'query']), Log::WARNING, 'kunena');
                throw new \Exception(Text::_('JLIB_APPLICATION_ERROR_COMPONENT_NOT_FOUND'), 404);
            }
        }
    }
}
