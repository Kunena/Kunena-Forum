<?php

/**
 * Kunena Component
 *
 * @package       Kunena.Framework
 * @subpackage    Integration
 *
 * @copyright     Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license       https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link          https://www.kunena.org
 **/

namespace Kunena\Forum\Libraries\Integration;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Uri\Uri;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Event\KunenaGetAvatarEvent;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Icons\KunenaSvgIcons;
use Kunena\Forum\Libraries\Profiler\KunenaProfiler;
use Kunena\Forum\Libraries\User\KunenaUser;
use StdClass;

/**
 * Class \Kunena\Forum\Libraries\Integration\Avatar
 *
 * @since   Kunena 6.0
 */
class KunenaAvatar
{
    /**
     * @var     ?Registry
     * @since   Kunena 7.0
     */
    protected ?Registry $params = \null;

    /**
     * @var     ?KunenaAvatar
     * @since   Kunena 6.0
     */
    protected static ?KunenaAvatar $instance = \null;

    /**
     * @var     boolean
     * @since   Kunena 6.0
     */
    public bool $css = \false;

    /**
     * @var     boolean
     * @since   Kunena 6.0
     */
    protected bool $resize = \false;

    /**
     * The addresses of the avatars which this integration made in this request (it is one instance in a request), by user,
     * avatar file and size: a page shows the avatar of a user many times (every post, every topic of a list, at three pixel
     * densities), and every address looked on the disk for the picture and its resized copy.
     *
     * @var     array<string, string>
     * @since   Kunena 8.0
     */
    private array $urls = [];

    /**
     * Function to get the Avatar image for the user
     *
     * @param   KunenaUser  $user   user
     * @param   integer     $sizex  sizex
     * @param   integer     $sizey  sizey
     *
     * @return  string
     *
     * @since   Kunena 6.0
     */
    protected function _getURL(KunenaUser $user, int $sizex, int $sizey): string // phpcs:ignore PSR2.Methods.MethodDeclaration.Underscore
    {
        return '';
    }

