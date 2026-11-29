<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Template.Aurelia
 * @subpackage      Layout.User
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Site;

\defined('_JEXEC') or die();

use Joomla\CMS\Language\Text;
use Kunena\Forum\Libraries\User\KunenaUserSocials;

$showAll = isset($this->showAll) ? $this->showAll : false;
?>
<div class="inline float-end">
    <?php foreach ($this->socials as $key => $social) {
        // A website which the admin switched off is not shown.
        if (!$this->socials->isEnabled($key)) {
            continue;
        }

        // Only show icons for networks that have values and that have Font Awesome icons
        if (isset($social->fa) && !empty($social->value) && !empty($social->nourl)) {
            // A network without an address (an account name or number: WeChat, QQ, Microsoft...): the icon with the name, no
            // link (the address would be the bare value, a link into the forum).
            echo '<span title="' . htmlspecialchars(Text::_($social->title) . ': ' . $social->value, ENT_QUOTES, 'UTF-8') . '">';
            echo '<i class="' . htmlspecialchars($social->fa, ENT_QUOTES, 'UTF-8') . '"></i>';
            echo '</span> ';
        } elseif (isset($social->fa) && !empty($social->value)) {
            // The value of the user, or the address which he copied from the website (KunenaUserSocials::href()).
            $href = KunenaUserSocials::href((string) $social->url, (string) $social->value);

            echo '<a href="' . htmlspecialchars($href, ENT_QUOTES, 'UTF-8') . '" ';
            // The title of the admin as text (a title with a quote broke the attribute, and could add one).
            echo 'target="_blank" rel="nofollow noopener noreferrer" title="' . htmlspecialchars(Text::_($social->title), ENT_QUOTES, 'UTF-8') . '">';
            echo '<i class="' . htmlspecialchars($social->fa, ENT_QUOTES, 'UTF-8') . '"></i>';
            echo '</a> ';
        }
    }
    ?>
</div>