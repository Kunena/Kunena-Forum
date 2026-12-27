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

namespace Kunena\Forum\Libraries\BBCode;

\defined('_JEXEC') or die();

/**
 * The links and the images which the parser makes of a message. The parser itself reads the text (Markdown and HTML, what is a tag, what
 * is in which tag, which addresses become links), so nothing is a link on the page and text here. Only the output of the tags is
 * another one: no layout, no router and no request to another site, which the REST API has not, or must not make for a post it refuses.
 *
 * @since   Kunena 8.0
 */
class KunenaBBCodeLinks extends KunenaBBCode
{
    /**
     * The start of the output of every tag. The text of the message is encoded in the output: it has no "<" of its own.
     *
     * @since   Kunena 8.0
     */
    private const string TAG = '<tag>';

    /**
     * What the parser found: the type (links, images or emails) and the address. The output has their numbers (see mark()).
     *
     * @var     array
     * @since   Kunena 8.0
     */
    private array $marks = [];

    /**
     * The addresses of the links and the images which the page shows for a message, and its e-mail addresses. An image which is not
     * in a link is also a link, to itself. The links which the site makes for a tag ([tweet], [ebay], [map], [article], [attachment],
     * the message of a quote) are none of the poster.
     *
     * @param   string  $message  The text of the message.
     *
     * @return  array{links: string[], images: string[], emails: string[]}  An empty address is one which only the page knows.
     *
     * @since   Kunena 8.0
     */
    public function find(string $message): array
    {
        $found = ['links' => [], 'images' => [], 'emails' => []];

        $this->marks            = [];
        $this->autoLink_disable = 0;

        // The marks of the output only: the parser also asks for the links in the text of a tag ([quote="www.example.org"]), and
        // drops them when it is a tag.
        preg_match_all('/<mark (\d+)>/', (string) $this->parse($message), $matches);

        foreach ($matches[1] as $number) {
            [$type, $address] = $this->marks[(int) $number];
            $found[$type][]   = $address;
        }

        return $found;
    }

    /**
     * The output of a tag: its content, with a mark for the link which the tag is on the page. Whether it is a tag is checked as for
     * the page.
     *
     * @param   int     $action         BBCODE_CHECK or BBCODE_OUTPUT.
     * @param   string  $tag_name       The name of the tag.
     * @param   mixed   $default_value  The value of the tag ([url=value]).
     * @param   mixed   $params         The parameters of the tag.
     * @param   mixed   $contents       The content of the tag.
     *
     * @return  boolean|string
     *
     * @since   Kunena 8.0
     */
    public function doTag($action, $tag_name, $default_value, $params, $contents)
    {
        if ($action !== self::BBCODE_OUTPUT) {
            return parent::doTag($action, $tag_name, $default_value, $params, $contents);
        }

        $contents = (string) $contents;
        $mark     = '';

        switch ($tag_name) {
            case 'url':
                $mark = $this->urlMark((string) $default_value, $contents);
                break;

            case 'tableau':
                // Its check counted the open tag, as the one of [url].
                $this->autoLink_disable--;
                break;

            case 'img':
                $url = $this->UnHTMLEncode(trim(strip_tags($contents)));

                if ($this->IsValidURL($url, false, true)) {
                    $mark = $this->mark('images', $url) . ($this->autoLink_disable > 0 ? '' : $this->mark('links', $url));
                }

                break;

            case 'email':
                // Also one which is no address: hasLinksOrImages() of the replies refuses every tag [email] too.
                $mark = $this->mark('emails', $default_value ? (string) $default_value : $contents);
                break;

            case 'soundcloud':
            case 'tweet':
            case 'video':
                // An address which is not embedded is a link.
                if (preg_match('/^<a href="([^"]*)"/', KunenaBBCodeLibrary::minimalLink($contents), $link)) {
                    $mark = $this->mark('links', htmlspecialchars_decode($link[1], ENT_COMPAT));
                }

                break;
        }

        return self::TAG . $mark . $contents;
    }

    /**
     * An address in the text, which the parser found: a link when the links are made automatically.
     *
     * @param   mixed  $params  The parts of the address, url and text.
     *
     * @return  string
     *
     * @since   Kunena 8.0
     */
    public function parseUrl($params)
    {
        return ($this->config->autoLink ? $this->mark('links', (string) $params['url']) : '')
            . htmlspecialchars((string) $params['text'], ENT_QUOTES, 'UTF-8');
    }

    /**
     * The mark of a [url] tag, with its address as KunenaBBCodeLibrary::DoURL() reads it.
     *
     * @param   string  $value     The value of the tag.
     * @param   string  $contents  The content of the tag.
     *
     * @return  string  Empty when the address is not valid: the tag is text on the page.
     *
     * @since   Kunena 8.0
     */
    private function urlMark(string $value, string $contents): string
    {
        // Its check counted the open tag.
        $this->autoLink_disable--;

        if (!$value) {
            $this->urlWithoutDefinition--;

            // The address is the text in the HTML of the content. Other tags in it have the text of the poster in their attributes
            // ([acronym=...], [img alt=...]), and the page decodes the HTML before it takes the tags out: a quote in an attribute
            // makes its text a part of the address. That HTML is the one of the template, so the address is not known here.
            if (str_contains($contents, self::TAG)) {
                return $this->mark('links', '');
            }

            $value = trim(strip_tags($this->UnHTMLEncode($contents)));
        }

        $link = self::siteLink(str_replace(' ', '%20', $value), '');
        $url  = $link['url'];

        // The router makes a path of the site of it (Route::link(), which leaves INDEX.PHP as it is).
        if ($link['route'] && str_starts_with($url, 'index.php')) {
            $url = '/' . $url;
        }

        if (!preg_match('#^(/|https?:|ftp:)#uim', $url)) {
            $url = 'http://' . $url;
        }

        return $this->IsValidURL($url, false, true) ? $this->mark('links', $url) : '';
    }

    /**
     * The mark of an address in the output: its number only, so nothing which a tag does with its content changes the address.
     *
     * @param   string  $type     links, images or emails.
     * @param   string  $address  The address.
     *
     * @return  string
     *
     * @since   Kunena 8.0
     */
    private function mark(string $type, string $address): string
    {
        $this->marks[] = [$type, $address];

        return '<mark ' . (\count($this->marks) - 1) . '>';
    }
}
