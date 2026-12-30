<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Framework
 * @subpackage      BBCode
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Libraries\BBCode\Library;

\defined('_JEXEC') or die();

// phpcs:disable PSR1.Methods.CamelCapsMethodName.NotCamelCaps -- The parser of NBBC calls the methods of the tags by the names in the list of the tags (DoQuote...).

use Exception;
use Joomla\CMS\Application\CMSWebApplicationInterface;
use Joomla\CMS\Application\SiteApplication;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Event\Content\ContentPrepareEvent;
use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Uri\Uri;
use Joomla\Component\Content\Site\Helper\RouteHelper;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\BBCode\KunenaBBCode;
use Kunena\Forum\Libraries\Layout\KunenaLayout;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Nbbc\BBCode;
use Nbbc\BBCodeLibrary;

/**
 * The tags which are a link: articles, e-mail addresses, mentions and addresses of pages. A part of the KunenaBBCodeLibrary.
 *
 * @psalm-require-extends BBCodeLibrary
 *
 * @since   Kunena 8.0
 */
trait BBCodeLinksTrait
{
    /**
     * @param   mixed  $bbcode   bbcode
     * @param   mixed  $action   action
     * @param   mixed  $name     name
     * @param   mixed  $default  default
     * @param   mixed  $params   params
     * @param   mixed  $content  content
     *
     * @return  boolean|string
     *
     * @since   Kunena 6.0
     * @throws  Exception
     */
    public function DoArticle($bbcode, $action, $name, $default, $params, $content)
    {
        if ($action == BBCode::BBCODE_CHECK) {
            return true;
        }

        // Nothing in the e-mails nor in the activity streams, as the other tags of restricted content: the access to the article was
        // checked for who renders the post (the moderator who approves it, the queue of the mails), so an article of a restricted
        // level went into the mail of every subscriber.
        if (!empty($bbcode->context) || !empty($bbcode->parent->forceSecure)) {
            return '';
        }

        // No more articles than a message may show: the tag stays as text.
        if (++$bbcode->articles > KunenaBBCode::MAX_ARTICLES) {
            return htmlspecialchars($params['_tag'], ENT_COMPAT, 'UTF-8') . $content . htmlspecialchars($params['_endtag'], ENT_COMPAT, 'UTF-8');
        }

        $lang = Factory::getApplication()->getLanguage();
        $lang->load('com_content');

        $articleid = \intval($content);

        $user   = Factory::getApplication()->getIdentity();
        $site   = Factory::getApplication();

        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->createQuery();
        $query->select('a.*, u.name AS author, cc.title AS category,
			0 AS sec_pub, 0 AS sectionid, cc.published AS cat_pub, cc.access AS cat_access')
            ->from($db->quoteName('#__content', 'a'))
            ->leftJoin($db->quoteName('#__categories', 'cc') . ' ON cc.id = a.catid')
            ->leftJoin($db->quoteName('#__users', 'u') . ' ON u.id = a.created_by')
            ->where('a.id = ' . $db->quote($articleid));
        $db->setQuery($query);
        $article = $db->loadObject();

        // The article as Joomla shows it: published (or archived) between its dates, in a published category of an access level
        // of the reader (else nothing of it is shown, the setting show_noauth is for the level of the article only).
        if ($article) {
            $now        = Factory::getDate()->toSql();
            $viewlevels = $user->getAuthorisedViewLevels();

            if (
                !\in_array((int) $article->state, [1, 2], true)
                || (!empty($article->publish_up) && $article->publish_up > $now)
                || (!empty($article->publish_down) && $article->publish_down < $now)
                || ($article->catid && ((int) $article->cat_pub < 1 || !\in_array((int) $article->cat_access, $viewlevels)))
            ) {
                return Text::_('COM_KUNENA_LIB_BBCODE_ARTICLE_ERROR_UNPUBLISHED');
            }
        }

        if ($article) {
            // Get credentials to check if the user has right to see the article
            // The parameters of the menu item come only with the site; elsewhere (a mail, the command line) those of the component.
            $params   = $site instanceof SiteApplication ? $site->getParams('com_content') : ComponentHelper::getParams('com_content');
            $registry = new Registry();
            $registry->loadString($article->attribs);
            $article->params = clone $params;
            $article->params->merge($registry);
            $params = $article->params;

            $viewlevels = $user->getAuthorisedViewLevels();

            if (!\in_array($article->access, $viewlevels)) {
                $denied = true;
            }
        }

        $html = '';
        $link = '';

        if (!$article || (!$article->cat_pub && $article->catid) || (!$article->sec_pub && $article->sectionid)) {
            $html = Text::_('COM_KUNENA_LIB_BBCODE_ARTICLE_ERROR_UNPUBLISHED');
        } elseif (!empty($denied) && !$params->get('show_noauth')) {
            $html = Text::_('COM_KUNENA_LIB_BBCODE_ARTICLE_ERROR_NO_PERMISSIONS');
        } else {
            $article->slug    = !empty($article->alias) ? ($article->id . ':' . $article->alias) : $article->id;
            $article->catslug = !empty($article->category_alias) ? ($article->catid . ':' . $article->category_alias) : $article->catid;
            // With the language of the article: Joomla shows an article of another language only on the site of that language, the link was a 404.
            $url              = Route::_(RouteHelper::getArticleRoute($article->slug, $article->catslug, (string) $article->language));

            if (!$default) {
                $default = $this->config->articleDisplay;
            }

            // Do not display full text if there's no permissions to display the full article.
            if (!empty($denied) && $default == 'full') {
                $default = 'intro';
            }

            switch ($default) {
                case 'full':
                    // Both parts, or the one which the article has ("Read more" at its start leaves the intro empty).
                    $article->text = implode('<br />', array_filter([(string) $article->introtext, (string) $article->fulltext], strlen(...)));
                    break;

                case 'intro':
                    if (!empty($article->introtext)) {
                        $article->text = $article->introtext;

                        if (!empty($article->fulltext)) {
                            $link = '<a href="' . $url . '" class="readon">' . Text::_('COM_KUNENA_LIB_BBCODE_ARTICLE_MORE') . '</a>';
                        }
                    }
                    break;
            }

            // The link alone, also for an article without the text which is asked for: the tag showed nothing at all.
            if (empty($article->text)) {
                // The title is text (Joomla escapes it in its own pages): an article saved otherwise than with the form of
                // Joomla, which strips the tags, kept them, and any poster put its markup into the forum with the tag.
                $link = '<a href="' . $url . '" class="readon">' . htmlspecialchars((string) $article->title, ENT_QUOTES, 'UTF-8') . '</a>';
            }

            if (!empty($article->text)) {
                // Identify the source of the event to be Kunena itself
                // this is important to avoid recursive event behaviour with our own plugins
                $params->set('ksource', 'kunena');
                $dispatcher = Factory::getApplication()->getDispatcher();
                PluginHelper::importPlugin('content', null, true, $dispatcher);

                $dispatcher->dispatch(
                    'onContentPrepare',
                    new ContentPrepareEvent(
                        'onContentPrepare',
                        ['context' => 'com_kunena.bbcode', 'subject' => &$article, 'params' => &$params, 'page' => 0],
                    ),
                );
                $article->text       = HTMLHelper::_('string.truncate', $article->text, $bbcode->output_limit - $bbcode->text_length);
                $bbcode->text_length += mb_strlen($article->text, 'UTF-8');
                $html                = $article->text;
            }

            if (!empty($denied)) {
                $link = '<span class="readon">' . Text::_('COM_CONTENT_REGISTER_TO_READ_MORE') . '</span>';
            }
        }

        return ($html ? '<div class="kmsgtext-article">' . $html . '</div>' : '') . $link;
    }

    /**
     * @param   mixed  $bbcode   bbcode
     * @param   mixed  $action   action
     * @param   mixed  $name     name
     * @param   mixed  $default  default
     * @param   mixed  $params   params
     * @param   mixed  $content  content
     *
     * @return  boolean|mixed|string
     *
     * @since   Kunena 6.0
     * @throws  Exception
     */
    public function DoEmail($bbcode, $action, $name, $default, $params, $content)
    {
        if ($action == BBCode::BBCODE_CHECK) {
            return true;
        }

        $email     = \is_string($default) ? $default : $bbcode->UnHTMLEncode($content);
        $result    = filter_var($email, FILTER_VALIDATE_EMAIL);

        // Not an address: the tag stays as text with its text, as [img] and [url] do (the tag and all its text were gone, while the
        // plain text of the excerpts kept them).
        if (!$result) {
            $tag = htmlspecialchars($params['_tag'], ENT_COMPAT, 'UTF-8');

            // The addresses in it are hidden as in the rest of the post: the parser leaves the text of [email] to this tag. Also the
            // one in the tag ([email=mailto:...]); not the text of a link, a link in a link is none.
            if ($bbcode instanceof KunenaBBCode && $bbcode->canCloakEmail($cloak)) {
                [$tag, $content] = array_map(
                    static fn (string $text): string => (string) preg_replace_callback(
                        '/<a\b[^>]*>.*?<\/a>(*SKIP)(*F)|<[^>]*>(*SKIP)(*F)|[\w.+-]+@[\w-]+(?:\.[\w-]+)+/us',
                        static fn (array $address): string => HTMLHelper::_('email.cloak', $address[0]),
                        $text,
                    ),
                    [$tag, (string) $content],
                );
            }

            return $tag . $content . htmlspecialchars($params['_endtag'], ENT_COMPAT, 'UTF-8');
        }

        // The text of the link without its formatting: the content is HTML already ([b], an emoticon) and it is escaped below, so the reader saw
        // the tags.
        $text      = \is_string($default) ? $bbcode->UnHTMLEncode(strip_tags((string) $content)) : $default;
        $text      = trim($text && $email != $text ? $text : '');
        $mailto    = $bbcode->IsValidEmail($email);
        $result    = filter_var($email, FILTER_VALIDATE_EMAIL);

        if (\is_string($result)) {
            $isLink = true;
        } else {
            $isLink = false;
            $mailto = $result;
        }

        // In an e-mail a link as it is: the layout hides the address behind a script, and the reader saw neither the address nor the text.
        if (!empty($bbcode->context)) {
            return '<a href="mailto:' . htmlspecialchars($email, ENT_COMPAT, 'UTF-8') . '">' . htmlspecialchars($text ?: $email, ENT_COMPAT, 'UTF-8') . '</a>';
        }

        // In a feed the text of the link: the script of the layout does not run in a reader, which showed only that the address is hidden.
        // Not a text with an address in it, which stays hidden.
        if ($text !== '' && !preg_match('/\S@\S/', $text) && Factory::$application instanceof CMSWebApplicationInterface && Factory::$application->getDocument()?->getType() === 'feed') {
            return htmlspecialchars($text, ENT_COMPAT, 'UTF-8');
        }

        $layout = KunenaLayout::factory('BBCode/Email');

        if ($layout->getPath()) {
            return (string) $layout
                ->set('email', $email)
                ->set('isLink', $isLink)
                ->set('mailto', $mailto)
                ->set('text', $text);
        }

        if ($bbcode->canCloakEmail($params)) {
            return HTMLHelper::_('email.cloak', htmlspecialchars($email), $bbcode->IsValidEmail($email), htmlspecialchars($text), $bbcode->IsValidEmail($text));
        }

        return '<a href="mailto:' . htmlspecialchars($email) . '">' . htmlspecialchars($text) . '</a>';
    }

    /**
     * Handle mention bbcode tag in the message
     *
     * @param   mixed  $bbcode   bbcode
     * @param   mixed  $action   action
     * @param   mixed  $name     name
     * @param   mixed  $default  default
     * @param   mixed  $params   params
     * @param   mixed  $content  content
     *
     * @return  boolean|string
     *
     * @since   Kunena 6.3
     * @throws  Exception
     */
    public function DoMention($bbcode, $action, $name, $default, $params, $content)
    {
        if ($action == BBCode::BBCODE_CHECK) {
            return true;
        }

        // A mention which has no user (no id, or an id which is not a user) is the text of the mention.
        $userid = (int) ($params['userid'] ?? 0);
        $user   = $userid > 0 ? KunenaUserHelper::get($userid) : null;

        if (!$user instanceof KunenaUser || !$user->exists()) {
            return '@' . $content;
        }

        return self::renderMention($user->getURL(), (string) $content);
    }

    /**
     * The html of a mention. The content of the tag is html of the parser already: a tag inside it ([url] for example) is real
     * markup with quotes, which closed the title attribute and made the rest attributes of the link (onmouseover...). Only the
     * text of the content is used, encoded once, for the title and for the link.
     *
     * @param   mixed   $url      The address of the profile (xhtml), or false when there is none to show.
     * @param   string  $content  The parsed content of the tag.
     *
     * @since   Kunena 8.0
     */
    public static function renderMention($url, string $content): string
    {
        $name = trim(html_entity_decode(strip_tags($content), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $name = htmlspecialchars($name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        if (!\is_string($url) || $url === '') {
            return '@' . $name;
        }

        // The address comes from the router with &amp; already: it is not encoded twice.
        $url = htmlspecialchars($url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', false);

        return '<a href="' . $url . '" data-bs-toggle="tooltip" title="' . $name . '">@' . $name . '</a>';
    }

    /**
     * Format a [url] tag by producing an <a>...</a> element.
     * The URL only allows http, https, mailto, and ftp protocols for safety.
     *
     * @param   mixed  $bbcode   bbcode
     * @param   mixed  $action   action
     * @param   mixed  $name     name
     * @param   mixed  $default  default
     * @param   mixed  $params   params
     * @param   mixed  $content  content
     *
     * @return  boolean|string
     *
     * @since   Kunena 6.0
     * @throws  Exception
     */
    public function DoURL($bbcode, $action, $name, $default, $params, $content)
    {
        // We can't check this with BBCODE_CHECK because we may have no URL before the content
        // Has been processed.
        if ($action == BBCode::BBCODE_CHECK) {
            $bbcode->autoLink_disable++;

            if (!$default) {
                $bbcode->urlWithoutDefinition++;
            }

            return true;
        }

        $bbcode->autoLink_disable--;

        if (!$default) {
            $bbcode->urlWithoutDefinition--;

            // The address was cut at the limit of the text (an item of a feed, a long signature): half an address is another one, so no link.
            if ($bbcode->wasLimited()) {
                return $content;
            }
        }

        $url      = $default ?: trim(strip_tags($bbcode->UnHTMLEncode($content)));
        $url      = preg_replace('# #u', '%20', $url);
        $internal = false;

        // Only a non-SEF address of the site goes through the router: a SEF address got the alias of the menu added at its end.
        $link = KunenaBBCode::siteLink($url, Uri::base(true));
        $url  = $link['url'];

        if ($link['route']) {
            $url = Route::_($url, false);
        }

        // An e-mail address (mailto:joe@example.com) became http://mailto:joe@example.com, a link to the website.
        $isMail = str_starts_with($url, 'mailto:');

        if (!$isMail && !preg_match('#^(/|https?:|ftp:)#uim', $url)) {
            $url = "http://{$url}";
        }

        if (!$bbcode->IsValidURL($url, $isMail, true)) {
            // The tag as it was written. With the embedding of YouTube on (the default) only its text was left: the address was lost, and a
            // post which is nothing but such a tag was empty. No closing tag where the post has none.
            return htmlspecialchars($params['_tag'], ENT_COMPAT, 'UTF-8') . $content
                . (empty($params['_hasend']) ? '' : htmlspecialchars($params['_endtag'], ENT_COMPAT, 'UTF-8'));
        }

        // A member may choose where the link opens, not how it looks: the class parameter of the tag is ignored. It was printed
        // into the class attribute as it was written (a quote left the attribute: stored XSS), and a class name alone is a way to
        // restyle the link with the classes of the site (a full-page link, for example) and to reach the scripts which look for a
        // class.
        $target = isset($params['target']) ? $bbcode->url_target : '';

        $uri  = Uri::getInstance($url);
        $host = $uri->getHost();

        // The cms will catch most of these well. A backslash is no link of the site (as in isOwnDomain()): the browsers read
        // [url=/\evil.example] as //evil.example, another site, which has no host for the URI and got the link of the site (no
        // rel="nofollow noopener noreferrer", no target).
        if (!str_contains($url, '\\') && (empty($host) || KunenaRoute::isInternal($url))) {
            $internal = true;
        }

        // The links to the own domains of the site (configuration) get no rel="nofollow noopener noreferrer".
        $own = !$internal && KunenaBBCode::isOwnDomain($url, (string) $this->config->ownDomains);

        $smart = $this->config->smartLinking && !$isMail;

        if ($smart) {
            $title = $bbcode->get_title($url);

            // Keep the given text when the page title can not be read.
            if ($title !== '') {
                $content = $title;
            }
        }

        $layout = KunenaLayout::factory('BBCode/URL');

        if ($layout->getPath()) {
            return (string) $layout
                ->set('content', $content)
                ->set('url', $url)
                ->set('target', $target)
                ->set('internal', $internal)
                ->set('ownDomain', $own);
        }

        return false;
    }

    /**
     * The link of an embed in an activity stream (forceMinimal): a link only for an address of the web (http or https), else the text.
     * The address was put into the link as it was typed: [soundcloud]javascript:alert(1)[/soundcloud] ran its script for every reader
     * of the stream (and [instagram] too, with an address which parse_url() does not read).
     *
     * @param   string  $content  The content of the tag.
     * @param   bool    $media    A video or an item which is shown as a link because its button is turned off: not counted for "Max Links".
     *
     * @return  string  HTML.
     *
     * @since   Kunena 8.0
     */
    public static function minimalLink(string $content, bool $media = false): string
    {
        $url  = trim(html_entity_decode(strip_tags($content), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $text = htmlspecialchars($url, ENT_COMPAT, 'UTF-8');

        if (!preg_match('#^https?://#i', $url)) {
            return $text;
        }

        return '<a ' . ($media ? 'data-kunena-media ' : '') . 'href="' . $text . '" rel="nofollow noopener noreferrer" target="_blank">' . $text . '</a>';
    }
}