    /**
     * Function to get the active KunenaAvatar instance from the integration
     *
     * @return  KunenaAvatar
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public static function getInstance(): KunenaAvatar
    {
        if (\null === self::$instance) {
            PluginHelper::importPlugin('kunena');

            $avatarEvent = new KunenaGetAvatarEvent('onKunenaGetAvatar');
            Factory::getApplication()->getDispatcher()->dispatch('onKunenaGetAvatar', $avatarEvent);

            $avatar = $avatarEvent->getAvatar();

            if ($avatar instanceof KunenaAvatar) {
                self::$instance = $avatar;
            } elseif (\is_array($avatar) && !empty($avatar) && $avatar[0] instanceof KunenaAvatar) {
                self::$instance = $avatar[0];
            } else {
                self::$instance = new self();
            }
        }

        return self::$instance;
    }

    /**
     * Function to get the Avatar image with link for the user
     *
     * @param   KunenaUser  $user   user
     * @param   string      $class  class
     * @param   int         $sizex  sizex
     * @param   int         $sizey  sizey
     * @param   string      $online The status of the user (green, yellow, red, grey...), added as the class status-<online> of the icon
     *
     * @return  string|false
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function getLink(KunenaUser $user, $class = 'kavatar', $sizex = 90, $sizey = 90, string $online = ''): string|false
    {
        $size = $this->getSize($sizex, $sizey);

        // A user without a picture of their own: a person, in a colour of their own.
        if ($size->x && $size->y && $this->usesDefault($user)) {
            return $this->getDefault($user, $class, $size, $online);
        }

        $avatar = $this->getURL($user, $size->x, $size->y);

        if (!$avatar) {
            return \false;
        }

        $ktemplate     = KunenaFactory::getTemplate();
        $topicicontype = $ktemplate->params->get('topicicontype');

        // A user without an avatar (Icontype): the person icon of the icon set of the template, at the size of the avatar.
        if (($topicicontype == 'fa' || $topicicontype == 'svg') && $avatar == Uri::root() . 'media/kunena/core/svg/person.svg') {
            return $this->getIcon($user, $class, $size, $topicicontype, $online);
        }

        if ($class == 'none') {
            $class = ' class="kavatar"';
        } elseif ($class) {
            $class = ' class="' . $class . '"';
        }

        // The picture for the screens with more pixels for each point (most phones and laptops): the image of the size of the
        // layout was stretched there, and blurred.
        $srcset = self::srcset([
            1 => $avatar,
            2 => $this->getURL($user, $size->x * 2, $size->y * 2),
            3 => $this->getURL($user, $size->x * 3, $size->y * 3),
        ]);

        // The address as an attribute, as srcset(): the address of an integration (Community Builder, JomSocial, EasySocial) went
        // into src="" as it came.
        $src = htmlspecialchars((string) $avatar, ENT_QUOTES, 'UTF-8');

        if ($topicicontype == 'svg') {
            $link = '<span' . $class . ' data-bs-toggle="tooltip" title="' . Text::sprintf('COM_KUNENA_LIB_AVATAR_TITLE', $user->getName()) . '">
				<img alt="" loading=lazy src="' . $src . '"' . $srcset . ' width="' . $size->x . '" height="' . $size->y . '"></span>';
        } else {
            $link = '<img loading=lazy' . $class . ' src="' . $src . '"' . $srcset . ' width="' . $size->x . '" height="' . $size->y . '"
			  alt="' . Text::sprintf('COM_KUNENA_LIB_AVATAR_TITLE', $user->getName()) . '" />';
        }

        return $link;
    }

    /**
     * The srcset attribute of an avatar: an address for each pixel density. An address which is the same as the one of a lower
     * density (an SVG, or an integration which has one size only) adds nothing, so a picture which has only one address has none.
     *
     * @param   array  $urls  density (1, 2, 3) => address.
     *
     * @return  string  The attribute with a space before it, or an empty string.
     *
     * @since   Kunena 8.0
     */
    public static function srcset(array $urls): string
    {
        ksort($urls);

        $candidates = [];
        $seen       = [];

        foreach ($urls as $density => $url) {
            $url = (string) $url;

            if ($url === '' || isset($seen[$url])) {
                continue;
            }

            $seen[$url]   = true;
            $candidates[] = str_replace([',', ' '], ['%2C', '%20'], $url) . ' ' . (int) $density . 'x';
        }

        if (\count($candidates) < 2) {
            return '';
        }

        return ' srcset="' . htmlspecialchars(implode(', ', $candidates), ENT_QUOTES, 'UTF-8') . '"';
    }

    /**
     * Function to get the person icon of a user without an avatar, in the icon set of the template
     *
     * @param   KunenaUser  $user           user
     * @param   string      $class          class
     * @param   StdClass    $size           the size of the avatar
     * @param   string      $topicicontype  fa or svg
     * @param   string      $online         the status of the user
     *
     * @return  string
     * @throws  Exception
     * @since   Kunena 8.0
     */
    protected function getIcon(KunenaUser $user, $class, StdClass $size, string $topicicontype, string $online): string
    {
        $classes = trim(($class == 'none' ? 'kavatar' : trim((string) $class)) . ' d-inline-block lh-1');

        if ($online !== '') {
            $classes .= ' status-' . $online;
        }

        $title = Text::sprintf('COM_KUNENA_LIB_AVATAR_TITLE', $user->getName());
        $span  = '<span class="' . $classes . '"';

        // The box of the icon has the size of the avatar (lh-1: no taller line box). The icon has the size of the avatar too, but
        // never more than its box: a stylesheet which makes the avatar or the icon smaller still wins.
        $style = 'width: ' . $size->x . 'px; height: ' . $size->y . 'px';

        if ($topicicontype == 'fa') {
            return $span . ' style="' . $style . '; font-size: ' . $size->y . 'px" data-bs-toggle="tooltip" title="' . $title . '" role="img" aria-label="' . $title . '">'
                . '<i class="fas fa-user-circle d-block mw-100 mh-100" aria-hidden="true"></i></span>';
        }

        // The SVG is 1em wide and high: give it the size of the avatar.
        $svg = preg_replace_callback(
            '/<svg\b[^>]*>/',
            function ($tag) use ($size) {
                $tag = preg_replace('/\s(width|height)="[^"]*"/', '', $tag[0]);

                if (preg_match('/\sclass="/', $tag)) {
                    $tag = preg_replace('/\sclass="([^"]*)"/', ' class="$1 d-block mw-100 mh-100"', $tag, 1);
                } else {
                    $tag = '<svg class="d-block mw-100 mh-100"' . substr($tag, 4);
                }

                return '<svg width="' . $size->x . '" height="' . $size->y . '"' . substr($tag, 4);
            },
            KunenaSvgIcons::loadsvg('person'),
            1
        );

        return $span . ' style="' . $style . '" data-bs-toggle="tooltip" title="' . $title . '" role="img" aria-label="' . $title . '">' . $svg . '</span>';
    }

