<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Framework
 * @subpackage      HTML
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Libraries\Html;

\defined('_JEXEC') or die();

use Joomla\CMS\Factory;
use Throwable;

/**
 * The nonce of the Content Security Policy of the page (the plugin System - HTTP Headers of Joomla, "Nonce"). Joomla puts it on the
 * scripts which are added to the document; a script or a style in the middle of the page gets it from here, or the browser stops it.
 *
 * @since  Kunena 8.0
 */
class KunenaNonce
{
    /**
     * @return  string  The attribute, with a space in front of it, or an empty text without a nonce.
     *
     * @since   Kunena 8.0
     */
    public static function attribute(): string
    {
        try {
            $nonce = (string) Factory::getApplication()->get('csp_nonce', '');
        } catch (Throwable) {
            // No application.
            return '';
        }

        return $nonce === '' ? '' : ' nonce="' . htmlspecialchars($nonce, ENT_QUOTES, 'UTF-8') . '"';
    }
}
