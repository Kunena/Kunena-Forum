<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Template.Aurelia
 * @subpackage      Template
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

defined('_JEXEC') or die();

use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Notification\KunenaPopupNotification;
use Kunena\Forum\Libraries\Template\KunenaTemplate;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use KunenaScssPhp\ScssPhp\Exception\SassException;

/**
 * Aurelia template.
 *
 * @since   Kunena 4.0
 */
class KunenaTemplateAurelia extends KunenaTemplate // phpcs:ignore PSR1.Classes.ClassDeclaration.MissingNamespace
{
    /**
     * List of parent template names.
     *
     * This template will automatically search for missing files from listed parent templates.
     * The feature allows you to create one base template and only override changed files.
     *
     * @var array
     * @since   Kunena 6.0
     */
    protected mixed $default = ['aurelia'];

    /**
     * Relative paths to various file types in this template.
     *
     * These will override default files in JROOT/media/kunena
     *
     * @var array
     * @since   Kunena 6.0
     */
    protected mixed $pathTypes = [
        'emoticons'     => 'media/kunena/emoticons',
        'ranks'         => 'media/kunena/ranks',
        'icons'         => 'media/kunena/icons',
        'categoryIcons' => 'media/kunena/category_icons',
        'images'        => 'media/kunena/core/images',
        'js'            => 'media/kunena/core/js',
        'css'           => 'media/kunena/core/css',
    ];

    /**
     * User group initialization.
     *
     * @return  void
     *
     * @since   Kunena 6.0
     */
    protected array $userClasses = [
        'kwho-',
        'admin'     => 'kwho-admin',
        'globalmod' => 'kwho-globalmoderator',
        'moderator' => 'kwho-moderator',
        'user'      => 'kwho-user',
        'guest'     => 'kwho-guest',
        'banned'    => 'kwho-banned',
        'blocked'   => 'kwho-blocked',
    ];

    /**
     * Logic to load language strings for the template.
     *
     * By default language files are also loaded from the parent templates.
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function loadLanguage(): void
    {
        parent::loadLanguage();

        $lang = Factory::getApplication()->getLanguage();
        KunenaFactory::loadLanguage('kunena_tmpl_aurelia');

        foreach (array_reverse($this->default) as $template) {
            $file = "kunena_tmpl_aurelia";
            $lang->load($file, JPATH_SITE) || $lang->load($file, KPATH_SITE) || $lang->load($file, KPATH_SITE . "/template/{$template}");
        }
    }

    /**
     * A colour of a template setting as it may stand in a style sheet, or an empty text when the value is no colour.
     *
     * @param   mixed  $value  The value of the setting.
     *
     * @return  string
     *
     * @since   Kunena 8.0
     */
    public static function cssColor(mixed $value): string
    {
        $value = \is_scalar($value) ? trim((string) $value) : '';

        return preg_match('/^(?:#[0-9a-f]{3,8}|[a-z]{1,30}|(?:rgb|rgba|hsl|hsla)\\([0-9.,%\\/ a-z]{1,60}\\)|var\\(--[\\w\\-]{1,60}\\))$/Di', $value) === 1 ? $value : '';
    }

    /**
     * Does the site template have the style sheet of Bootstrap in its own? Cassiopeia compiles Bootstrap into its template.css, and a
     * child template of Cassiopeia uses that sheet (its parent).
     *
     * @param   mixed  $template  The site template, as CMSApplication::getTemplate(true) gives it (template, parent).
     *
     * @return  boolean
     *
     * @since   Kunena 8.0
     */
    public static function siteTemplateHasBootstrap(mixed $template): bool
    {
        if (!\is_object($template)) {
            return false;
        }

        foreach (['template', 'parent'] as $name) {
            if (strtolower((string) ($template->$name ?? '')) === 'cassiopeia') {
                return true;
            }
        }

        return false;
    }

    /**
     * May the style sheet of Bootstrap of Joomla be left out? Not for Aurelia: Cassiopeia's own build of Bootstrap has its variables
     * without the prefix bs- (--primary, not --bs-primary) and no rules for the dark scheme, and Aurelia uses the --bs-* variables.
     * A child template which sets them itself (Agora) says yes, when the site template has Bootstrap.
     *
     * @return  boolean
     *
     * @since   Kunena 8.0
     */
    protected function bootstrapOfSiteTemplateIsEnough(): bool
    {
        return false;
    }