    /**
     * The stylesheet of the avatar of a user without a picture (added once to the page): a person, a head and the shoulders
     * which run off the bottom edge as in a portrait, in a shade of the hue of the user, on the background of the page (a template
     * which gives the avatars a tile does not show it here) in a border of 1px of the same colour, fainter (a border, not a
     * shadow: the shoulders would cover a shadow at the bottom), with the same lightness for every hue (lighter in the dark scheme).
     * A guest has no hue: grey. The person is in a box of its own which
     * fills the avatar, as a template may give the avatar another size and display than the one asked for, and give the svg of
     * the old person icon (a child of the avatar) a size of its own.
     *
     * @since   Kunena 8.0
     */
    public const string DEFAULT_CSS = '.kavatar-default{--kavatar-c:.1;display:inline-block;position:relative;flex:none;overflow:hidden;'
        . 'vertical-align:middle;background:transparent!important;box-shadow:none!important;'
        . 'border:1px solid light-dark(oklch(.6 var(--kavatar-c) var(--kavatar-hue)/.4),oklch(.7 calc(var(--kavatar-c)*.8) var(--kavatar-hue)/.4))!important;'
        . 'color:light-dark(oklch(.6 var(--kavatar-c) var(--kavatar-hue)),oklch(.7 calc(var(--kavatar-c)*.8) var(--kavatar-hue)))}'
        . '.kavatar-default>span{position:absolute;inset:0;margin:0;padding:0}'
        . '.kavatar-default>span>svg{max-width:none;max-height:none}'
        . '.kavatar-default-guest{--kavatar-c:0}';

    /**
     * The person of the avatar of a user without a picture. The head and the shoulders are apart, the shoulders run off the
     * bottom; in a box which is not square it stays at the bottom. Its size is in its style: a template may size every svg of
     * the forum (#kunena.layout svg of kunena.org: 18px), with a rule which wins over a class.
     *
     * @since   Kunena 8.0
     */
    public const string DEFAULT_SVG = '<svg style="display:block;width:100%;height:100%" viewBox="0 0 40 40" preserveAspectRatio="xMidYMax meet" fill="currentColor" focusable="false"'
        . ' aria-hidden="true" xmlns="http://www.w3.org/2000/svg"><circle cx="20" cy="16" r="7.5"/>'
        . '<path d="M5 41c0-9.4 6.7-15.5 15-15.5S35 31.6 35 41z"/></svg>';

    /**
     * Whether this user has no picture of their own, and gets the person of Kunena in their colour. The integrations which have
     * pictures of their own (Community Builder, Gravatar...) keep them.
     *
     * @param   KunenaUser  $user  user
     *
     * @return  boolean
     *
     * @since   Kunena 8.0
     */
    protected function usesDefault(KunenaUser $user): bool
    {
        return \false;
    }

