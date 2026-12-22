<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Template.Aurelia
 * @subpackage      Layout.BBCode
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Site;

\defined('_JEXEC') or die();

// [url="www.kunena.org" target="_blank"]Kunena.org[/url]

// Display URL.
$attributes = '';

if (!$this->internal) {
    // The own domains of the site (configuration) get no rel.
    if (empty($this->ownDomain)) {
        $attributes = ' rel="nofollow noopener noreferrer"';
    }

    $attributes .= ' target="' . $this->escape($this->target) . '"';
}

// In one piece: a new line around the link or its text is a blank on the page, "( www.example.com )".
echo '<a href="' . $this->escape($this->url) . '" class="bbcode_url"' . $attributes . '>' . $this->content . '</a>';