    /**
     * Template initialization.
     *
     * @return  void
     *
     * @since   Kunena 6.0
     * @throws SassException
     */
    public function initialize(): void
    {
        $bootstrap = $this->params->get('bootstrap');

        if ($bootstrap) {
            // A forum template which styles itself on the Bootstrap of the site template (Agora on Cassiopeia) does not need the
            // one of Joomla: a second copy of 227 KB, which held up the page.
            if (!$this->bootstrapOfSiteTemplateIsEnough()) {
                HTMLHelper::_('bootstrap.loadCss');
            }

            HTMLHelper::_('bootstrap.dropdown');
            HTMLHelper::_('bootstrap.tooltip');
            HTMLHelper::_('bootstrap.collapse');
            HTMLHelper::_('bootstrap.offcanvas');
            HTMLHelper::_('bootstrap.alert');
        }

        $doc = Factory::getApplication()->getDocument();

        // The dialogs of the forum are native <dialog> elements (not the modals of Bootstrap): also without the Bootstrap of the
        // template, which the site template may give without its modal script.
        $this->addScript('dialog.js');
        $this->addScript('assets/js/main.js');

        // The button of a spoiler (main.js): also for one which comes later, in the preview of the editor.
        Text::script('COM_KUNENA_LIB_BBCODE_SPOILER_HIDE');
        Text::script('COM_KUNENA_LIB_BBCODE_SPOILER_EXPAND');
        $this->addScript('assets/js/tooltips.js');

        // The popups for mentions and replies.
        $me = KunenaUserHelper::getMyself();

        if (KunenaPopupNotification::isEnabledFor((int) $me->userid)) {
            $doc->addScriptOptions('com_kunena.notifications', [
                'url'      => Route::_('index.php?option=com_kunena&view=user&task=notifications&format=json', false),
                'interval' => (int) KunenaConfig::getInstance()->popupNotificationsInterval,
                'userid'   => (int) $me->userid,
                'labels'   => [
                    'open'  => Text::_('COM_KUNENA_POPUP_OPEN'),
                    'close' => Text::_('COM_KUNENA_POPUP_CLOSE'),
                    'more'  => Text::_('COM_KUNENA_POPUP_MORE'),
                ],
            ]);
            $this->addScript('assets/js/notifications.js');
        }

        // Compile the SCSS when the style sheet of this template is missing (the folder of the cache can exist with the style sheet of
        // another template only, Agora) or older than its SCSS: compileScss() compares the times, as for Agora. Only a missing style
        // sheet was compiled, and a change of the SCSS (an update of Kunena) was not shown.
        $this->createCacheDir();

        if ($bootstrap) {
            $this->addScript('assets/js/offcanvas.js');
        }

        $this->addStyleSheet('kunena.css');

        $storage = $this->params->get('localstorage');

        if ($storage) {
            $this->addScript('localstorage.js');
        }

        $filenamescss = JPATH_SITE . "/components/com_kunena/template/{$this->name}/assets/scss/custom.scss";

        if (file_exists($filenamescss) && 0 != fileSize($filenamescss)) {
            $this->addStyleSheet('kunena-custom.css');
        }

        $filename = KPATH_MEDIA . '/core/css/custom.css';

        if (file_exists($filename)) {
            $this->addStyleSheet('custom.css');
        }

        $this->loadFontawesome();

        // Load template colors settings
        $styles    = <<<EOF
		/* Kunena Custom CSS */
EOF;
        // A colour of CSS only (a name, #hex, rgb(), hsl(), var()): the settings are put in a style block of every page, and a
        // value like "red}</style><script>" left the block and ran as script.
        $iconcolor = self::cssColor($this->params->get('IconColor'));

        if ($iconcolor) {
            $styles .= <<<EOF
		.layout#kunena [class*="category"] i,
		.layout#kunena [class*="category"] .kcaticon,
		.layout#kunena .glyphicon-topic,
		.layout#kunena #kwho i.icon-users,
		.layout#kunena#kstats i.icon-bars { color: {$iconcolor}; }
EOF;
        }

        $iconcolornew = self::cssColor($this->params->get('IconColorNew'));

        if ($iconcolornew) {
            $styles .= <<<EOF
		.layout#kunena [class*="category"] .knewchar { color: {$iconcolornew} !important; }
		.layout#kunena sup.knewchar { color: {$iconcolornew} !important; }
		.layout#kunena .topic-item-unread { border-left-color: {$iconcolornew} !important;}
		.layout#kunena .topic-item-unread .glyphicon { color: {$iconcolornew} !important;}
		.layout#kunena .topic-item-unread i.fa { color: {$iconcolornew} !important;}
		.layout#kunena .topic-item-unread svg { color: {$iconcolornew} !important;}
EOF;
        }

        $doc->addStyleDeclaration($styles);

        $this->addScriptOptions('com_kunena.tooltips', $this->params->get('tooltips'));

        parent::initialize();
    }

    /**
     * @param         $link
     * @param         $name
     * @param         $scope
     * @param         $type
     * @param   string|null  $id  id
     *
     * @return  string
     *
     * @since   Kunena 6.0
     */
    public function getButton($link, $name, $scope, $type, $id = null): string
    {
        // Need special style for buttons in drop-down list
        $buttonsDropdown = ['reply', 'quote', 'edit', 'delete', 'subscribe', 'unsubscribe', 'unfavorite', 'favorite', 'unsticky', 'sticky', 'unlock', 'lock', 'moderate', 'undelete', 'permdelete', 'flat', 'threaded', 'indented'];

        $text  = Text::_("COM_KUNENA_BUTTON_{$scope}_{$name}");
        $title = Text::_("COM_KUNENA_BUTTON_{$scope}_{$name}_LONG");

        if ($title == "COM_KUNENA_BUTTON_{$scope}_{$name}_LONG") {
            $title = '';
        }

        if ($id) {
            $id = 'id="' . $id . '"';
        }

        if (in_array($name, $buttonsDropdown)) {
            return <<<HTML
				<a {$id} href="{$link}" rel="nofollow" data-bs-toggle="tooltip" title="{$title}">
				{$text}
				</a>
HTML;
        }
            return <<<HTML
				<a {$id} href="{$link}" rel="nofollow" data-bs-toggle="tooltip" title="{$title}">
				<span class="{$name}"></span>
				{$text}
				</a>
HTML;
    }

    /**
     * @param           $name
     * @param   string  $title  title
     *
     * @return  string
     *
     * @since   Kunena 6.0
     */
    public function getIcon($name, $title = ''): string
    {
        return '<span class="kicon ' . $name . '" data-bs-toggle="tooltip" title="' . $title . '"></span>';
    }

    /**
     * @param           $image
     * @param   string  $alt  alt
     *
     * @return  string
     *
     * @since   Kunena 6.0
     */
    public function getImage($image, $alt = ''): string
    {
        return '<img loading=lazy src="' . $this->getImagePath($image) . '" alt="' . $alt . '" />';
    }
}