    /**
     * The avatar of a user without a picture: a person in their own colour.
     *
     * @param   KunenaUser  $user    user
     * @param   string      $class   class
     * @param   StdClass    $size    the size of the avatar
     * @param   string      $online  the status of the user
     *
     * @return  string
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    protected function getDefault(KunenaUser $user, $class, StdClass $size, string $online): string
    {
        $application = Factory::getApplication();
        $document    = method_exists($application, 'getDocument') ? $application->getDocument() : \null;

        // Each time: Joomla has the same style once in a page, and a part of the page which is cached needs it in its own copy. With the style
        // of an avatar before it, the copy of "Who is online" had none, and its avatars were as wide as the box on another page.
        if ($document instanceof HtmlDocument) {
            $document->getWebAssetManager()->addInlineStyle(self::DEFAULT_CSS, [], ['data-kunena' => 'avatar-default']);
        }

        $hue = self::hue((int) $user->userid);

        // Always kavatar: the templates give the avatars their size and shape with it (a picture with img.rounded too).
        $classes = $class == 'none' ? '' : trim((string) $class);
        $classes = trim((preg_match('/(^|\s)kavatar(\s|$)/', $classes) ? $classes : $classes . ' kavatar') . ' kavatar-default');

        if ($hue === \null) {
            $classes .= ' kavatar-default-guest';
        }

        if ($online !== '') {
            $classes .= ' status-' . $online;
        }

        // The name as text, which is escaped here: getName() escapes it already, and "Tom & Jerry" was "Tom &amp; Jerry".
        $title = htmlspecialchars(Text::sprintf('COM_KUNENA_LIB_AVATAR_TITLE', (string) $user->getName('', false)), ENT_QUOTES, 'UTF-8');
        $style = '--kavatar-hue:' . ($hue ?? 0) . ';width:' . $size->x . 'px;height:' . $size->y . 'px';

        return '<span class="' . htmlspecialchars($classes, ENT_QUOTES, 'UTF-8') . '" style="' . $style . '" data-bs-toggle="tooltip" title="' . $title
            . '" role="img" aria-label="' . $title . '"><span>' . self::DEFAULT_SVG . '</span></span>';
    }

    /**
     * The hue of a user (0-359): each id one golden angle (137.5 degrees) further round the circle of colours, so the users with
     * ids next to each other never get colours close to each other, and a user keeps their colour.
     *
     * @param   integer  $userid  The id of the user.
     *
     * @return  ?integer  null for a guest (no colour).
     *
     * @since   Kunena 8.0
     */
    public static function hue(int $userid): ?int
    {
        if ($userid <= 0) {
            return \null;
        }

        return (int) round(fmod($userid * 137.50776, 360)) % 360;
    }

    /**
     * Function to get the Avatar image sizes
     *
     * @param   int  $sizex  sizex
     * @param   int  $sizey  sizey
     *
     * @return  StdClass
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function getSize($sizex = 90, $sizey = 90): StdClass
    {
        $size    = new StdClass();
        $size->x = \intval($sizex);
        $size->y = \intval($sizey);

        if (!\intval($sizex)) {
            $template = KunenaFactory::getTemplate();
            $name     = ucfirst(strtolower($sizex));
            $size->x  = \intval($template->params->get('avatarSizeX' . $name, 90));
            $size->y  = \intval($template->params->get('avatarSizeY' . $name, 90));
        }

        return $size;
    }

    /**
     * Function to get the Avatar image for the user
     *
     * @param   KunenaUser  $user   user
     * @param   int         $sizex  sizex
     * @param   int         $sizey  sizey
     *
     * @return  string
     * @since   Kunena 6.0
     * @throws  Exception
     */
    public function getURL(KunenaUser $user, $sizex = 90, int $sizey = 90): string
    {
        KunenaProfiler::enabled() ? KunenaProfiler::instance()->start('function ' . __CLASS__ . '::' . __FUNCTION__ . '()') : null;
        $size = $this->getSize($sizex, $sizey);

        if (!$size->x || !$size->y) {
            KunenaProfiler::enabled() ? KunenaProfiler::instance()->stop('function ' . __CLASS__ . '::' . __FUNCTION__ . '()') : null;

            return '';
        }

        // The avatar file and its time are in the key: a new avatar of the user gets its own address.
        $key    = "{$user->userid}|{$user->avatar}|{$user->timestamp}|{$size->x}x{$size->y}";
        $result = $this->urls[$key] ??= $this->_getURL($user, $size->x, $size->y);
        KunenaProfiler::enabled() ? KunenaProfiler::instance()->stop('function ' . __CLASS__ . '::' . __FUNCTION__ . '()') : null;

        return $result;
    }

    /**
     * function to (pre) load the Avatars
     *
     * @param   array  $userlist  userlist
     *
     * @return  void
     * @since   Kunena 6.0
     */
    public function load(array $userlist): void
    {
    }
}
